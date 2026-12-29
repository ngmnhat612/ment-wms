<?php

namespace Tests\Feature\Flow;

use App\Models\Master\Account;
use App\Models\Master\Warehouse;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use Database\Seeders\AccountSeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StockRequestEditTest extends TestCase
{
    use RefreshDatabase;

    public static function types(): array
    {
        return [
            'nhập' => ['stock-in-requests', StockInRequest::class, 'received_date'],
            'xuất' => ['stock-out-requests', StockOutRequest::class, 'issue_date'],
        ];
    }

    #[DataProvider('types')]
    public function test_edit_form_keeps_quantity_and_can_be_saved(string $route, string $model, string $dateColumn): void
    {
        $this->withoutVite();
        $this->seed([
            RoleSeeder::class, DepartmentSeeder::class, PermissionCatalogSeeder::class,
            EmployeeSeeder::class, AccountSeeder::class,
        ]);
        $this->actingAs(Account::where('username', 'manager@warehouse.local')->firstOrFail());
        $warehouse = Warehouse::factory()->create();

        $detail = [
            $dateColumn => now()->toDateString(),
            'product_code' => 'VT-EDIT-01',
            'product_name' => 'Vật tư thử',
            'uom_name' => 'Cái',
            'quantity' => 5,
        ];
        if ($route === 'stock-out-requests') {
            $detail['lot_number'] = 1;
        }

        $this->post(route("$route.store"), [
            'warehouse_id' => $warehouse->id,
            'details' => [$detail],
        ])->assertSessionHasNoErrors();
        $request = $model::firstOrFail();

        $row = $this->renderedRow($this->get(route("$route.edit", $request))->assertOk()->getContent());
        $this->assertSame('5', $row['quantity'] ?? null, 'Form Sửa phải hiện số lượng đã lưu');

        $row['quantity'] = '8';
        $this->put(route("$route.update", $request), [
            'warehouse_id' => $warehouse->id,
            'lock_version' => $request->lock_version,
            'details' => [$row],
        ])->assertSessionHasNoErrors();

        $this->assertEquals(8, (float) $request->details()->firstOrFail()->quantity);
    }

    private function renderedRow(string $html): array
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8">'.$html);
        $row = [];

        foreach ($dom->getElementsByTagName('input') as $input) {
            if (preg_match('/^details\[0\]\[(\w+)\]$/', $input->getAttribute('name'), $m)) {
                $row[$m[1]] = $input->getAttribute('value');
            }
        }

        return $row;
    }
}
