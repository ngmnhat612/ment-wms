<?php

namespace Tests\Feature\Inventory;

use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class StockLedgerExportTest extends TestCase
{
    use \Tests\Concerns\SeedsPermissionCatalog;
    use RefreshDatabase;

    public function test_export_follows_filters(): void
    {
        Carbon::setTestNow('2026-12-17 10:00:00');
        Excel::fake();

        $warehouse = Warehouse::factory()->create();
        $location  = Location::factory()->create();
        $product   = Product::factory()->create();

        foreach ([[1, 1, 10], [2, 2, 4]] as [$type, $direction, $qty]) {
            StockLedger::create([
                'warehouse_id' => $warehouse->id, 'product_id' => $product->id,
                'location_id' => $location->id, 'transaction_type' => $type,
                'direction' => $direction, 'quantity' => $qty, 'balance_after' => 0,
                'reference_id' => 1, 'reference_type' => 'test', 'reference_code' => 'T1',
                'transaction_date' => '2026-12-10 08:00:00',
            ]);
        }

        $this->actingAs($this->memberOf('Kho', 'Quản lý'))
            ->get(route('inventory.ledger.export', ['transaction_type' => 2]))
            ->assertOk();

        Excel::assertDownloaded(
            'nhat-ky-giao-dich-20261217-100000.xlsx',
            fn ($export) => $export->query()->count() === 1 && $export->map($export->query()->first())[12] === -4.0,
        );
    }

    public function test_export_ignores_legacy_direction_param(): void
    {
        Carbon::setTestNow('2026-12-17 10:00:00');
        Excel::fake();

        $warehouse = Warehouse::factory()->create();
        $location  = Location::factory()->create();
        $product   = Product::factory()->create();

        foreach ([[1, 1, 10], [2, 2, 4]] as [$type, $direction, $qty]) {
            StockLedger::create([
                'warehouse_id' => $warehouse->id, 'product_id' => $product->id,
                'location_id' => $location->id, 'transaction_type' => $type,
                'direction' => $direction, 'quantity' => $qty, 'balance_after' => 0,
                'reference_id' => 1, 'reference_type' => 'test', 'reference_code' => 'T1',
                'transaction_date' => '2026-12-10 08:00:00',
            ]);
        }

        $this->actingAs($this->memberOf('Kho', 'Quản lý'))
            ->get(route('inventory.ledger.export', ['direction' => 2]))
            ->assertOk();

        Excel::assertDownloaded(
            'nhat-ky-giao-dich-20261217-100000.xlsx',
            fn ($export) => $export->query()->count() === 2,
        );
    }
}
