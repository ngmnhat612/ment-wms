<?php

namespace Tests\Feature\Validation;

use App\Models\Master\Department;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\PresenceVerifierInterface;
use Illuminate\Validation\Rules\Enum;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\TestCase;

/**
 * A11 tiêu chí 2.6: mỗi quy tắc trong FormRequest có test sai (và test biên hợp lệ cho max/min).
 * Bảng table() ghi cố định quy tắc mong đợi: xóa hoặc nới quy tắc trong request thì test đỏ.
 * unique/exists dùng presence verifier giả nên không cần dữ liệu.
 */
class FormRequestRulesTest extends TestCase
{
    use RefreshDatabase;

    public static function table(): array
    {
        return [
            'ActivityLog\\ActivityLogFilterRequest' => [
                'date_from' => 'date',
                'date_to' => 'date|after_or_equal:date_from',
                'causer_id' => 'integer',
                'log_name' => 'string|max:30',
                'subject_code' => 'string|max:50',
                'result' => 'in:success,failed',
                'event' => 'string|max:30',
                'subject_type' => 'string|max:150',
                'search' => 'string|max:50',
            ],
            'Auth\\LoginRequest' => [
                'username' => 'required|string',
                'password' => 'required|string',
            ],
            'Auth\\UpdateProfileRequest' => [
                'name' => 'required|string|max:200',
                'phone_number' => 'string|max:20|regex:/^[0-9+\\- ]+$/',
            ],
            'Master\\Account\\StoreAccountRequest' => [
                'employee_id' => 'required|exists:employees|unique:accounts',
                'username' => 'required|string|max:100|unique:accounts|regex:/^[a-z0-9@_.]+$/',
                'password' => 'required|confirmed|max:500',
                'role' => 'required|string|exists:roles',
                'account_status' => 'required|in:0,1',
            ],
            'Master\\Account\\UpdateAccountRequest' => [
                'role' => 'required|string|exists:roles',
                'new_password' => 'confirmed|max:500',
                'account_status' => 'required|in:0,1',
            ],
            'Master\\Brand\\StoreBrandRequest' => [
                'name' => 'required|string|max:200',
                'code' => 'string|max:20|regex:/^[A-Za-z0-9]+$/|unique:brands',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\Brand\\UpdateBrandRequest' => [
                'name' => 'required|string|max:200',
                'code' => 'string|max:20|regex:/^[A-Za-z0-9]+$/|unique:brands',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\Category\\StoreCategoryRequest' => [
                'code' => 'string|max:20|regex:/^[A-Za-z0-9]+$/|unique:categories',
                'name' => 'required|string|max:200',
                'parent_id' => 'exists:categories',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
                'location_id' => 'exists:locations',
            ],
            'Master\\Category\\UpdateCategoryRequest' => [
                'code' => 'required|string|max:50|regex:/^[A-Za-z0-9]+$/|unique:categories',
                'name' => 'required|string|max:200',
                'parent_id' => 'exists:categories',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
                'location_id' => 'exists:locations',
            ],
            'Master\\Department\\StoreDepartmentRequest' => [
                'name' => 'required|string|max:200',
                'code' => 'string|max:20|regex:/^[A-Za-z0-9]+$/|unique:departments',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\Department\\UpdateDepartmentRequest' => [
                'name' => 'required|string|max:200',
                'code' => 'string|max:20|regex:/^[A-Za-z0-9]+$/|unique:departments',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\Employee\\StoreEmployeeRequest' => [
                'code' => 'string|max:20|regex:/^[A-Za-z0-9]+$/|unique:employees',
                'name' => 'required|string|max:200',
                'phone_number' => 'string|max:20|regex:/^[0-9+\\- ]+$/',
                'department_id' => 'required|integer|exists:departments',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\Employee\\UpdateEmployeeRequest' => [
                'name' => 'required|string|max:200',
                'phone_number' => 'string|max:20|regex:/^[0-9+\\- ]+$/',
                'department_id' => 'required|integer|exists:departments',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\Location\\StoreLocationRequest' => [
                'parent_id' => 'exists:locations',
                'warehouse_id' => 'exists:warehouses',
                'code' => 'string|max:20|regex:/^[A-Za-z0-9]+$/|unique:locations',
                'name' => 'required|string|max:100',
                'type' => 'in:1,2',
                'status' => 'required|in:0,1',
                'note' => 'string|max:500',
            ],
            'Master\\Location\\UpdateLocationRequest' => [
                'parent_id' => 'exists:locations',
                'warehouse_id' => 'exists:warehouses',
                'code' => 'required|string|max:20|regex:/^[A-Za-z0-9]+$/|unique:locations',
                'name' => 'required|string|max:100',
                'type' => 'in:1,2',
                'status' => 'required|in:0,1',
                'note' => 'string|max:500',
            ],
            'Master\\Product\\StoreProductRequest' => [
                'code' => 'string|max:20|regex:/^[A-Za-z0-9]+$/|unique:products',
                'name' => 'required|string|max:200',
                'category_id' => 'required|exists:categories',
                'uom_name' => 'required|string|max:50',
                'specification' => 'string|max:500',
                'tracking_type' => 'required|in:1,2',
                'stock_rotation' => 'required|in:1,2,3',
                'status' => 'required|in:0,1',
                'image' => 'image|mimes:jpeg,png,jpg,webp|max:2048',
                'min_qty' => 'integer|min:0|max:99999999',
                'max_qty' => 'integer|min:0|max:99999999|gte:min_qty',
                'location_id' => 'exists:locations',
            ],
            'Master\\Product\\StoreProductVariantRequest' => [
                'parent_code' => 'required|string|regex:/^[A-Za-z0-9]+$/|exists:products',
                'code' => 'string|max:20|regex:/^[A-Za-z0-9.]+$/|unique:products',
                'name' => 'required|string|max:200',
                'specification' => 'string|max:500',
                'status' => 'required|in:0,1',
                'image' => 'image|mimes:jpeg,png,jpg,webp|max:2048',
                'min_qty' => 'integer|min:0|max:99999999',
                'max_qty' => 'integer|min:0|max:99999999|gte:min_qty',
                'location_id' => 'exists:locations',
            ],
            'Master\\Product\\UpdateProductRequest' => [
                'code' => 'string|max:20|unique:products',
                'name' => 'required|string|max:200',
                'category_id' => 'required|exists:categories',
                'uom_name' => 'required|string|max:50',
                'specification' => 'string|max:500',
                'tracking_type' => 'required|in:1,2',
                'stock_rotation' => 'required|in:1,2,3',
                'status' => 'required|in:0,1',
                'image' => 'image|mimes:jpeg,png,jpg,webp|max:2048',
                'min_qty' => 'integer|min:0|max:99999999',
                'max_qty' => 'integer|min:0|max:99999999|gte:min_qty',
                'location_id' => 'exists:locations',
            ],
            'Master\\PutawayRule\\StorePutawayRuleRequest' => [
                'apply_on' => 'required|in:product,category',
                'product_id' => 'required_if:apply_on,product|exists:products|unique:putaway_rules',
                'category_id' => 'required_if:apply_on,category|exists:categories|unique:putaway_rules',
                'warehouse_id' => 'required|exists:warehouses',
                'location_id' => 'required|exists:locations',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\PutawayRule\\UpdatePutawayRuleRequest' => [
                'product_id' => 'required_if:apply_on,product|exists:products|unique:putaway_rules',
                'category_id' => 'required_if:apply_on,category|exists:categories|unique:putaway_rules',
                'warehouse_id' => 'required|exists:warehouses',
                'location_id' => 'required|exists:locations',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\ReorderRule\\StoreReorderRuleRequest' => [
                'product_id' => 'required|exists:products|unique:reorder_rules',
                'warehouse_id' => 'required|exists:warehouses',
                'employee_id' => 'required|exists:employees',
                'min_qty' => 'required|numeric|min:0|max:99999999',
                'max_qty' => 'required|numeric|gte:min_qty|max:99999999',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\ReorderRule\\UpdateReorderRuleRequest' => [
                'product_id' => 'required|exists:products|unique:reorder_rules',
                'warehouse_id' => 'required|exists:warehouses',
                'employee_id' => 'required|exists:employees',
                'min_qty' => 'required|numeric|min:0|max:99999999',
                'max_qty' => 'required|numeric|gte:min_qty|max:99999999',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\Sn\\StoreSnRequest' => [
                'name' => 'required|string|max:200',
                'code' => 'string|max:20|regex:/^[A-Za-z0-9_]+$/|unique:sns',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\Sn\\UpdateSnRequest' => [
                'name' => 'required|string|max:200',
                'code' => 'string|max:20|regex:/^[A-Za-z0-9]+$/|unique:sns',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\Supplier\\StoreSupplierRequest' => [
                'code' => 'string|max:20|regex:/^[A-Za-z0-9]+$/|unique:suppliers',
                'name' => 'required|string|max:200',
                'tax_code' => 'string|max:20',
                'phone' => 'string|max:20|regex:/^[0-9+\\- ]+$/',
                'email' => 'email|max:100',
                'address' => 'string|max:200',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\Supplier\\UpdateSupplierRequest' => [
                'code' => 'string|max:20|regex:/^[A-Za-z0-9]+$/|unique:suppliers',
                'name' => 'required|string|max:200',
                'tax_code' => 'string|max:20',
                'phone' => 'string|max:20|regex:/^[0-9+\\- ]+$/',
                'email' => 'email|max:100',
                'address' => 'string|max:200',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\Uom\\StoreUomRequest' => [
                'code' => 'string|max:20|regex:/^[A-Za-z0-9]+$/|unique:uoms',
                'name' => 'required|string|max:50',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\Uom\\UpdateUomRequest' => [
                'name' => 'required|string|max:50',
                'code' => 'required|string|max:20|regex:/^[A-Za-z0-9]+$/|unique:uoms',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\WarehouseEmployee\\StoreWarehouseEmployeeRequest' => [
                'warehouse_id' => 'required|exists:warehouses',
                'employee_id' => 'required|exists:employees|unique:warehouse_employees',
                'is_primary' => 'boolean',
            ],
            'Master\\WarehouseEmployee\\UpdateWarehouseEmployeeRequest' => [
                'warehouse_id' => 'required|exists:warehouses',
                'employee_id' => 'required|exists:employees|unique:warehouse_employees',
                'is_primary' => 'boolean',
            ],
            'Master\\Warehouse\\StoreWarehouseRequest' => [
                'code' => 'string|max:50|unique:warehouses',
                'name' => 'required|string|max:200',
                'manager_id' => 'required|exists:employees',
                'phone' => 'string|max:20|regex:/^[0-9+\\- ]+$/',
                'address' => 'string|max:500',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Master\\Warehouse\\UpdateWarehouseRequest' => [
                'code' => 'required|string|max:50|unique:warehouses',
                'name' => 'required|string|max:200',
                'manager_id' => 'required|exists:employees',
                'phone' => 'string|max:20|regex:/^[0-9+\\- ]+$/',
                'address' => 'string|max:500',
                'note' => 'string|max:500',
                'status' => 'required|in:0,1',
            ],
            'Report\\AlertFilterRequest' => [
                'warehouse_id' => 'integer|exists:warehouses',
                'category_id' => 'integer|exists:categories',
                'days' => 'integer|min:0|max:3650',
            ],
            'Report\\StockSummaryRequest' => [
                'date_from' => 'date_format:Y-m-d',
                'date_to' => 'date_format:Y-m-d|after_or_equal:date_from',
                'warehouse_id' => 'integer|exists:warehouses',
                'category_id' => 'integer|exists:categories',
                'product_id' => 'integer|exists:products',
            ],
            'StockMovement\\StockIssueRequest' => [
                'warehouse_id' => 'required|exists:warehouses',
                'stock_out_request_id' => 'exists:stock_out_request',
                'code' => 'string|max:50|unique:stock_issue',
                'issue_date' => 'required|date',
                'note' => 'string|max:500',
                'lines' => 'required|array',
                'lines.*.product_id' => 'required|exists:products',
                'lines.*.uom_id' => 'required|exists:uoms',
                'lines.*.expected_qty' => 'required|numeric|min:0.001',
                'lines.*.actual_qty' => 'required|numeric|min:0',
                'lines.*.location_id' => 'required|exists:locations',
                'lines.*.receiver_id' => 'required|exists:employees',
                'lines.*.sn_id' => 'exists:sns',
                'lines.*.sub_warehouse' => 'string|max:50',
                'lines.*.note' => 'string|max:500',
                'lines.*.lot_number' => 'required|string|max:50',
                'lines.*.serial_numbers' => 'string|max:5000',
            ],
            'StockMovement\\StockReceiptRequest' => [
                'warehouse_id' => 'required|exists:warehouses',
                'stock_in_request_id' => 'exists:stock_in_request',
                'code' => 'string|max:50|unique:stock_receipt',
                'receipt_date' => 'required|date',
                'note' => 'string|max:500',
                'lines' => 'required|array',
                'lines.*.product_id' => 'required|exists:products',
                'lines.*.uom_id' => 'required|exists:uoms',
                'lines.*.expected_qty' => 'required|numeric|min:0.001',
                'lines.*.actual_qty' => 'required|numeric|min:0',
                'lines.*.location_id' => 'required|exists:locations',
                'lines.*.receiver_id' => 'required|exists:employees',
                'lines.*.sn_id' => 'exists:sns',
                'lines.*.supplier_id' => 'exists:suppliers',
                'lines.*.brand_id' => 'exists:brands',
                'lines.*.sub_warehouse' => 'string|max:50',
                'lines.*.reference_no' => 'string|max:100',
                'lines.*.note' => 'string|max:500',
                'lines.*.lot_number' => 'string|max:50',
                'lines.*.old_lot_id' => 'integer',
                'lines.*.serial_numbers' => 'string|max:5000',
                'lines.*.expiry_date' => 'date',
            ],
            'StockRequest\\StockInRequestRequest' => [
                'warehouse_id' => 'required|exists:warehouses',
                'code' => 'string|max:50|unique:stock_in_request',
                'note' => 'string|max:500',
                'details' => 'required|array',
                'details.*.reference_no' => 'string|max:100',
                'details.*.received_date' => 'required|date',
                'details.*.product_code' => 'string|max:50',
                'details.*.product_name' => 'string|max:200',
                'details.*.product_specification' => 'string|max:500',
                'details.*.brand_name' => 'string|max:200',
                'details.*.quantity' => 'required|numeric|min:0.001',
                'details.*.uom_name' => 'string|max:50',
                'details.*.lot_number' => 'integer|min:1',
                'details.*.note' => 'string|max:500',
                'details.*.new_product_code' => 'string|max:50',
                'details.*.qc_date' => 'date',
                'details.*.qc_employee_id' => 'exists:employees',
                'details.*.qc_result' => 'string|max:100',
                'details.*.rejected_qty' => 'numeric|min:0',
                'details.*.solution' => 'string|max:500',
                'details.*.requester_id' => 'exists:employees',
            ],
            'StockRequest\\StockOutRequestRequest' => [
                'warehouse_id' => 'required|exists:warehouses',
                'code' => 'string|max:50|unique:stock_out_request',
                'note' => 'string|max:500',
                'details' => 'required|array',
                'details.*.issue_date' => 'date',
                'details.*.product_code' => 'string|max:50',
                'details.*.product_name' => 'string|max:200',
                'details.*.quantity' => 'required|numeric|min:0.001',
                'details.*.uom_name' => 'string|max:50',
                'details.*.actual_qty' => 'required|numeric|min:0',
                'details.*.receiver_id' => 'exists:employees',
                'details.*.sn_code' => 'string|max:50',
                'details.*.lot_number' => 'integer|min:1',
                'details.*.note' => 'string|max:500',
                'details.*.serial_number' => 'string|max:500',
            ],
            'Stocktake\\AssignCounterRequest' => [
                'detail_ids' => 'required|array',
                'detail_ids.*' => 'integer',
                'employee_id' => 'integer|exists:employees',
            ],
            'Stocktake\\InventoryCheckRequest' => [
                'warehouse_id' => 'required|integer|exists:warehouses',
                'check_scope' => 'required|enum:1,2',
                'check_type' => 'required|enum:1,2,3',
                'check_date' => 'required|date',
                'purpose' => 'string|max:200',
                'note' => 'string|max:500',
                'location_ids' => 'required_if:check_scope,2|array',
                'location_ids.*' => 'integer|exists:locations',
            ],
            'Stocktake\\StockAdjustmentRequest' => [
                'adjustment_date' => 'required|date',
                'note' => 'string|max:500',
                'detail_ids' => 'required|array',
                'detail_ids.*' => 'integer|exists:inventory_check_detail',
                'actual_qty' => 'array',
                'actual_qty.*' => 'numeric|min:0',
                'actual_location_id' => 'array',
                'actual_location_id.*' => 'integer|exists:locations',
            ],
        ];
    }

