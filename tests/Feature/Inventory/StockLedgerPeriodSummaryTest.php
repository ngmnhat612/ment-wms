<?php

namespace Tests\Feature\Inventory;

use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Category;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Services\Inventory\StockLedgerService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockLedgerPeriodSummaryTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;
    private Location $location;
    private StockLedgerService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->warehouse = Warehouse::factory()->create();
        $this->location  = Location::factory()->create();
        $this->service   = app(StockLedgerService::class);
    }

    private function entry(
        Product $product,
        LedgerDirection $direction,
        float $qty,
        string $date,
        LedgerTransactionType $type = LedgerTransactionType::Receipt,
        ?Location $location = null,
        ?Warehouse $warehouse = null,
    ): void {
        StockLedger::create([
            'warehouse_id'     => ($warehouse ?? $this->warehouse)->id,
            'product_id'       => $product->id,
            'location_id'      => ($location ?? $this->location)->id,
            'transaction_type' => $type->value,
            'direction'        => $direction->value,
            'reference_id'     => 1,
            'reference_type'   => 'test',
            'reference_code'   => 'T1',
            'quantity'         => $qty,
            'balance_after'    => 0,
            'transaction_date' => $date,
        ]);
    }

    private function row($rows, Product $product, ?Warehouse $warehouse = null): object
    {
        return $rows->first(fn ($r) => $r->product_id === $product->id
            && $r->warehouse_id === ($warehouse ?? $this->warehouse)->id);
    }

    public function test_opening_in_out_and_closing_are_computed_per_period(): void
    {
        $p = Product::factory()->create();
        $this->entry($p, LedgerDirection::In, 100, '2026-11-20 09:00:00');   // trước kỳ
        $this->entry($p, LedgerDirection::Out, 30, '2026-11-30 23:59:59');   // trước kỳ
        $this->entry($p, LedgerDirection::In, 50, '2026-12-01 00:00:00', LedgerTransactionType::Receipt);
        $this->entry($p, LedgerDirection::Out, 20, '2026-12-15 10:00:00', LedgerTransactionType::Issue);
        $this->entry($p, LedgerDirection::In, 5, '2027-01-05 08:00:00');     // sau kỳ

        $row = $this->row($this->service->getPeriodSummary('2026-12-01', '2026-12-31'), $p);

        $this->assertSame(70.0, $row->opening_qty);
        $this->assertSame(50.0, $row->in_qty);
        $this->assertSame(20.0, $row->out_qty);
        $this->assertSame(100.0, $row->closing_qty);
    }

    public function test_date_to_includes_the_whole_last_day_but_not_the_next_day(): void
    {
        $p = Product::factory()->create();
        $this->entry($p, LedgerDirection::In, 7, '2026-12-31 23:59:59');
        $this->entry($p, LedgerDirection::In, 100, '2027-01-01 00:00:00');

        $row = $this->row($this->service->getPeriodSummary('2026-12-01', '2026-12-31'), $p);

        $this->assertSame(7.0, $row->in_qty);
        $this->assertSame(7.0, $row->closing_qty);
    }

    public function test_products_without_movement_are_kept_with_zero_quantities(): void
    {
        $idle = Product::factory()->create();

        $row = $this->row($this->service->getPeriodSummary('2026-12-01', '2026-12-31'), $idle);

        $this->assertNotNull($row);
        $this->assertSame([0.0, 0.0, 0.0, 0.0], [$row->opening_qty, $row->in_qty, $row->out_qty, $row->closing_qty]);
    }

    public function test_only_with_ledger_drops_pairs_without_entries_and_keeps_same_numbers(): void
    {
        $other = Warehouse::factory()->create();
        $moved = Product::factory()->create();
        $old = Product::factory()->create();    // chỉ có tồn đầu
        $future = Product::factory()->create(); // chỉ phát sinh sau kỳ
        Product::factory()->create();           // không phát sinh
        $this->entry($moved, LedgerDirection::In, 10, '2026-12-02 08:00:00');
        $this->entry($old, LedgerDirection::In, 4, '2026-11-02 08:00:00', warehouse: $other);
        $this->entry($future, LedgerDirection::In, 9, '2027-01-02 08:00:00');

        $rows = $this->service->getPeriodSummary('2026-12-01', '2026-12-31', onlyWithLedger: true);

        $this->assertEqualsCanonicalizing([$moved->id, $old->id], $rows->pluck('product_id')->all());
        $this->assertSame(10.0, $this->row($rows, $moved)->closing_qty);
        $this->assertSame(4.0, $this->row($rows, $old, $other)->opening_qty);

        $one = $this->service->getPeriodSummary('2026-12-01', '2026-12-31', $other->id, onlyWithLedger: true);
        $this->assertSame([$old->id], $one->pluck('product_id')->all());
    }

    public function test_adjustments_count_by_direction(): void
    {
        $p = Product::factory()->create();
        $this->entry($p, LedgerDirection::In, 10, '2026-12-02 08:00:00', LedgerTransactionType::Adjust);
        $this->entry($p, LedgerDirection::Out, 4, '2026-12-03 08:00:00', LedgerTransactionType::Adjust);

        $row = $this->row($this->service->getPeriodSummary('2026-12-01', '2026-12-31'), $p);

        $this->assertSame(10.0, $row->in_qty);
        $this->assertSame(4.0, $row->out_qty);
        $this->assertSame(6.0, $row->closing_qty);
    }

    public function test_virtual_locations_are_ignored(): void
    {
        $virtual = Location::factory()->create();
        DB::table('locations')->where('id', $virtual->id)->update(['type' => 2]);
        $p = Product::factory()->create();
        $this->entry($p, LedgerDirection::In, 10, '2026-12-02 08:00:00');
        $this->entry($p, LedgerDirection::In, 999, '2026-12-02 09:00:00', location: $virtual);
        $this->entry($p, LedgerDirection::Out, 888, '2026-11-02 09:00:00', location: $virtual);

        $row = $this->row($this->service->getPeriodSummary('2026-12-01', '2026-12-31'), $p);

        $this->assertSame(0.0, $row->opening_qty);
        $this->assertSame(10.0, $row->in_qty);
        $this->assertSame(10.0, $row->closing_qty);
    }

    public function test_rows_are_split_by_warehouse_and_filterable(): void
    {
        $other = Warehouse::factory()->create();
        $p = Product::factory()->create();
        $this->entry($p, LedgerDirection::In, 10, '2026-12-02 08:00:00');
        $this->entry($p, LedgerDirection::In, 3, '2026-12-02 08:00:00', warehouse: $other);

        $all = $this->service->getPeriodSummary('2026-12-01', '2026-12-31');
        $this->assertSame(10.0, $this->row($all, $p)->in_qty);
        $this->assertSame(3.0, $this->row($all, $p, $other)->in_qty);

        $one = $this->service->getPeriodSummary('2026-12-01', '2026-12-31', $other->id);
        $this->assertSame([$other->id], $one->pluck('warehouse_id')->unique()->values()->all());
    }

    public function test_filters_by_product_and_categories(): void
    {
        $catA = Category::factory()->create();
        $catB = Category::factory()->create();
        $a = Product::factory()->create(['category_id' => $catA->id]);
        $b = Product::factory()->create(['category_id' => $catB->id]);

        $byCat = $this->service->getPeriodSummary('2026-12-01', '2026-12-31', null, null, [$catA->id]);
        $this->assertSame([$a->id], $byCat->pluck('product_id')->all());

        $byProduct = $this->service->getPeriodSummary('2026-12-01', '2026-12-31', null, $b->id);
        $this->assertSame([$b->id], $byProduct->pluck('product_id')->all());

        $emptyList = $this->service->getPeriodSummary('2026-12-01', '2026-12-31', null, null, []);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $emptyList->pluck('product_id')->all());
    }

    public function test_rejects_reversed_dates(): void
    {
        $this->expectException(DomainException::class);
        $this->service->getPeriodSummary('2026-12-31', '2026-12-01');
    }

    public function test_rejects_malformed_date(): void
    {
        $this->expectException(DomainException::class);
        $this->service->getPeriodSummary('31/12/2026', '2026-12-31');
    }
}
