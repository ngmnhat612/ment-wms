<?php

namespace Tests\Feature\Stocktake;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Product;
use App\Models\Stocktake\StockAdjustment;
use App\Services\Stocktake\InventoryCheckService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Stocktake\Concerns\BuildsStocktakeFixtures;
use Tests\TestCase;

/**
 * Luồng chỉnh sửa phiếu điều chỉnh Nháp qua HTTP:
 * đổi dòng chênh lệch (nhả khóa dòng cũ, chiếm dòng mới), sửa tay actual_qty,
 * rồi duyệt cập nhật tồn kho theo bản đã sửa.
 */
class StockAdjustmentEditFlowTest extends TestCase
{
    use \Tests\Concerns\SeedsPermissionCatalog;
    use RefreshDatabase;
    use BuildsStocktakeFixtures;

    private Account $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->buildFixtures();

        $this->admin = Account::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);
    }

    public function test_edit_and_update_draft_adjustment_swaps_locked_lines_and_applies_override(): void
    {
        // Thêm vật tư thứ 2 để có 2 dòng chênh lệch độc lập
        $product2 = Product::factory()->create();
        $lot2     = Lot::create(['product_id' => $product2->id, 'lot_code' => 'L2', 'lot_number' => 2]);
        Stock::create([
            'warehouse_id'        => $this->warehouse->id,
            'product_id'          => $product2->id,
            'lot_id'              => $lot2->id,
            'current_location_id' => $this->locB->id,
            'quantity'            => 10,
            'reserved_qty'        => 0,
        ]);

        $check = $this->makeStartedCheck(InventoryCheckType::Quantity);
        $lines = $check->details()->orderBy('id')->get();
        $this->assertCount(2, $lines);

        app(InventoryCheckService::class)->updateDetails($check, [
            ['id' => $lines[0]->id, 'actual_qty' => 8, 'lock_version' => $lines[0]->lock_version],
            ['id' => $lines[1]->id, 'actual_qty' => 7, 'lock_version' => $lines[1]->lock_version],
        ]);
        $check = app(InventoryCheckService::class)->complete($check);

        // Tạo phiếu điều chỉnh chỉ chọn dòng 1
        $this->post(route('stocktakes.adjustment.store', $check), [
            'adjustment_date' => now()->toDateString(),
            'note'            => 'Bản đầu',
            'detail_ids'      => [$lines[0]->id],
        ])->assertSessionHasNoErrors();

        $adjustment = StockAdjustment::latest('id')->firstOrFail();
        $this->assertSame($adjustment->id, (int) $lines[0]->fresh()->locked_by_adjustment_id);
        $this->assertNull($lines[1]->fresh()->locked_by_adjustment_id);

        // Mở màn hình sửa
        $this->get(route('stocktakes.adjustment.edit', [$check, $adjustment]))->assertOk();

        // Cập nhật: bỏ dòng 1, chọn dòng 2, đồng thời sửa tay actual_qty dòng 2 từ 7 -> 6
        $this->put(route('stocktakes.adjustment.update', [$check, $adjustment]), [
            'lock_version'    => $adjustment->lock_version,
            'adjustment_date' => now()->toDateString(),
            'note'            => 'Đã đổi sang dòng 2',
            'detail_ids'      => [$lines[1]->id],
            'actual_qty'      => [$lines[1]->id => 6],
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('stocktakes.adjustment.show', [$check, $adjustment]));

        // Dòng 1 đã được nhả khóa, dòng 2 bị khóa và đồng bộ actual_qty = 6
        $this->assertNull($lines[0]->fresh()->locked_by_adjustment_id);
        $this->assertSame($adjustment->id, (int) $lines[1]->fresh()->locked_by_adjustment_id);
        $this->assertEquals(6, (float) $lines[1]->fresh()->actual_qty);
        $this->assertSame('Đã đổi sang dòng 2', $adjustment->fresh()->note);

        // Duyệt phiếu điều chỉnh -> chỉ tồn của vật tư 2 giảm từ 10 xuống 6, vật tư 1 giữ nguyên 10
        $this->post(route('stocktakes.adjustment.complete', [$check, $adjustment]), [
            'lock_version' => $adjustment->fresh()->lock_version,
        ])->assertSessionHas('success');

        $this->assertSame(DocumentStatus::Completed, $adjustment->fresh()->status);
        $this->assertEquals(10, (float) Stock::where('product_id', $this->product->id)->sum('quantity'));
        $this->assertEquals(6, (float) Stock::where('product_id', $product2->id)->sum('quantity'));
    }
}
