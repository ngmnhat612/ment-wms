<?php

namespace Tests\Feature\Inventory;

use App\Enums\TrackingType;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Services\StockMovement\StockReceiptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class StockLedgerExportTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPermissionCatalog;

    public function test_export_follows_filters(): void
    {
        Carbon::setTestNow('2026-12-17 10:00:00');
        Excel::fake();

        $warehouse = Warehouse::factory()->create();
        $location = Location::factory()->create(['warehouse_id' => $warehouse->id]);
        $product = Product::factory()->create();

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
            function ($export) {
                $rows = $export->query()->get();
                $mapped = $export->map($rows->first());

                return $rows->count() === 1 && $mapped[10] === -4.0;
            },
        );
    }

    public function test_export_ignores_legacy_direction_param(): void
    {
        Carbon::setTestNow('2026-12-17 10:00:00');
        Excel::fake();

        $warehouse = Warehouse::factory()->create();
        $location = Location::factory()->create(['warehouse_id' => $warehouse->id]);
        $product = Product::factory()->create();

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
            fn ($export) => $export->query()->get()->count() === 2,
        );
    }

    public function test_export_groups_serials_and_renders_valid_xlsx_with_header_and_totals(): void
    {
        Carbon::setTestNow('2026-12-17 10:30:00');

        $user = $this->memberOf('Kho', 'Quản lý');
        $warehouse = Warehouse::factory()->create(['name' => 'Kho chính']);
        $location = Location::factory()->create([
            'warehouse_id' => $warehouse->id,
            'code' => 'VT0001',
            'name' => 'Khu A - Kệ 1',
        ]);
        $receiver = Employee::factory()->create();
        $product = Product::factory()->create([
            'code' => 'VT-SER-01',
            'name' => 'Cảm biến nhiệt',
            'tracking_type' => TrackingType::LotAndSerial->value,
        ]);

        $this->actingAs($user);

        $receipt = app(StockReceiptService::class)->create([
            'warehouse_id' => $warehouse->id,
            'receipt_date' => '2026-12-17',
            'note' => 'Nhập kiểm thử Excel',
        ], [[
            'product_id' => $product->id,
            'uom_id' => $product->uom_id,
            'expected_qty' => 3,
            'actual_qty' => 3,
            'location_id' => $location->id,
            'receiver_id' => $receiver->id,
            'lot_number' => '1',
            'serial_numbers' => 'SN-L1 SN-L2 SN-L3',
        ]]);
        app(StockReceiptService::class)->approve($receipt);

        $this->assertSame(3, StockLedger::count());

        $response = $this->get(route('inventory.ledger.export', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-17',
        ]))->assertOk();

        $file = $response->baseResponse->getFile()->getPathname();
        $spreadsheet = IOFactory::load($file);
        $sheet = $spreadsheet->getActiveSheet();

        $this->assertSame('Nhật ký giao dịch', $sheet->getTitle());
        $this->assertSame('NHẬT KÝ GIAO DỊCH KHO', $sheet->getCell('A1')->getValue());
        $this->assertStringContainsString('01/12/2026 - 17/12/2026', (string) $sheet->getCell('A2')->getValue());
        $this->assertStringContainsString('+3', (string) $sheet->getCell('A3')->getValue());

        $this->assertSame('STT', $sheet->getCell('A5')->getValue());
        $this->assertSame('Mã MenT', $sheet->getCell('E5')->getValue());
        $this->assertSame('Vị trí', $sheet->getCell('G5')->getValue());
        $this->assertSame('Sê-ri', $sheet->getCell('I5')->getValue());
        $this->assertSame('Số lượng', $sheet->getCell('K5')->getValue());

        $this->assertSame(6, $sheet->getHighestRow());
        $this->assertSame(1, (int) $sheet->getCell('A6')->getValue());
        $this->assertSame($receipt->code, $sheet->getCell('D6')->getValue());
        $this->assertSame('VT-SER-01', $sheet->getCell('E6')->getValue());
        $this->assertSame('Khu A - Kệ 1', $sheet->getCell('G6')->getValue());
        $this->assertSame('1', (string) $sheet->getCell('H6')->getValue());

        $serials = array_map('trim', explode(',', (string) $sheet->getCell('I6')->getValue()));
        sort($serials);
        $this->assertSame(['SN-L1', 'SN-L2', 'SN-L3'], $serials);

        $this->assertSame(3.0, (float) $sheet->getCell('K6')->getValue());
        $this->assertSame(0.0, (float) $sheet->getCell('L6')->getValue());
        $this->assertSame(3.0, (float) $sheet->getCell('M6')->getValue());
    }
}
