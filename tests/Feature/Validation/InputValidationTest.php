<?php

namespace Tests\Feature\Validation;

use App\Http\Requests\Master\Employee\StoreEmployeeRequest;
use App\Http\Requests\Master\Supplier\StoreSupplierRequest;
use App\Http\Requests\Master\Warehouse\StoreWarehouseRequest;
use App\Http\Requests\StockRequest\StockInRequestRequest;
use App\Http\Requests\StockRequest\StockOutRequestRequest;
use App\Models\Master\Account;
use App\Models\Master\Warehouse;
use App\Services\Master\WarehouseService;
use Database\Seeders\AccountSeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** A11: kiểm tra input. */
class InputValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([
            RoleSeeder::class, DepartmentSeeder::class, PermissionCatalogSeeder::class,
            EmployeeSeeder::class, AccountSeeder::class,
        ]);
        $this->actingAs(Account::where('username', 'admin@warehouse.local')->firstOrFail());
    }

    public function test_business_error_keeps_input_and_reopens_edit_form(): void
    {
        $warehouse = Warehouse::factory()->create(['code' => 'KHO1', 'name' => 'Kho cũ']);
        $this->mock(WarehouseService::class, function ($mock) {
            $mock->shouldReceive('update')->andThrow(new RuntimeException('Lỗi nghiệp vụ thử'));
            $mock->shouldReceive('search')->andReturn(
                \App\Models\Master\Warehouse::query()->paginate()
            );
        });
        $index = route('master.warehouse.index');

        $this->from($index)
            ->put(route('master.warehouse.update', $warehouse), [
                'id' => $warehouse->id, 'code' => 'KHO1', 'name' => 'Tên mới', 'status' => 1,
                'manager_id' => Account::where('username', 'manager@warehouse.local')->value('employee_id'),
            ])
            ->assertRedirect($index)
            ->assertSessionHasErrors('form')
            ->assertSessionHasInput('name', 'Tên mới')
            ->assertSessionHasInput('id', $warehouse->id);
    }

    public function test_edit_form_keeps_record_id_after_error(): void
    {
        $this->withSession(['_old_input' => ['id' => 7, 'name' => 'x']]);

        foreach (['brand' => 'brandFormId', 'warehouse' => 'whFormId'] as $module => $field) {
            if (! \Illuminate\Support\Facades\Route::has("master.$module.index")) {
                continue;
            }
            $this->get(route("master.$module.index"))->assertOk()
                ->assertSee('id="' . $field . '" value="7"', false);
        }
    }

    public static function phones(): array
    {
        return [['0901234567', true], ['+84 90-123', true], ['09ab', false], ['abc', false]];
    }

    #[DataProvider('phones')]
    public function test_phone_rule(string $value, bool $valid): void
    {
        $cases = [
            'phone_number' => (new StoreEmployeeRequest)->rules()['phone_number'],
            'phone'        => (new StoreSupplierRequest)->rules()['phone'],
        ];
        $cases['warehouse'] = (new StoreWarehouseRequest)->rules()['phone'];

        foreach ($cases as $name => $rule) {
            $this->assertSame($valid, Validator::make(['v' => $value], ['v' => $rule])->passes(), "$name: $value");
        }
    }

    public function test_request_line_uom_and_lot_rules(): void
    {
        foreach ([new StockInRequestRequest, new StockOutRequestRequest] as $request) {
            $rules = $request->rules();
            $check = fn (string $key, $value) => Validator::make(['v' => $value], ['v' => $rules[$key]])->passes();

            $this->assertTrue($check('details.*.uom_name', str_repeat('a', 50)));
            $this->assertFalse($check('details.*.uom_name', str_repeat('a', 51)));
            $this->assertTrue($check('details.*.lot_number', '3'));
            $this->assertFalse($check('details.*.lot_number', 'L3'));
        }
    }

    public function test_report_filter_errors_are_shown(): void
    {
        $this->from(route('reports.index'))
            ->followingRedirects()
            ->get(route('reports.index', ['date_from' => 'sai-ngay']))
            ->assertOk()
            ->assertSee('data-form-errors', false);
    }
}
