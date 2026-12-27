<?php

namespace Tests\Feature\Permission;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckStatus;
use App\Enums\InventoryCheckType;
use App\Models\ActivityLog;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Category;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\PutawayRule;
use App\Models\Master\ReorderRule;
use App\Models\Master\Sn;
use App\Models\Master\Supplier;
use App\Models\Master\Uom;
use App\Models\Master\Warehouse;
use App\Models\Master\WarehouseEmployee;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\StockAdjustment;
use App\Services\Permission\PermissionResolver;
use App\Services\Stocktake\InventoryCheckService;
use DOMDocument;
use DOMXPath;
use Database\Seeders\AccountSeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TC-PM-UI-001..088 × 6 nhóm: menu và nút trong HTML trả về khớp ma trận quyền
 * (REQ-PERM-001..088). Có quyền thì phải thấy, không có quyền thì không được thấy.
 *
 * Không kiểm: JavaScript, CSS, nút dựng phía trình duyệt. Expected chép từ
 * 02_REQUIREMENT_TRACEABILITY_MATRIX.md, không đọc config/permission_catalog.php.
 */
class PermissionUiVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private const GROUPS = [
        'AD' => ['admin'],
        'QLK' => ['manager'],
        'NVK' => ['employee'],
        'QLX' => ['electricmanager', 'supplymanager'],
        'NVX' => ['electricemployee', 'otheremployee'],
        'KBP' => ['nodepartment'],
    ];

    private const ALL = '111110';
    private const KHO_QL = '110000';
    private const KHO = '111000';
    private const QL = '110100';
    private const ADMIN = '100000';

    /** Quyền không có menu/nút riêng trên giao diện hiện tại (giữ PARTIAL). */
    private const NO_UI = [
        'brand.view', 'brand.create', 'brand.edit', 'brand.delete', // chức năng đang ẩn
        'warehouse.view',  // mục menu Kho hàng đang ẩn
        'account.view',    // không có menu/nút riêng, nằm trong trang Nhân viên
        'account.delete',  // trang Nhân viên không có nút xóa tài khoản
    ];

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([
            RoleSeeder::class, DepartmentSeeder::class, PermissionCatalogSeeder::class,
            WarehouseSeeder::class, EmployeeSeeder::class, AccountSeeder::class,
        ]);

        // EmployeeFactory sinh mã NV#### ngẫu nhiên nên có thể trùng NV0001..NV0007 của seeder (flaky).
        Employee::query()->get()->each(
            fn (Employee $e) => $e->update(['code' => 'SEED-'.$e->id])
        );

        // 03: QL Cung ứng không có trong AccountSeeder.
        $supply = Account::factory()->create([
            'username' => 'supplymanager@warehouse.local',
            'employee_id' => Employee::factory()->create([
                'department_id' => Department::firstWhere('name', 'Cung ứng')->id,
            ])->id,
        ]);
        $supply->assignRole('Quản lý');
    }

    private static function matrix(): array
    {
        $rows = [];
        $add = function (string $allowed, array $permissions) use (&$rows) {
            foreach ($permissions as $permission) {
                $rows[] = [$permission, $allowed];
            }
        };
        $crud = fn (string $module) => ["{$module}.create", "{$module}.edit", "{$module}.delete"];

        // Đúng thứ tự REQ-PERM-001..088 để số TC khớp.
        $add(self::ALL, ['project.view', 'product.view', 'category.view', 'putaway_rule.view', 'supplier.view', 'location.view']);
        $add(self::KHO_QL, [...$crud('project'), ...$crud('product'), ...$crud('category'), ...$crud('putaway_rule'), ...$crud('supplier'), ...$crud('location')]);
        $add(self::ALL, ['reorder_rule.view']);
        $add(self::QL, $crud('reorder_rule'));
        $add(self::KHO_QL, ['uom.view', ...$crud('uom'), 'brand.view', ...$crud('brand'), 'department.view', ...$crud('department')]);
        $add(self::ALL, ['stock_request.view']);
        $add(self::QL, ['stock_request.create', 'stock_request.edit', 'stock_request.cancel', 'stock_request.complete']);
        $add(self::ALL, ['receipt.view', 'issue.view']);
        $add(self::KHO, ['receipt.create', 'receipt.edit', 'receipt.cancel', 'issue.create', 'issue.edit', 'issue.cancel']);
        $add(self::KHO_QL, ['receipt.approve', 'issue.complete']);
        $add(self::KHO, ['stocktake.view']);
        $add(self::KHO_QL, ['stocktake.create', 'stocktake.edit', 'stocktake.manage', 'stocktake.cancel', 'stocktake.export']);
        $add(self::KHO, ['adjustment.view']);
        $add(self::KHO_QL, ['adjustment.create', 'adjustment.edit', 'adjustment.complete', 'adjustment.cancel']);
        $add(self::KHO, ['inventory.view']);
        $add(self::KHO_QL, ['inventory.relocate']);
        $add(self::KHO, ['ledger.view']);
        $add(self::KHO_QL, ['ledger.export']);
        $add(self::KHO, ['report.view']);
        $add(self::KHO_QL, ['report.export']);
        $add(self::KHO, ['dashboard.view']);
        $add(self::ADMIN, [
            'warehouse.view', ...$crud('warehouse'), 'employee.view', ...$crud('employee'),
            'account.view', ...$crud('account'), 'permission.manage', 'activity_log.view',
        ]);

        return $rows;
    }

    public static function cases(): array
    {
        $cases = [];

        foreach (self::matrix() as $i => [$permission, $allowed]) {
            if (in_array($permission, self::NO_UI, true)) {
                continue;
            }

            foreach (array_keys(self::GROUPS) as $g => $group) {
                $cases[sprintf('TC-PM-UI-%03d-%s %s', $i + 1, $group, $permission)] = [$permission, $group, $allowed[$g] === '1'];
            }
        }

        return $cases;
    }

    public function test_only_the_listed_permissions_are_left_out(): void
    {
        $covered = array_unique(array_column(self::cases(), 0));

        $this->assertCount(80, $covered);
        $this->assertEqualsCanonicalizing(array_keys(config('permission_catalog')), [...$covered, ...self::NO_UI]);
    }

    /** TC-PERM-042 (REQ-PERM-130): trang quyền đổi theo bộ phận/chức vụ mới, giữ quyền riêng. */
    public function test_tc_perm_042_account_page_follows_new_department_and_role(): void
    {
        $account = Account::where('username', 'employee@warehouse.local')->firstOrFail();
        $this->be_('admin@warehouse.local');
        $this->put(route('permissions.account.save', $account), [
            'overrides' => ['report.export' => 'allow', 'stock_request.create' => 'deny'], 'reason' => 'TC-042',
        ])->assertSessionHasNoErrors();

        // quyền => [mặc định, quyền riêng, hiệu lực]
        $assertRows = function (array $expected) use ($account) {
            // Resolver nhớ quyền theo request; test dùng chung một container nên phải giả lập request mới.
            $this->app->forgetScopedInstances();
            $html = $this->get(route('permissions.account', $account))->assertOk()->getContent();

            foreach ($expected as $permission => $row) {
                $this->assertSame($row, $this->row($html, $permission), $permission);
            }
        };

        $assertRows(['receipt.create' => ['Có', '', 'Hoạt động'], 'reorder_rule.create' => ['Không', '', 'Ngưng']]);

        $this->put(route('master.employee.update', $account->employee), [
            'name' => $account->employee->name, 'status' => 1,
            'department_id' => Department::where('name', 'Điện')->value('id'),
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $assertRows([
            'receipt.create' => ['Không', '', 'Ngưng'],
            'report.export' => ['Không', 'allow', 'Hoạt động'],
            'stock_request.create' => ['Không', 'deny', 'Ngưng'],
        ]);

        $this->put(route('master.employee.account.update', $account->employee), [
            'role' => 'Quản lý', 'account_status' => 1,
        ])->assertSessionHasNoErrors();

        $assertRows([
            'reorder_rule.create' => ['Có', '', 'Hoạt động'],
            'report.export' => ['Không', 'allow', 'Hoạt động'],
            'stock_request.create' => ['Có', 'deny', 'Ngưng'],
        ]);
    }

    /** Dòng của một quyền trong trang quyền theo người dùng. */
    private function row(string $html, string $permission): array
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        $xpath = new DOMXPath($dom);
        $tr = $xpath->query('//tr[.//select[@name="overrides[' . $permission . ']"]]')->item(0);
        $this->assertNotNull($tr, "không thấy dòng {$permission}");

        return [
            trim($xpath->query('./td[2]', $tr)->item(0)->textContent),
            (string) $xpath->query('.//option[@selected]', $tr)->item(0)?->getAttribute('value'),
            trim($xpath->query('./td[4]', $tr)->item(0)->textContent),
        ];
    }

    #[DataProvider('cases')]
    public function test_menu_and_buttons_follow_permission(string $permission, string $group, bool $allowed): void
    {
        foreach ($this->controls($permission) as $name => [$url, $xpath]) {
            $this->be_('admin@warehouse.local');
            $target = $url(); // tạo dữ liệu bằng Admin

            foreach (self::GROUPS[$group] as $user) {
                $label = "{$user} {$permission} [{$name}]";
                $this->be_("{$user}@warehouse.local");
                $this->flushSession();
                $response = $this->get($target);
                $status = $response->getStatusCode();

                // Có quyền thì trang phải mở được. Không có quyền: trang bị chặn hoặc không có nút.
                if ($allowed) {
                    $this->assertSame(200, $status, "{$label}: trang chứa nút phải mở được");
                } else {
                    $this->assertContains($status, [200, 302, 403], $label);
                }

                $found = $status === 200 && $this->count_($response->getContent(), $xpath) > 0;
                $this->assertSame($allowed, $found, "{$label}: " . ($allowed ? 'thiếu' : 'thừa') . ' menu/nút');
            }
        }
    }

    private function count_(string $html, string $xpath): int
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();

        return (new DOMXPath($dom))->query($xpath)->length;
    }

    private function be_(string $username): void
    {
        $this->actingAs(Account::where('username', $username)->firstOrFail());
    }

    private function next(): string
    {
        return 'UI' . (++$this->seq);
    }

    // ── Selector ────────────────────────────────────────────────────────────

    /** Link trong sidebar. */
    private function menu(string $route): array
    {
        return [fn () => route('profile.edit'), '//*[@id="sidebar"]//a[@href="' . route($route) . '"]'];
    }

    /** Link ngoài sidebar trỏ đúng URL. */
    private static function link(string $url): string
    {
        return '//a[@href="' . $url . '" and not(ancestor::*[@id="sidebar"])]';
    }

    private static function modalTrigger(string $modal): string
    {
        return '//button[@data-coreui-target="#' . $modal . '"]';
    }

    /**
     * Nút trên trang danh mục: tạo mở form rỗng, sửa mở form có tham số, xóa gọi confirmDelete.
     */
    private function masterButton(string $verb, string $route, string $open = 'openModal'): array
    {
        $xpath = match ($verb) {
            'create' => "//button[contains(@onclick, '{$open}()')]",
            'edit' => "//button[(contains(@onclick, '{$open}(') and not(contains(@onclick, '{$open}()'))) or @title='Chỉnh sửa' or @title='Sửa hồ sơ']",
            'delete' => "//button[@data-delete-trigger or @data-delete-emp-id or contains(@onclick, 'confirmDelete(')]",
        };

        return [fn () => route($route), $xpath];
    }

    // ── Menu/nút theo từng quyền ───────────────────────────────────────────

    private function controls(string $permission): array
    {
        [$module, $verb] = explode('.', $permission);

        $masters = [
            'project' => ['master.sn.index', Sn::class],
            'product' => ['master.product.index', Product::class, 'openForm'],
            'category' => ['master.category.index', Category::class],
            'putaway_rule' => ['master.putaway-rule.index', PutawayRule::class],
            'supplier' => ['master.supplier.index', Supplier::class],
            'location' => ['master.location.index', Location::class],
            'reorder_rule' => ['master.reorder-rule.index', ReorderRule::class],
            'uom' => ['master.uom.index', Uom::class],
            'department' => ['master.department.index', Department::class],
            'warehouse' => ['master.warehouse.index', Warehouse::class],
            'employee' => ['master.employee.index', Employee::class, 'openEmployeeModal'],
        ];

        if (isset($masters[$module])) {
            [$route, $model] = $masters[$module];

            if ($verb === 'view') {
                return ['menu' => $this->menu($route)];
            }

            [$url, $xpath] = $this->masterButton($verb, $route, $masters[$module][2] ?? 'openModal');

            return ['button' => [function () use ($url, $model) {
                $model::factory()->create(); // cần ít nhất một dòng để có nút sửa/xóa

                return $url();
            }, $xpath]];
        }

        $employees = fn () => route('master.employee.index');

        return match ($permission) {
            // Nút chỉ có ở dòng nhân viên chưa có tài khoản.
            'account.create' => ['button' => [function () use ($employees) {
                Employee::factory()->create();

                return $employees();
            }, '//button[@title="Thêm tài khoản"]']],
            'account.edit' => ['button' => [$employees, '//button[@title="Chỉnh sửa tài khoản"]']],
            'permission.manage' => ['menu' => $this->menu('permissions.defaults')],
            'activity_log.view' => ['menu' => $this->menu('activity-log.index')],
            'dashboard.view' => ['menu' => $this->menu('dashboard')],
            'stock_request.view' => ['menu' => $this->menu('stock-requests.index')],
            'receipt.view', 'issue.view' => ['menu' => $this->menu('stock-movements.index')],
            'stocktake.view' => ['menu' => $this->menu('stocktakes.index')],
            'inventory.view' => ['menu' => $this->menu('inventory.index')],
            'ledger.view' => ['menu' => $this->menu('inventory.ledger')],
            'report.view' => [
                'menu' => $this->menu('reports.index'),
                'menu-below-min' => $this->menu('reports.alerts.below_min'),
                'menu-slow-moving' => $this->menu('reports.alerts.slow_moving'),
                'menu-near-expiry' => $this->menu('reports.alerts.near_expiry'),
            ],
            'report.export' => $this->reportExportControls(),
            'ledger.export' => ['button' => [
                fn () => route('inventory.ledger'),
                '//a[starts-with(@href, "' . route('inventory.ledger.export') . '")]',
            ]],
            'inventory.relocate' => ['button' => [function () {
                $this->fixture();

                return route('inventory.index');
            }, '//button[contains(@onclick, "openEditLocationModal(")]']],
            default => match ($module) {
                'stock_request' => $this->requestControls($verb),
                'receipt' => $this->movementControls($verb, 'receipts', StockReceipt::class, 'receipt_date', 'stock-in-requests', 'stock_in_request_id'),
                'issue' => $this->movementControls($verb, 'issues', StockIssue::class, 'issue_date', 'stock-out-requests', 'stock_out_request_id'),
                'stocktake' => $this->stocktakeControls($verb),
                'adjustment' => $this->adjustmentControls($verb),
            },
        };
    }

    private function reportExportControls(): array
    {
        $controls = [];

        foreach ([
            'reports.index' => ['reports.export', 'reports.pdf'],
            'reports.alerts.below_min' => ['reports.alerts.below_min.export'],
            'reports.alerts.slow_moving' => ['reports.alerts.slow_moving.export'],
            'reports.alerts.near_expiry' => ['reports.alerts.near_expiry.export'],
        ] as $page => $exports) {
            foreach ($exports as $export) {
                $controls[$export] = [
                    fn () => route($page),
                    '//a[@href="' . route($export) . '" or starts-with(@href, "' . route($export) . '?")]',
                ];
            }
        }

        return $controls;
    }

    private function request_(string $route, string $model): object
    {
        $note = $this->next();
        $this->post(route("{$route}.store"), [
            'warehouse_id' => Warehouse::factory()->create()->id, 'note' => $note,
            'details' => [['product_name' => 'Ốc', 'quantity' => 2, 'actual_qty' => 0, 'received_date' => now()->toDateString()]],
        ])->assertSessionHasNoErrors();

        return $model::where('note', $note)->firstOrFail();
    }

    private function requestControls(string $verb): array
    {
        $controls = [];

        foreach (['in' => StockInRequest::class, 'out' => StockOutRequest::class] as $dir => $model) {
            $route = "stock-{$dir}-requests";
            $show = fn () => route("{$route}.show", $this->request_($route, $model));

            $controls[$dir] = match ($verb) {
                'create' => [fn () => route('stock-requests.index'), self::link(route("{$route}.create"))],
                'edit' => [$show, '//a[contains(@href, "/' . $route . '/") and contains(@href, "/edit")]'],
                'complete' => [$show, self::modalTrigger('confirmModal')],
                'cancel' => [$show, self::modalTrigger('cancelModal')],
            };
        }

        return $controls;
    }

    private function movementControls(string $verb, string $route, string $model, string $dateField, string $requestRoute, string $requestKey): array
    {
        $show = function () use ($route, $model, $dateField) {
            $note = $this->next();
            $this->post(route("{$route}.store"), $this->documentData($this->fixture(), $dateField, $note))->assertSessionHasNoErrors();

            return route("{$route}.show", $model::where('note', $note)->firstOrFail());
        };

        return match ($verb) {
            'create' => [
                'list' => [fn () => route('stock-movements.index'), self::link(route("{$route}.create"))],
                'from-request' => [function () use ($requestRoute) {
                    $class = $requestRoute === 'stock-in-requests' ? StockInRequest::class : StockOutRequest::class;
                    $request = $this->request_($requestRoute, $class);
                    $this->post(route("{$requestRoute}.complete", $request))->assertSessionMissing('error');

                    return route("{$requestRoute}.show", $request);
                }, '//a[starts-with(@href, "' . route("{$route}.create") . '?' . $requestKey . '=")]'],
            ],
            'edit' => ['button' => [$show, '//a[contains(@href, "/' . $route . '/") and contains(@href, "/edit")]']],
            'approve', 'complete' => ['button' => [$show, self::modalTrigger('confirmModal')]],
            'cancel' => ['button' => [$show, self::modalTrigger('cancelModal')]],
        };
    }

    private function stocktakeControls(string $verb): array
    {
        $draft = fn () => route('stocktakes.show', $this->draftCheck($this->fixture()));
        $started = fn () => route('stocktakes.show', $this->startedCheck($this->fixture()));

        return match ($verb) {
            'create' => ['button' => [fn () => route('stocktakes.index'), self::link(route('stocktakes.create'))]],
            'edit' => ['button' => [$draft, '//a[contains(@href, "/stocktakes/") and contains(@href, "/edit")]']],
            'cancel' => ['button' => [$draft, self::modalTrigger('cancelModal')]],
            'manage' => [
                'start' => [$draft, self::modalTrigger('startModal')],
                'complete' => [$started, '//form[contains(@action, "/complete")]//button'],
                'save-details' => [$started, '//form[@id="detailsForm"]//button[@type="submit"] | //button[@type="submit" and @form="detailsForm"]'],
                'assign' => [$draft, '//form[contains(@action, "/assign-counter")]'],
            ],
            'export' => ['button' => [$started, '//a[contains(@href, "/export-discrepancy")]']],
        };
    }

    private function adjustmentControls(string $verb): array
    {
        $completed = fn () => $this->completedCheck($this->fixture());
        $draft = function () use ($completed) {
            $check = $completed();
            $note = $this->next();
            $this->post(route('stocktakes.adjustment.store', $check), [
                'adjustment_date' => now()->toDateString(), 'note' => $note,
                'detail_ids' => [$check->details()->first()->id],
            ])->assertSessionHasNoErrors();

            return [$check, StockAdjustment::where('note', $note)->firstOrFail()];
        };
        $show = fn () => route('stocktakes.adjustment.show', $draft());

        return match ($verb) {
            'view' => ['link' => [function () use ($draft) {
                [$check] = $draft();

                return route('stocktakes.show', $check);
            }, '//a[contains(@href, "/adjustment/")]']],
            'create' => ['button' => [
                fn () => route('stocktakes.show', $completed()),
                '//a[contains(@href, "/adjustment/create")]',
            ]],
            'edit' => ['button' => [$show, '//a[contains(@href, "/adjustment/") and contains(@href, "/edit")]']],
            'complete' => ['button' => [$show, '//form[contains(@action, "/complete")]//button']],
            'cancel' => ['button' => [$show, self::modalTrigger('cancelModal')]],
        };
    }

    // ── Dữ liệu ────────────────────────────────────────────────────────────

    private function fixture(): array
    {
        $warehouse = Warehouse::factory()->create();
        $from = Location::factory()->create(['warehouse_id' => $warehouse->id]);
        $to = Location::factory()->create(['warehouse_id' => $warehouse->id]);
        $product = Product::factory()->create();
        $lot = Lot::create(['product_id' => $product->id, 'lot_code' => $this->next(), 'lot_number' => 1]);
        $stock = Stock::create([
            'warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'lot_id' => $lot->id,
            'current_location_id' => $from->id, 'quantity' => 10, 'reserved_qty' => 0,
        ]);

        return compact('warehouse', 'from', 'to', 'product', 'lot', 'stock');
    }

    private function documentData(array $f, string $dateField, string $note): array
    {
        return [
            'warehouse_id' => $f['warehouse']->id, 'code' => '', 'note' => $note, $dateField => now()->toDateString(),
            'lines' => [[
                'product_id' => $f['product']->id, 'uom_id' => $f['product']->uom_id,
                'expected_qty' => 2, 'actual_qty' => 0, 'location_id' => $f['from']->id,
                'receiver_id' => Employee::factory()->create()->id, 'lot_number' => '1',
            ]],
        ];
    }

    /** Tạo phiếu Nháp qua route thật, bằng Admin (đang đăng nhập lúc arrange). */
    private function draft(string $route, string $model, string $dateField, array $f): object
    {
        $note = $this->next();
        $this->post(route("{$route}.store"), $this->documentData($f, $dateField, $note))->assertSessionHasNoErrors();

        return $model::where('note', $note)->firstOrFail();
    }

    private function draftCheck(array $f): InventoryCheck
    {
        return app(InventoryCheckService::class)->create([
            'warehouse_id' => $f['warehouse']->id,
            'check_scope' => InventoryCheckScope::EntireWarehouse->value,
            'check_type' => InventoryCheckType::Quantity->value,
            'check_date' => now()->toDateString(),
        ], []);
    }

    private function startedCheck(array $f): InventoryCheck
    {
        $check = $this->draftCheck($f);
        $kho = Department::firstWhere('name', 'Kho');
        $counter = Employee::factory()->create(['department_id' => $kho->id]);
        WarehouseEmployee::firstOrCreate(['warehouse_id' => $check->warehouse_id, 'employee_id' => $counter->id]);
        app(InventoryCheckService::class)->assignCounter($check, $check->details()->pluck('id')->all(), $counter->id);

        return app(InventoryCheckService::class)->start($check->fresh());
    }

    /** Kiểm kê đã đếm thiếu 2 so với tồn hệ thống. */
    private function countedCheck(array $f): InventoryCheck
    {
        $check = $this->startedCheck($f);
        app(InventoryCheckService::class)->updateDetails($check, [['id' => $check->details()->first()->id, 'actual_qty' => 8]]);

        return $check->fresh();
    }

    private function completedCheck(array $f): InventoryCheck
    {
        return app(InventoryCheckService::class)->complete($this->countedCheck($f));
    }
}