    public static function requests(): array
    {
        $cases = [];
        foreach (self::table() as $request => $fields) {
            $cases[$request] = [$request, $fields];
        }

        return $cases;
    }

    #[DataProvider('requests')]
    public function test_each_rule_rejects_bad_value(string $request, array $fields): void
    {
        $rules = $this->rulesOf($request);

        foreach ($fields as $field => $spec) {
            $this->assertArrayHasKey($field, $rules, "$request.$field");
            $numeric = (bool) preg_match('/(^|\|)(numeric|integer)($|\|)/', $spec);

            foreach ($this->split($spec) as [$rule, $param]) {
                $label = "$request.$field [$rule]";
                [$data, $table] = $this->badCase($field, $rule, $param, $numeric);
                $asked = $this->fakePresence($rule === 'unique' ? 1 : 0);

                $validator = Validator::make($data, [$field => $rules[$field]]);
                $validator->passes();
                $failed = array_merge([], ...array_values($validator->failed()));

                // Rule::enum() báo lỗi theo tên lớp.
                $this->assertArrayHasKey($rule === 'enum' ? Enum::class : Str::studly($rule), $failed, $label);
                if ($table !== null) {
                    $this->assertContains($table, $asked->tables, $label);
                }

                if (in_array($rule, ['max', 'min'], true) && ! str_contains($spec, 'image')) {
                    $this->assertBoundaryAccepted($field, $rules[$field], $rule, $param, $numeric, $label);
                }
            }
        }
    }

