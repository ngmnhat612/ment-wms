<?php

namespace Tests\Feature\Inbound;

use App\Enums\ActiveStatus;
use App\Enums\TrackingType;
use App\Exports\StockRequestTemplateExport;
use App\Models\Master\Product;
use App\Models\Master\Uom;
use App\Services\StockRequest\StockRequestExcelReader as Reader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class StockRequestExcelImportTest extends TestCase
{
    use RefreshDatabase;

    private function file(array $columns, array ...$rows): UploadedFile
    {
        $data = [array_column(array_values($columns), 0)];

        foreach ($rows as $row) {
            $data[] = array_map(fn ($key) => $row[$key] ?? null, array_keys($columns));
        }

        $export = new class($data) implements FromArray
        {
            public function __construct(private array $data) {}

            public function array(): array
            {
                return $this->data;
            }
        };

        return UploadedFile::fake()->createWithContent('a.xlsx', Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));
    }

    public function test_reads_rows_and_marks_bad_cells(): void
    {
        $rows = app(Reader::class)->read($this->file(Reader::IN_COLUMNS,
            ['product_name' => 'Ốc', 'uom_name' => 'Cái', 'quantity' => 5, 'received_date' => '24/12/2026'],
            ['product_code' => 'KHONG-CO', 'quantity' => 'abc', 'received_date' => '31/02/2026', 'requester_id' => 'X'],
        ), Reader::IN_COLUMNS);

        $this->assertSame('2026-12-24', $rows[0]['values']['received_date']);
        $this->assertSame([], $rows[0]['errors']);
        $this->assertEqualsCanonicalizing(
            ['product_code', 'quantity', 'received_date', 'requester_id', 'product_name', 'uom_name'],
            array_keys($rows[1]['errors'])
        );
    }

    public function test_rejects_wrong_template(): void
    {
        $this->expectException(\DomainException::class);
        app(Reader::class)->read($this->file(Reader::OUT_COLUMNS, ['quantity' => 1]), Reader::IN_COLUMNS);
    }

    public function test_out_template_omits_product_name_and_uom_and_parses_comma_separated_serials(): void
    {
        $headers = (new StockRequestTemplateExport(Reader::OUT_COLUMNS))->array()[0];

        $this->assertContains('Mã vật tư', $headers);
        $this->assertNotContains('Tên vật tư', $headers);
        $this->assertNotContains('ĐVT', $headers);

        $product = Product::factory()->create([
            'code' => 'VT-OUT-01',
            'name' => 'Cảm biến quang',
            'tracking_type' => TrackingType::LotAndSerial,
        ]);

        $rows = app(Reader::class)->read($this->file(Reader::OUT_COLUMNS, [
            'issue_date' => '29/12/2026',
            'product_code' => 'VT-OUT-01',
            'quantity' => 2,
            'actual_qty' => 2,
            'lot_number' => 3,
            'serial_number' => 'SERI-001, SERI-002, SERI-001',
        ]), Reader::OUT_COLUMNS);

        $this->assertCount(1, $rows);
        $this->assertSame([], $rows[0]['errors']);
        $this->assertSame('VT-OUT-01', $rows[0]['values']['product_code']);
        $this->assertSame('Cảm biến quang', $rows[0]['values']['product_name']);
        $this->assertSame($product->uom->name, $rows[0]['values']['uom_name']);
        $this->assertSame('SERI-001 SERI-002', $rows[0]['values']['serial_number']);
    }

    public function test_in_import_uppercases_new_code_normalizes_uom_and_flags_conflicts(): void
    {
        Uom::factory()->create(['name' => 'Cái', 'status' => ActiveStatus::Active->value]);
        Product::factory()->create(['code' => 'EXISTING01']);

        $rows = app(Reader::class)->read($this->file(Reader::IN_COLUMNS,
            [
                'received_date' => '29/12/2026',
                'new_product_code' => 'vtnew01',
                'product_name' => 'Cảm biến mới',
                'uom_name' => 'cái',
                'quantity' => 5,
            ],
            [
                'received_date' => '29/12/2026',
                'new_product_code' => 'existing01',
                'product_name' => 'Trùng mã có sẵn',
                'uom_name' => 'Bộ mới',
                'quantity' => 2,
            ],
            [
                'received_date' => '29/12/2026',
                'new_product_code' => 'VTNEW01',
                'product_name' => 'Tên khác dòng 1',
                'uom_name' => 'Cái',
                'quantity' => 3,
            ],
        ), Reader::IN_COLUMNS);

        $this->assertSame([], $rows[0]['errors']);
        $this->assertSame('VTNEW01', $rows[0]['values']['new_product_code']);
        $this->assertSame('Cái', $rows[0]['values']['uom_name']);

        $this->assertArrayHasKey('new_product_code', $rows[1]['errors']);
        $this->assertSame('EXISTING01', $rows[1]['values']['new_product_code']);
        $this->assertSame('Bộ mới', $rows[1]['values']['uom_name']);

        $this->assertArrayHasKey('new_product_code', $rows[2]['errors']);
    }
}
