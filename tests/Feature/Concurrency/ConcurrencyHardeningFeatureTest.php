<?php

namespace Tests\Feature\Concurrency;

use App\Enums\ActiveStatus;
use App\Enums\InventoryCheckScope;
use App\Enums\LotSerialStatus;
use App\Events\StockLocationUpdated;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\Stocktake\InventoryCheckDetail;
use App\Services\Master\AccountService;
use App\Services\Master\CategoryService;
use App\Services\Permission\PermissionResolver;
use App\Services\StockMovement\StockIssueService;
use App\Services\StockMovement\StockReceiptService;
use App\Services\StockRequest\StockInRequestService;
use App\Services\Stocktake\InventoryCheckService;
use App\Services\Stocktake\StockAdjustmentService;
use App\Support\SubmissionToken;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class ConcurrencyHardeningFeatureTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPermissionCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    public function test_rc08_cannot_deactivate_demote_or_delete_last_active_admin(): void
    {
        $admin = Account::factory()->create(['status' => ActiveStatus::Active, 'is_protected' => false]);
        $admin->assignRole('Admin');

        $accountService = app(AccountService::class);

        try {
            $accountService->update($admin, ['role' => 'Quản lý', 'account_status' => 1]);
            $this->fail('Phải chặn hạ quyền Admin hoạt động cuối cùng.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Admin hoạt động cuối cùng', $e->getMessage());
        }

        try {
            $accountService->update($admin, ['role' => 'Admin', 'account_status' => 0]);
            $this->fail('Phải chặn vô hiệu hóa Admin hoạt động cuối cùng.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Admin hoạt động cuối cùng', $e->getMessage());
        }

        try {
            $accountService->delete($admin);
            $this->fail('Phải chặn xóa Admin hoạt động cuối cùng.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Admin hoạt động cuối cùng', $e->getMessage());
        }

        $secondAdmin = Account::factory()->create(['status' => ActiveStatus::Active, 'is_protected' => false]);
        $secondAdmin->assignRole('Admin');

        $accountService->update($admin, ['role' => 'Quản lý', 'account_status' => 1]);
        $this->assertFalse($admin->fresh()->hasRole('Admin'));
    }

    public function test_rc10_submission_token_is_db_backed_and_single_use(): void
    {
        $account = Account::factory()->create();
        $this->actingAs($account);

        $token = SubmissionToken::issue();
        $this->assertDatabaseHas('submission_tokens', [
            'token' => $token,
            'account_id' => $account->id,
            'consumed_at' => null,
        ]);

        $this->assertTrue(SubmissionToken::consume($token));
        $this->assertFalse(SubmissionToken::consume($token));
    }

    public function test_rc18_master_employee_profile_and_password_optimistic_locking(): void
    {
        $admin = Account::factory()->create(['status' => ActiveStatus::Active]);
        $admin->assignRole('Admin');

        $dept = Department::factory()->create();
        $employee = Employee::factory()->create([
            'department_id' => $dept->id,
            'name' => 'Nhân viên gốc',
            'phone_number' => '0901000001',
        ]);
        $account = Account::factory()->create([
            'employee_id' => $employee->id,
            'password' => Hash::make('oldpassword123'),
        ]);
        $account->assignRole('Nhân viên');

        $v1 = (int) $employee->lock_version;

        // Profile update increments lock_version
        $this->actingAs($account)
            ->patch(route('profile.update'), [
                'name' => 'Nhân viên đã đổi',
                'phone_number' => '0909999999',
                'lock_version' => $v1,
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('success');

        $this->assertSame($v1 + 1, (int) $employee->fresh()->lock_version);

        // Stale admin update with v1 is rejected (no lost update!)
        $this->actingAs($admin)
            ->put(route('master.employee.update', $employee), [
                'name' => 'Quản lý ghi đè cũ',
                'phone_number' => '0901000001',
                'department_id' => $dept->id,
                'status' => 1,
                'lock_version' => $v1,
            ])
            ->assertRedirect(route('master.employee.index'))
            ->assertSessionHas('error');

        $this->assertSame('0909999999', $employee->fresh()->phone_number);

        // Password change bumps Account lock_version atomically
        $accV1 = (int) $account->lock_version;
        $this->actingAs($account)
            ->put(route('password.update'), [
                'current_password' => 'oldpassword123',
                'password' => 'newpassword123',
                'password_confirmation' => 'newpassword123',
            ])
            ->assertSessionHas('status', 'password-updated');

        $this->assertSame($accV1 + 1, (int) $account->fresh()->lock_version);
    }

    public function test_rc20_stale_edit_redirects_instead_of_403_and_reassigned_counter_gets_409(): void
    {
        $manager = $this->memberOf('Kho', 'Quản lý');
        $staff = $this->memberOf('Kho', 'Nhân viên');
        $otherCounter = $this->memberOf('Kho', 'Nhân viên');

        $warehouse = Warehouse::factory()->create();
        $location = Location::factory()->create(['warehouse_id' => $warehouse->id]);
        $product = Product::factory()->create();

        // 1. Receipt completed by manager -> direct edit keeps 403 (TC-PERM-018),
        //    while following a conflict redirect lands cleanly on show (RC-20)
        $this->actingAs($staff);
        $receipt = app(StockReceiptService::class)->create([
            'warehouse_id' => $warehouse->id,
            'receipt_date' => now()->toDateString(),
        ], [[
            'product_id' => $product->id,
            'uom_id' => $product->uom_id,
            'expected_qty' => 10,
            'actual_qty' => 10,
            'location_id' => $location->id,
        ]]);

        $this->actingAs($manager);
        app(StockReceiptService::class)->approve($receipt);

        $this->actingAs($staff)
            ->get(route('receipts.edit', $receipt))
            ->assertForbidden();

        $this->actingAs($staff)
            ->withSession([
                'conflict_reload_url' => route('receipts.show', $receipt),
                'error' => 'Phiếu đã được người khác thay đổi.',
            ])
            ->get(route('receipts.edit', $receipt))
            ->assertRedirect(route('receipts.show', $receipt))
            ->assertSessionHas('error');

        // 2. Issue completed by manager -> direct edit keeps 403 (TC-PERM-020),
        //    while following a conflict redirect lands cleanly on show (RC-20)
        $lot = Lot::where('product_id', $product->id)->firstOrFail();
        $this->actingAs($staff);
        $issue = app(StockIssueService::class)->create([
            'warehouse_id' => $warehouse->id,
            'issue_date' => now()->toDateString(),
        ], [[
            'product_id' => $product->id,
            'uom_id' => $product->uom_id,
            'expected_qty' => 2,
            'actual_qty' => 2,
            'location_id' => $location->id,
            'lot_number' => (string) $lot->lot_number,
        ]]);

        $this->actingAs($manager);
        app(StockIssueService::class)->complete($issue);

        $this->actingAs($staff)
            ->get(route('issues.edit', $issue))
            ->assertForbidden();

        $this->actingAs($staff)
            ->withSession([
                'conflict_reload_url' => route('issues.show', $issue),
                'error' => 'Phiếu đã được người khác thay đổi.',
            ])
            ->get(route('issues.edit', $issue))
            ->assertRedirect(route('issues.show', $issue))
            ->assertSessionHas('error');

        // 3. Stocktake counter reassigned after loading stale detail lock_version -> gets 409 (NOT 403)
        $this->actingAs($manager);
        $check = app(InventoryCheckService::class)->create([
            'warehouse_id' => $warehouse->id,
            'check_scope' => InventoryCheckScope::EntireWarehouse->value,
            'check_type' => 1,
            'check_date' => now()->toDateString(),
        ]);
        $detail = $check->details()->firstOrFail();
        $detail->update(['assignment_id' => $staff->employee_id]);
        $check = app(InventoryCheckService::class)->start($check);
        $staleDetailVersion = (int) $detail->fresh()->lock_version;

        // Simulate reassignment + version bump before staff submits stale count
        InventoryCheckDetail::where('id', $detail->id)->update([
            'assignment_id' => $otherCounter->employee_id,
            'lock_version' => $staleDetailVersion + 1,
        ]);

        $this->actingAs($staff)
            ->putJson(route('stocktakes.details.update', $check), [
                'details' => [[
                    'id' => $detail->id,
                    'actual_qty' => 5,
                    'lock_version' => $staleDetailVersion,
                ]],
            ])
            ->assertStatus(409);

        // 4. Completed adjustment edit redirects instead of 403 for user with adjustment.edit
        $this->actingAs($manager);
        app(InventoryCheckService::class)->updateDetails($check->fresh(), [[
            'id' => $detail->id,
            'actual_qty' => 6,
        ]]);
        $check = app(InventoryCheckService::class)->complete($check->fresh());
        $adjustment = app(StockAdjustmentService::class)->create(
            $check,
            ['adjustment_date' => now()->toDateString()],
            [$detail->id]
        );
        app(StockAdjustmentService::class)->complete($adjustment);

        $this->actingAs($staff)
            ->get(route('stocktakes.adjustment.edit', [$check, $adjustment]))
            ->assertRedirect(route('stocktakes.adjustment.show', [$check, $adjustment]))
            ->assertSessionHas('error');
    }

    public function test_rc21_stock_in_request_service_rejects_duplicate_lot_inside_transaction(): void
    {
        $warehouse = Warehouse::factory()->create();
        $product = Product::factory()->create(['code' => 'VT-DUP-LOT']);
        Lot::create(['product_id' => $product->id, 'lot_code' => 'LO5', 'lot_number' => 5]);

        $admin = Account::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('đã tồn tại trong kho');

        app(StockInRequestService::class)->create([
            'warehouse_id' => $warehouse->id,
            'request_date' => now()->toDateString(),
        ], [[
            'received_date' => now()->toDateString(),
            'product_code' => 'VT-DUP-LOT',
            'product_name' => $product->name,
            'quantity' => 5,
            'lot_number' => 5,
        ]]);
    }

    public function test_rc22_queue_after_commit_event_interface_and_chunked_notification_prune(): void
    {
        $this->assertTrue(config('queue.connections.database.after_commit'));
        $this->assertTrue(is_subclass_of(StockLocationUpdated::class, ShouldDispatchAfterCommit::class));

        $account = Account::factory()->create();
        $rows = [];
        $oldDate = now()->subDays(100);
        for ($i = 0; $i < 1050; $i++) {
            $rows[] = [
                'id' => (string) Str::uuid(),
                'type' => 'test',
                'notifiable_type' => Account::class,
                'notifiable_id' => $account->id,
                'data' => json_encode(['message' => 'old']),
                'read_at' => $oldDate,
                'created_at' => $oldDate,
                'updated_at' => $oldDate,
            ];
        }
        // Keep 1 recent read notification and 1 unread old notification
        $rows[] = [
            'id' => (string) Str::uuid(),
            'type' => 'test',
            'notifiable_type' => Account::class,
            'notifiable_id' => $account->id,
            'data' => json_encode(['message' => 'recent']),
            'read_at' => now()->subDays(10),
            'created_at' => now()->subDays(10),
            'updated_at' => now()->subDays(10),
        ];
        $rows[] = [
            'id' => (string) Str::uuid(),
            'type' => 'test',
            'notifiable_type' => Account::class,
            'notifiable_id' => $account->id,
            'data' => json_encode(['message' => 'unread']),
            'read_at' => null,
            'created_at' => $oldDate,
            'updated_at' => $oldDate,
        ];

        foreach (array_chunk($rows, 250) as $chunk) {
            DB::table('notifications')->insert($chunk);
        }

        Artisan::call('notifications:prune');

        $this->assertSame(2, DatabaseNotification::count());
    }

    public function test_rc23_login_rate_limiter_hits_before_auth_and_clears_on_success(): void
    {
        $account = Account::factory()->create([
            'username' => 'ratelimit_user',
            'password' => Hash::make('correct-pass'),
            'status' => ActiveStatus::Active,
        ]);

        $makeRequest = function (string $password): LoginRequest {
            $req = LoginRequest::create('/login', 'POST', [
                'username' => 'ratelimit_user',
                'password' => $password,
            ]);
            $req->setContainer(app());

            return $req;
        };

        $key = $makeRequest('wrong')->throttleKey();
        RateLimiter::clear($key);

        for ($i = 1; $i <= 5; $i++) {
            try {
                $makeRequest('wrong')->authenticate();
                $this->fail('Should reject wrong password');
            } catch (ValidationException) {
            }
            $this->assertSame($i, RateLimiter::attempts($key));
        }

        // 6th attempt must be rate-limited even with correct password
        try {
            $makeRequest('correct-pass')->authenticate();
            $this->fail('6th attempt must be locked out');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('username', $e->errors());
        }

        // Clear and verify valid login clears the pre-hit counter back to 0
        RateLimiter::clear($key);
        $makeRequest('correct-pass')->authenticate();
        $this->assertSame(0, RateLimiter::attempts($key));
    }

    public function test_rc24_stock_available_qty_reflects_in_memory_changes_without_refresh(): void
    {
        $warehouse = Warehouse::factory()->create();
        $location = Location::factory()->create(['warehouse_id' => $warehouse->id]);
        $product = Product::factory()->create();
        $lot = Lot::create(['product_id' => $product->id, 'lot_code' => 'L1', 'lot_number' => 1]);

        $stock = Stock::create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'lot_id' => $lot->id,
            'current_location_id' => $location->id,
            'quantity' => 20,
            'reserved_qty' => 5,
            'status' => LotSerialStatus::InStock,
        ]);

        // Simulate DB-hydrated computed column attribute (like SQL Server)
        $stock->setRawAttributes(array_merge($stock->getAttributes(), ['available_qty' => 15.0]), true);
        $this->assertEqualsWithDelta(15.0, $stock->available_qty, 0.0001);

        $stock->reserved_qty = 12;
        $this->assertEqualsWithDelta(8.0, $stock->available_qty, 0.0001);

        $stock->quantity = 30;
        $this->assertEqualsWithDelta(18.0, $stock->available_qty, 0.0001);
    }

    public function test_rc25_permission_resolver_flushes_on_role_change_and_category_service_has_no_static_warehouse_cache(): void
    {
        $resolver = app(PermissionResolver::class);
        $account = $this->memberOf('Kho', 'Nhân viên');
        $this->assertFalse($resolver->allows($account, 'receipt.approve'));

        $admin = Account::factory()->create(['status' => ActiveStatus::Active]);
        $admin->assignRole('Admin');
        $this->actingAs($admin);

        app(AccountService::class)->update($account, [
            'role' => 'Quản lý',
            'account_status' => 1,
        ]);

        $fresh = $account->fresh()->load('roles', 'employee.department');
        $this->assertTrue($resolver->allows($fresh, 'receipt.approve'));

        // CategoryService::defaultWarehouseId() does not cache deleted warehouse IDs statically
        $w1 = Warehouse::factory()->create();
        $categoryService = app(CategoryService::class);
        $ref = new \ReflectionMethod($categoryService, 'defaultWarehouseId');
        $this->assertSame($w1->id, $ref->invoke($categoryService));

        $w2 = Warehouse::factory()->create();
        $w1->delete();
        $this->assertSame($w2->id, $ref->invoke($categoryService));
    }

    public function test_rc26_read_all_returns_live_unread_count_and_update_location_requires_integer_lot_id(): void
    {
        $admin = Account::factory()->create(['status' => ActiveStatus::Active]);
        $admin->assignRole('Admin');

        $this->actingAs($admin)
            ->postJson(route('notifications.read-all'))
            ->assertOk()
            ->assertJson(['unread' => 0]);

        $warehouse = Warehouse::factory()->create();
        $locA = Location::factory()->create(['warehouse_id' => $warehouse->id]);
        $locB = Location::factory()->create(['warehouse_id' => $warehouse->id]);
        $product = Product::factory()->create();

        $this->actingAs($admin)
            ->post(route('inventory.updateLocation'), [
                'product_id' => $product->id,
                'lot_id' => null,
                'from_location_id' => $locA->id,
                'to_location_id' => $locB->id,
            ])
            ->assertSessionHasErrors('lot_id');
    }

    public function test_rc27_permission_cache_config_avoids_database_store_when_cache_store_is_database(): void
    {
        $configContent = file_get_contents(config_path('permission.php'));
        $this->assertStringContainsString("env('CACHE_STORE', 'database') === 'database' ? 'file' : 'default'", $configContent);
    }
}