    public function test_account_password_needs_8_characters_and_confirmation(): void
    {
        foreach (['Master\\Account\\StoreAccountRequest' => 'password', 'Master\\Account\\UpdateAccountRequest' => 'new_password'] as $request => $field) {
            $rules = [$field => $this->rulesOf($request)[$field]];
            $passes = fn (string $value, string $confirm) => Validator::make(
                [$field => $value, "{$field}_confirmation" => $confirm], $rules
            )->passes();

            $this->assertTrue($passes('12345678', '12345678'), $request);
            $this->assertFalse($passes('1234567', '1234567'), $request);
            $this->assertFalse($passes('12345678', '87654321'), $request);
            $this->assertFalse($passes(str_repeat('a', 501), str_repeat('a', 501)), $request);
        }
    }

    public function test_alert_before_expiry_is_required_only_for_fefo(): void
    {
        foreach (['Store', 'Update'] as $action) {
            $class = "App\\Http\\Requests\\Master\\Product\\{$action}ProductRequest";
            $passes = function (array $data) use ($class) {
                $rule = $this->requestOf($class, $data)->rules()['alert_before_expiry'];

                return Validator::make($data, ['alert_before_expiry' => $rule])->passes();
            };

            $this->assertFalse($passes(['stock_rotation' => 2]), $action);
            $this->assertFalse($passes(['stock_rotation' => 2, 'alert_before_expiry' => 0]), $action);
            $this->assertTrue($passes(['stock_rotation' => 2, 'alert_before_expiry' => 1]), $action);
            $this->assertTrue($passes(['stock_rotation' => 1]), $action);
        }
    }

