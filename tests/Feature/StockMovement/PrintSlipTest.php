<?php

namespace Tests\Feature\StockMovement;

use App\Enums\DocumentStatus;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** In phiếu nhập/xuất kho: nội dung, quyền theo bộ phận Kho, không đổi dữ liệu. */
class PrintSlipTest extends TestCase
{
    use \Tests\Concerns\SeedsPermissionCatalog;
    use RefreshDatabase;

    private Account $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->admin = Account::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);
    }

    public static function kinds(): array
    {
        return [
            'nhập' => [StockReceipt::class, 'receipts.print', 'receipt_date', 'Phiếu nhập kho'],
            'xuất' => [StockIssue::class, 'issues.print', 'issue_date', 'Phiếu xuất kho'],
        ];
    }

    #[DataProvider('kinds')]
    public function test_prints_one_and_many_lines_without_changing_data(string $model, string $route, string $dateColumn, string $title): void
    {
        foreach ([1, 40] as $count) {
            $document = $this->document($model, $dateColumn, "P-$count", $count);
            $updatedAt = $document->fresh()->updated_at;

            $response = $this->get(route($route, $document))->assertOk()->assertSee($title)->assertSee($document->code);
            foreach ($document->lines as $line) {
                $response->assertSee($line->product->code)->assertSee($line->note);
            }

            $this->assertSame(DocumentStatus::Draft, $document->fresh()->status);
            $this->assertEquals($updatedAt, $document->fresh()->updated_at);
            $this->assertSame(0, Stock::count());
        }
    }

    #[DataProvider('kinds')]
    public function test_only_warehouse_department_can_print(string $model, string $route, string $dateColumn): void
    {
        $document = $this->document($model, $dateColumn, 'P-1', 1);

        $this->actingAs($this->staff('Kho'))->get(route($route, $document))->assertOk();
        $this->actingAs($this->staff('Kinh doanh'))->get(route($route, $document))->assertForbidden();
    }

    #[DataProvider('kinds')]
    public function test_cancelled_or_missing_document_cannot_be_printed(string $model, string $route, string $dateColumn): void
    {
        $document = $this->document($model, $dateColumn, 'P-1', 1);
        $document->update(['status' => DocumentStatus::Cancelled]);

        $this->get(route($route, $document))->assertForbidden();
        $this->get(route($route, 999999))->assertNotFound();
    }

    private function staff(string $departmentName): Account
    {
        $department = Department::where('name', $departmentName)->first()
            ?? Department::factory()->create(['name' => $departmentName]);
        $account = Account::factory()->create([
            'employee_id' => Employee::factory()->create(['department_id' => $department->id])->id,
        ]);
        $account->assignRole(\Spatie\Permission\Models\Role::where('name', '!=', 'Admin')->pluck('name')->all());
        // Cấp riêng quyền xem, để kết quả chỉ còn phụ thuộc bộ phận.
        foreach (['receipt.view', 'issue.view'] as $permission) {
            \Illuminate\Support\Facades\DB::table('account_permission_overrides')->insert([
                'account_id'    => $account->id,
                'permission_id' => \Spatie\Permission\Models\Permission::where('name', $permission)->value('id'),
                'effect'        => 'allow',
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }

        return $account;
    }

    private function document(string $model, string $dateColumn, string $code, int $lines): StockReceipt|StockIssue
    {
        $document = $model::create([
            'code' => $code, 'warehouse_id' => Warehouse::factory()->create()->id,
            'created_by' => $this->admin->id, 'status' => DocumentStatus::Draft, $dateColumn => now(),
        ]);

        for ($i = 1; $i <= $lines; $i++) {
            $product = Product::factory()->create();
            $line = $document->lines()->create([
                'product_id' => $product->id, 'uom_id' => $product->uom_id, 'expected_qty' => $i,
                'note' => "Ghi chú tiếng Việt rất dài số $i " . str_repeat('kiểm tra kỹ ', 20) . '.',
            ]);
            $line->details()->create(['actual_qty' => $i]);
        }

        return $document->load('lines.product');
    }
}
