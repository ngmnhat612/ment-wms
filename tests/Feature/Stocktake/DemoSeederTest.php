<?php

namespace Tests\Feature\Stocktake;

use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Inventory\Stock;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Product;
use App\Models\Master\ReorderRule;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryCheckDetail;
use App\Enums\InventoryCheckStatus;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = [
        'uoms', 'categories', 'products', 'sns', 'brands', 'suppliers',
        'lots', 'serials', 'stocks', 'stock_ledger', 'stock_receipt', 'stock_issue',
        'reorder_rules', 'inventory_check', 'inventory_check_detail',
    ];

    private function productId(string $code): int
    {
        return Product::where('code', $code)->firstOrFail()->id;
    }

    private function stockOf(string $code): float
    {
        return (float) Stock::where('product_id', $this->productId($code))->sum('quantity');
    }

    public function test_seeding_twice_does_not_duplicate_data(): void
    {
        $this->seed(DatabaseSeeder::class);
        $counts = collect(self::TABLES)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()]);

        $this->seed(DatabaseSeeder::class);

        foreach ($counts as $table => $count) {
            $this->assertSame($count, DB::table($table)->count(), "Bảng {$table} bị nhân bản");
        }
    }

    public function test_demo_scenarios_exist(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Dưới Min (kể cả hết hàng) và một vật tư đủ hàng
        foreach (['DEMO-DUOIMIN' => true, 'DEMO-HETHANG' => true, 'DEMO-DUHANG' => false] as $code => $below) {
            $min = (float) ReorderRule::where('product_id', $this->productId($code))->value('min_qty');
            $this->assertSame($below, $this->stockOf($code) < $min, $code);
        }

        // Cận date: 2 lô sắp hết hạn trong 30 ngày, 1 lô đã quá hạn
        $lots = Lot::where('product_id', $this->productId('DEMO-CANDATE'))->get();
        $this->assertCount(4, $lots);
        $this->assertSame(2, $lots->filter(fn ($l) => $l->expiry_date->between(today(), today()->addDays(30)))->count());
        $this->assertSame(1, $lots->filter(fn ($l) => $l->expiry_date->lt(today()))->count());

        // Đọng kho: không có giao dịch xuất, nhập từ hơn 90 ngày trước
        $ledger = StockLedger::where('product_id', $this->productId('DEMO-DONG'))->get();
        $this->assertCount(1, $ledger);
        $this->assertTrue($ledger->first()->transaction_date->lt(now()->subDays(90)));
        $this->assertSame(45.0, $this->stockOf('DEMO-DOICHUNG'));

        $this->assertSame(3, Serial::where('product_id', $this->productId('DEMO-SERIAL'))->count());

        // Kiểm kê đã chốt số liệu, đếm đủ, có chênh lệch (chờ Điều chỉnh), không còn đóng băng kho
        $check = InventoryCheck::firstOrFail();
        $this->assertSame(InventoryCheckStatus::Adjusting, $check->status);
        $details = InventoryCheckDetail::where('inventory_check_id', $check->id)->get();
        $this->assertTrue($details->every(fn ($d) => $d->actual_qty !== null));
        $this->assertEqualsCanonicalizing(
            [-3.0, 2.0],
            $details->map(fn ($d) => (float) $d->actual_qty - (float) $d->system_qty)->filter()->values()->all()
        );
        $this->assertSame(0, $check->freezes()->whereNull('unfrozen_at')->count());
    }
}