    public function test_warehouse_department_name_is_reserved(): void
    {
        Department::factory()->create(['name' => 'Kho']);
        $rules = ['name' => $this->rulesOf('Master\\Department\\StoreDepartmentRequest')['name']];

        $this->assertFalse(Validator::make(['name' => ' kho '], $rules)->passes());
        $this->assertTrue(Validator::make(['name' => 'Kho lạnh'], $rules)->passes());
    }

    // ── Helper ──

    private function rulesOf(string $request): array
    {
        return $this->requestOf("App\\Http\\Requests\\$request")->rules();
    }

    /** Không gọi constructor: một số request nhận service qua constructor. */
    private function requestOf(string $class, array $data = []): object
    {
        $request = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        $request->initialize([], $data);
        $request->setMethod('POST');

        return $request;
    }

    private function split(string $spec): array
    {
        return array_map(fn ($r) => array_pad(explode(':', $r, 2), 2, null), explode('|', $spec));
    }

    private function wrap(string $field, mixed $value, array $extra = []): array
    {
        $data = $extra;
        data_set($data, str_replace('*', '0', $field), $value);

        return $data;
    }

    /** Trả về [dữ liệu sai, bảng DB quy tắc phải hỏi tới]. */
    private function badCase(string $field, string $rule, ?string $param, bool $numeric): array
    {
        $value = match ($rule) {
            'string'          => 123,
            'integer', 'numeric' => 'abc',
            'array', 'boolean' => 'abc',
            'date'            => 'khong-phai-ngay',
            'date_format'     => '22/12/2026',
            'email'           => 'sai-email',
            'regex'           => '!#',
            'in', 'enum'      => '999',
            'exists'          => '999999',
            'confirmed'       => 'abcdefgh1',
            'unique'          => 'TRUNG',
            'max'             => $numeric ? $param + 1 : str_repeat('a', $param + 1),
            // Ngay dưới mức tối thiểu: 0 → -1, 0.001 → 0, 1 → 0.
            'min'             => $param == 0 ? -1 : ($param < 1 ? 0 : $param - 1),
            'image', 'mimes'  => UploadedFile::fake()->create('a.txt', 1, 'text/plain'),
            default           => null,
        };

        if ($rule === 'max' && str_ends_with($field, 'image')) {
            $value = UploadedFile::fake()->create('a.png', $param + 1, 'image/png');
        }

        if ($rule === 'required') {
            // Dòng con: phải có dòng cha thì quy tắc mới chạy.
            $data = str_contains($field, '.*.') ? [Str::before($field, '.*') => [['x' => 1]]] : [];

            return [$data, null];
        }

        if ($rule === 'required_if') {
            [$other, $expected] = explode(',', $param);

            return [[$other => $expected], null];
        }

        if ($rule === 'after_or_equal') {
            return [$this->wrap($field, '2026-12-01', [$param => '2026-12-10']), null];
        }

        if ($rule === 'gte') {
            return [$this->wrap($field, 1, [$param => 10]), null];
        }

        return [$this->wrap($field, $value), in_array($rule, ['exists', 'unique'], true) ? $param : null];
    }

    private function assertBoundaryAccepted(string $field, mixed $rules, string $rule, string $param, bool $numeric, string $label): void
    {
        $value = $numeric ? $param + 0 : str_repeat('a', (int) $param);
        $this->fakePresence(0);

        $validator = Validator::make($this->wrap($field, $value, ['min_qty' => 0]), [$field => $rules]);
        $validator->passes();

        $this->assertArrayNotHasKey(Str::studly($rule), array_merge([], ...array_values($validator->failed())), "$label biên $param");
    }

    private function fakePresence(int $count): object
    {
        $fake = new class($count) implements PresenceVerifierInterface
        {
            public array $tables = [];

            public function __construct(private int $count) {}

            public function getCount($collection, $column, $value, $excludeId = null, $idColumn = null, array $extra = [])
            {
                $this->tables[] = $collection;

                return $this->count;
            }

            public function getMultiCount($collection, $column, array $values, array $extra = [])
            {
                $this->tables[] = $collection;

                return $this->count === 0 ? 0 : count($values);
            }

            public function setConnection($connection) {}
        };

        app('validator')->setPresenceVerifier($fake);

        return $fake;
    }
}
