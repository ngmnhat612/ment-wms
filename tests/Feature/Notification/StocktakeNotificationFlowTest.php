<?php

namespace Tests\Feature\Notification;

use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\StockAdjustment;
use App\Services\Stocktake\InventoryCheckService;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class StocktakeNotificationFlowTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPermissionCatalog;

    private Account $manager;

    private Account $admin;

    private Account $warehouseStaff;

    private Account $otherManager;

    private Warehouse $warehouse;

    private Location $location;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        $this->manager = $this->memberOf('Kho', 'Quản lý');
        $this->warehouseStaff = $this->memberOf('Kho', 'Nhân viên');
        $this->otherManager = $this->memberOf('Điện', 'Quản lý');
        $this->admin = Account::factory()->create();
        $this->admin->assignRole('Admin');

        (new PermissionCatalogSeeder)->run();

        $this->warehouse = Warehouse::factory()->create();
        $this->location = Location::factory()->forWarehouse($this->warehouse)->create();
        $this->warehouseStaff->employee->warehouses()->syncWithoutDetaching([$this->warehouse->id]);

        $this->product = Product::factory()->create();
        $lot = Lot::create(['product_id' => $this->product->id, 'lot_code' => 'L1', 'lot_number' => 1]);
        Stock::create([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'lot_id' => $lot->id,
            'current_location_id' => $this->location->id,
            'quantity' => 10,
            'reserved_qty' => 0,
        ]);
    }

    private function checkPayload(array $override = []): array
    {
        return array_replace([
            'warehouse_id' => $this->warehouse->id,
            'check_scope' => InventoryCheckScope::EntireWarehouse->value,
            'check_type' => InventoryCheckType::Quantity->value,
            'check_date' => now()->toDateString(),
            'purpose' => 'Kiểm kê định kỳ',
            'note' => 'Ghi chú kiểm kê',
        ], $override);
    }

    private function managerMessages(): array
    {
        return $this->manager->notifications()->get()->pluck('data.message')->all();
    }

    private function clearAllNotifications(): void
    {
        $this->manager->notifications()->delete();
        $this->admin->notifications()->delete();
        $this->warehouseStaff->notifications()->delete();
        $this->otherManager->notifications()->delete();
    }

    public function test_stocktake_create_update_count_cancel_notify_only_warehouse_manager(): void
    {
        // 1. Warehouse staff creates InventoryCheck -> notifies Warehouse Manager only
        $this->actingAs($this->warehouseStaff)
            ->post(route('stocktakes.store'), $this->checkPayload())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $check = InventoryCheck::query()->latest('id')->firstOrFail();

        $this->assertSame(
            ["{$this->warehouseStaff->display_name} đã tạo Phiếu kiểm kê {$check->code}"],
            $this->managerMessages()
        );
        $this->assertSame("/stocktakes/{$check->id}", $this->manager->notifications()->first()->data['url']);
        $this->assertSame(0, $this->admin->notifications()->count());
        $this->assertSame(0, $this->warehouseStaff->notifications()->count());
        $this->assertSame(0, $this->otherManager->notifications()->count());

        // 2. Staff updates InventoryCheck -> notifies Warehouse Manager once
        $this->clearAllNotifications();
        $this->actingAs($this->warehouseStaff)
            ->put(route('stocktakes.update', $check), $this->checkPayload([
                'note' => 'Cập nhật ghi chú',
                'lock_version' => $check->fresh()->lock_version,
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            ["{$this->warehouseStaff->display_name} đã sửa Phiếu kiểm kê {$check->code}"],
            $this->managerMessages()
        );

        // 3. Admin assigns counter & starts InventoryCheck -> BOTH must be silent
        $this->clearAllNotifications();
        $detail = $check->details()->firstOrFail();

        $this->actingAs($this->admin)
            ->post(route('stocktakes.assign-counter', $check), [
                'detail_ids' => [$detail->id],
                'employee_id' => $this->warehouseStaff->employee_id,
                'lock_version' => $check->fresh()->lock_version,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame([], $this->managerMessages());

        $this->actingAs($this->admin)
            ->post(route('stocktakes.start', $check), [
                'lock_version' => $check->fresh()->lock_version,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame([], $this->managerMessages());

        // 4. Staff records count (no change first -> silent; actual change -> notifies once)
        $detail = $check->details()->firstOrFail();
        $this->actingAs($this->warehouseStaff)
            ->put(route('stocktakes.details.update', $check), [
                'details' => [[
                    'id' => $detail->id,
                    'dirty' => '0',
                    'actual_qty' => 7,
                    'lock_version' => $detail->lock_version,
                ]],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame([], $this->managerMessages());

        $this->actingAs($this->warehouseStaff)
            ->put(route('stocktakes.details.update', $check), [
                'details' => [[
                    'id' => $detail->id,
                    'dirty' => '1',
                    'actual_qty' => 7,
                    'lock_version' => $detail->fresh()->lock_version,
                ]],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            ["{$this->warehouseStaff->display_name} đã sửa Phiếu kiểm kê {$check->code}"],
            $this->managerMessages()
        );

        // 5. Admin cancels InventoryCheck -> notifies Warehouse Manager
        $this->clearAllNotifications();
        $this->actingAs($this->admin)
            ->post(route('stocktakes.cancel', $check), [
                'lock_version' => $check->fresh()->lock_version,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            ["{$this->admin->display_name} đã hủy Phiếu kiểm kê {$check->code}"],
            $this->managerMessages()
        );
    }

    public function test_stocktake_complete_is_silent_and_manager_does_not_notify_self(): void
    {
        // Self-actor Warehouse Manager creating a check should NOT notify himself
        $this->actingAs($this->manager)
            ->post(route('stocktakes.store'), $this->checkPayload())
            ->assertSessionHasNoErrors();

        $check = InventoryCheck::query()->latest('id')->firstOrFail();
        $this->assertSame([], $this->managerMessages());

        $detail = $check->details()->firstOrFail();
        app(InventoryCheckService::class)->assignCounter($check, [$detail->id], $this->warehouseStaff->employee_id);
        app(InventoryCheckService::class)->start($check->fresh());

        $this->actingAs($this->warehouseStaff)
            ->put(route('stocktakes.details.update', $check), [
                'details' => [[
                    'id' => $detail->fresh()->id,
                    'dirty' => '1',
                    'actual_qty' => 10,
                    'lock_version' => $detail->fresh()->lock_version,
                ]],
            ])
            ->assertSessionHasNoErrors();

        // Admin completes stocktake -> must be SILENT
        $this->clearAllNotifications();
        $this->actingAs($this->admin)
            ->post(route('stocktakes.complete', $check), [
                'lock_version' => $check->fresh()->lock_version,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame([], $this->managerMessages());
    }

    public function test_adjustment_create_update_cancel_notify_manager_while_complete_is_silent(): void
    {
        $this->actingAs($this->admin);
        $service = app(InventoryCheckService::class);
        $check = $service->create($this->checkPayload(), []);
        $detail = $check->details()->firstOrFail();
        $service->assignCounter($check, [$detail->id], $this->warehouseStaff->employee_id);
        $service->start($check->fresh());
        $service->updateDetails($check->fresh(), [['id' => $detail->fresh()->id, 'actual_qty' => 7]]);
        $check = $service->complete($check->fresh());

        // 1. Admin creates StockAdjustment -> notifies Warehouse Manager (with nested URL)
        $this->clearAllNotifications();
        $this->actingAs($this->admin)
            ->post(route('stocktakes.adjustment.store', $check), [
                'adjustment_date' => now()->toDateString(),
                'note' => 'Tạo phiếu điều chỉnh',
                'detail_ids' => [$detail->id],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $adj = StockAdjustment::query()->latest('id')->firstOrFail();
        $this->assertSame(
            ["{$this->admin->display_name} đã tạo Phiếu điều chỉnh {$adj->code}"],
            $this->managerMessages()
        );
        $this->assertSame(
            "/stocktakes/{$check->id}/adjustment/{$adj->id}",
            $this->manager->notifications()->first()->data['url']
        );
        $this->assertSame(0, $this->admin->notifications()->count());
        $this->assertSame(0, $this->otherManager->notifications()->count());

        // 2. Admin updates StockAdjustment -> notifies Warehouse Manager
        $this->clearAllNotifications();
        $this->actingAs($this->admin)
            ->put(route('stocktakes.adjustment.update', [$check, $adj]), [
                'adjustment_date' => now()->toDateString(),
                'note' => 'Sửa phiếu điều chỉnh',
                'detail_ids' => [$detail->id],
                'lock_version' => $adj->fresh()->lock_version,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            ["{$this->admin->display_name} đã sửa Phiếu điều chỉnh {$adj->code}"],
            $this->managerMessages()
        );

        // 3. Admin cancels StockAdjustment -> notifies Warehouse Manager
        $this->clearAllNotifications();
        $this->actingAs($this->admin)
            ->post(route('stocktakes.adjustment.cancel', [$check, $adj]), [
                'lock_version' => $adj->fresh()->lock_version,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            ["{$this->admin->display_name} đã hủy Phiếu điều chỉnh {$adj->code}"],
            $this->managerMessages()
        );

        // 4. Create new adjustment and Admin approves/completes -> SILENT
        $this->actingAs($this->admin)
            ->post(route('stocktakes.adjustment.store', $check), [
                'adjustment_date' => now()->toDateString(),
                'note' => 'Phiếu duyệt',
                'detail_ids' => [$detail->id],
            ])
            ->assertSessionHasNoErrors();

        $adj2 = StockAdjustment::query()->latest('id')->firstOrFail();
        $this->clearAllNotifications();

        $this->actingAs($this->admin)
            ->post(route('stocktakes.adjustment.complete', [$check, $adj2]), [
                'lock_version' => $adj2->fresh()->lock_version,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame([], $this->managerMessages());
    }
}
