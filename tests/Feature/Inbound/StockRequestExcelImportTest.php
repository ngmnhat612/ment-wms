<?php

namespace Tests\Feature\Inbound;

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

        $export = new class($data) implements FromArray {
            public function __construct(private array $data) {}
            public function array(): array { return $this->data; }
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
}
