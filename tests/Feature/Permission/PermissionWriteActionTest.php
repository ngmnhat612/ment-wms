<?php

namespace Tests\Feature\Permission;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckStatus;
use App\Enums\InventoryCheckType;
use App\Models\Master\Account;
use App\Models\Master\Category;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\PutawayRule;
use App\Models\Master\ReorderRule;
use App\Models\Master\Sn;
use App\Models\Master\Supplier;
use App\Models\Master\Uom;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Services\Permission\PermissionOverrideService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\Feature\Stocktake\Concerns\BuildsStocktakeFixtures;
use Tests\TestCase;

class PermissionWriteActionTest extends TestCase
{
    use BuildsStocktakeFixtures, RefreshDatabase, SeedsPermissionCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    public static function deletableMasters(): array
    {
        return [
            'uom' => ['master.uom.destroy', Uom::class],
            'category' => ['master.category.destroy', Category::class],
            'supplier' => ['master.supplier.destroy', Supplier::class],
            'location' => ['master.location.destroy', Location::class],
            'product' => ['master.product.destroy', Product::class],
            'department' => ['master.department.destroy', Department::class],
            'project' => ['master.sn.destroy', Sn::class],
            'reorder rule' => ['master.reorder-rule.destroy', ReorderRule::class],
            'putaway rule' => ['master.putaway-rule.destroy', PutawayRule::class],
        ];
    }

    #[DataProvider('deletableMasters')]
    public function test_delete_master_data_is_forbidden_for_warehouse_staff(string $route, string $model): void
    {
        $this->actingAs(Account::factory()->create());
        $record = $model::factory()->create();

        $this->actingAs($this->memberOf('Kho'));

        $this->delete(route($route, $record))->assertForbidden();
        $this->assertModelExists($record);
    }

    public function test_receipt_and_issue_actions_are_forbidden_without_permission(): void
    {
        $this->buildFixtures();
        $receiver = Employee::factory()->create();
        $line = [
            'product_id' => $this->product->id, 'uom_id' => $this->product->uom_id,
            'expected_qty' => 2, 'actual_qty' => 0, 'location_id' => $this->locA->id,
            'receiver_id' => $receiver->id, 'lot_number' => '1',
        ];
        $header = ['warehouse_id' => $this->warehouse->id, 'code' => '', 'note' => 'A12', 'lines' => [$line]];
        $receiptData = $header + ['receipt_date' => now()->toDateString()];
        $issueData = $header + ['issue_date' => now()->toDateString()];

        $this->actingAsAdmin();
        $this->post(route('receipts.store'), $receiptData)->assertSessionHasNoErrors();
        $this->post(route('issues.store'), $issueData)->assertSessionHasNoErrors();
        $receipt = StockReceipt::query()->sole();
        $issue = StockIssue::query()->sole();

        $this->actingAs($this->memberOf('Kho'));
        $this->post(route('receipts.approve', $receipt))->assertForbidden();
        $this->post(route('issues.complete', $issue))->assertForbidden();

        $this->actingAs($this->memberOf('Điện', 'Quản lý'));
        $this->post(route('receipts.store'), $receiptData)->assertForbidden();
        $this->put(route('receipts.update', $receipt), $receiptData)->assertForbidden();
        $this->post(route('receipts.cancel', $receipt))->assertForbidden();
        $this->post(route('issues.store'), $issueData)->assertForbidden();
        $this->put(route('issues.update', $issue), $issueData)->assertForbidden();
        $this->post(route('issues.cancel', $issue))->assertForbidden();

        $this->assertSame(1, StockReceipt::count());
        $this->assertSame(1, StockIssue::count());
        $this->assertSame(DocumentStatus::Draft, $receipt->fresh()->status);
        $this->assertSame(DocumentStatus::Draft, $issue->fresh()->status);
    }

    public function test_stocktake_and_relocate_are_forbidden_for_warehouse_staff(): void
    {
        $this->buildFixtures();
        $check = $this->makeStartedCheck(InventoryCheckType::Quantity);

        $this->actingAs($this->memberOf('Kho'));

        $this->post(route('stocktakes.complete', $check))->assertForbidden();
        $this->post(route('stocktakes.cancel', $check))->assertForbidden();
        $this->post(route('inventory.updateLocation'), [
            'product_id' => $this->product->id, 'lot_id' => $this->lot->id,
            'from_location_id' => $this->locA->id, 'to_location_id' => $this->locB->id,
        ])->assertForbidden();

        $this->assertSame(InventoryCheckStatus::InProgress, $check->fresh()->status);
        $this->assertDatabaseHas('stocks', ['current_location_id' => $this->locA->id, 'quantity' => 10]);
    }

    public function test_json_endpoints_are_forbidden_without_permission(): void
    {
        $this->actingAs(Account::factory()->create());
        $product = Product::factory()->create();

        $this->actingAs($this->memberOf('Điện'));

        $this->getJson(route('issues.stock-locations', $product))->assertForbidden();
        $this->getJson(route('master.warehouse.checkCode', ['code' => 'X']))->assertForbidden();
    }

    public function test_stock_locations_endpoint_allows_issue_edit_only_override(): void
    {
        $admin = $this->actingAsAdmin();
        $staff = $this->memberOf('Điện');
        $product = Product::factory()->create();

        app(PermissionOverrideService::class)->apply($admin, $staff, [
            'issue.create' => 'deny',
            'issue.edit' => 'allow',
        ], 'Chỉ cho sửa phiếu xuất');

        $this->actingAs($staff->fresh())
            ->getJson(route('issues.stock-locations', $product))
            ->assertOk();
    }

    public function test_account_override_opens_and_closes_a_real_route(): void
    {
        $admin = $this->actingAsAdmin();
        $staff = $this->memberOf('Điện');
        $overrides = app(PermissionOverrideService::class);

        $this->actingAs($staff)->get(route('inventory.index'))->assertOk();
        $this->actingAs($staff)->get(route('inventory.ledger'))->assertForbidden();

        $this->actingAs($admin);
        $overrides->apply($admin, $staff, ['ledger.view' => 'allow'], 'Thử cấp');
        $this->actingAs($staff->fresh())->get(route('inventory.ledger'))->assertOk();

        $this->actingAs($admin);
        $overrides->apply($admin, $staff, ['ledger.view' => 'deny'], 'Thử chặn');
        $this->actingAs($staff->fresh())->get(route('inventory.ledger'))->assertForbidden();
    }

    private function actingAsAdmin(): Account
    {
        $admin = Account::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin);

        return $admin;
    }
}
