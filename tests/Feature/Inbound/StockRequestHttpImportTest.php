<?php

namespace Tests\Feature\Inbound;

use App\Enums\ActiveStatus;
use App\Models\Master\Account;
use App\Models\Master\Product;
use App\Models\Master\Uom;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use App\Services\StockRequest\StockRequestExcelReader as Reader;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class StockRequestHttpImportTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPermissionCatalog;

    private Account $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        (new PermissionCatalogSeeder)->run();

        $this->admin = Account::factory()->create();
        $this->admin->assignRole('Admin');
    }

    private function makeExcelFile(array $rows, string $filename = 'import.xlsx'): UploadedFile
    {
        $export = new class($rows) implements FromArray
        {
            public function __construct(private array $rows) {}

            public function array(): array
            {
                return $this->rows;
            }
        };

        return UploadedFile::fake()->createWithContent($filename, Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));
    }

    public static function importRoutes(): array
    {
        return [
            'stock-in import' => ['stock-in-requests.import', Reader::IN_COLUMNS],
            'stock-out import' => ['stock-out-requests.import', Reader::OUT_COLUMNS],
        ];
    }

    #[DataProvider('importRoutes')]
    public function test_guest_and_unauthorized_user_cannot_import(string $routeName): void
    {
        $this->postJson(route($routeName), [])->assertUnauthorized();

        $noDeptUser = Account::factory()->create();
        $noDeptUser->assignRole('Nhân viên');
        $noDeptUser->employee->update(['department_id' => null]);

        $this->actingAs($noDeptUser)
            ->postJson(route($routeName), [])
            ->assertForbidden();
    }

    #[DataProvider('importRoutes')]
    public function test_rejects_missing_file_and_invalid_mime_types(string $routeName): void
    {
        $this->actingAs($this->admin);

        // Missing file
        $this->postJson(route($routeName), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        // Plain text file
        $txt = UploadedFile::fake()->createWithContent('bad.txt', 'hello world');
        $this->postJson(route($routeName), ['file' => $txt])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        // Disguised PHP script
        $php = UploadedFile::fake()->createWithContent('shell.php', '<?php echo "hi"; ?>');
        $this->postJson(route($routeName), ['file' => $php])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        $this->assertSame(0, StockInRequest::count());
        $this->assertSame(0, StockOutRequest::count());
    }

    #[DataProvider('importRoutes')]
    public function test_rejects_oversized_excel_file(string $routeName): void
    {
        $this->actingAs($this->admin);

        $oversized = UploadedFile::fake()->create(
            'oversized.xlsx',
            2500,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $this->postJson(route($routeName), ['file' => $oversized])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);
    }

    #[DataProvider('importRoutes')]
    public function test_corrupt_xlsx_returns_clean_422_without_500(string $routeName): void
    {
        $this->actingAs($this->admin);

        // Valid ZIP header bytes so MIME sniffer may classify as zip/xlsx, followed by invalid content
        $corrupt = UploadedFile::fake()->createWithContent(
            'corrupt.xlsx',
            "PK\x03\x04corrupted-zip-body-not-a-valid-spreadsheet"
        );

        $response = $this->postJson(route($routeName), ['file' => $corrupt]);

        $response->assertStatus(422);
        $this->assertNotEmpty($response->json('message') ?? $response->json('errors.file'));
        $this->assertSame(0, StockInRequest::count());
        $this->assertSame(0, StockOutRequest::count());
    }

    #[DataProvider('importRoutes')]
    public function test_missing_headers_and_empty_data_rows_return_422(string $routeName, array $columns): void
    {
        $this->actingAs($this->admin);

        // Missing required headers
        $wrongHeaders = $this->makeExcelFile([
            ['Cột lạ 1', 'Cột lạ 2'],
            ['Giá trị 1', 'Giá trị 2'],
        ]);

        $this->postJson(route($routeName), ['file' => $wrongHeaders])
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'File thiếu cột'));

        // Valid headers, zero data rows
        $headerOnly = $this->makeExcelFile([
            array_column(array_values($columns), 0),
        ]);

        $this->postJson(route($routeName), ['file' => $headerOnly])
            ->assertStatus(422)
            ->assertJsonPath('message', 'File không có dòng dữ liệu nào.');
    }

    public function test_valid_excel_uploads_return_parsed_rows_without_persisting_documents(): void
    {
        $this->actingAs($this->admin);

        $uom = Uom::factory()->create(['name' => 'Cái', 'status' => ActiveStatus::Active->value]);
        $product = Product::factory()->create(['code' => 'VTHTTP01', 'uom_id' => $uom->id]);

        $inFile = $this->makeExcelFile([
            array_column(array_values(Reader::IN_COLUMNS), 0),
            array_map(fn ($key) => match ($key) {
                'received_date' => '29/12/2026',
                'product_code' => $product->code,
                'product_name' => $product->name,
                'uom_name' => $uom->name,
                'quantity' => 5,
                default => null,
            }, array_keys(Reader::IN_COLUMNS)),
        ]);

        $this->postJson(route('stock-in-requests.import'), ['file' => $inFile])
            ->assertOk()
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.values.product_code', 'VTHTTP01')
            ->assertJsonPath('rows.0.errors', []);

        $outFile = $this->makeExcelFile([
            array_column(array_values(Reader::OUT_COLUMNS), 0),
            array_map(fn ($key) => match ($key) {
                'issue_date' => '29/12/2026',
                'product_code' => $product->code,
                'quantity' => 3,
                'actual_qty' => 3,
                'lot_number' => 1,
                default => null,
            }, array_keys(Reader::OUT_COLUMNS)),
        ]);

        $this->postJson(route('stock-out-requests.import'), ['file' => $outFile])
            ->assertOk()
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.values.product_code', 'VTHTTP01')
            ->assertJsonPath('rows.0.errors', []);

        $this->assertSame(0, StockInRequest::count());
        $this->assertSame(0, StockOutRequest::count());
    }
}
