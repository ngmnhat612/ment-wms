<?php

namespace Tests\Feature\Notification;

use App\Enums\ActiveStatus;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use App\Services\Permission\PermissionOverrideService;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Task 6.6: thông báo tồn kho, ca phủ định và mốc biên (REQ-NOTI, TC-NOTI).
 * Chỉ kiểm HTTP và kênh database (queue sync, broadcast null): không kiểm toast,
 * badge, Reverb hay queue worker.
 */
class StockNotificationNegativeTest extends TestCase
{
    use \Tests\Concerns\SeedsPermissionCatalog;
    use RefreshDatabase;

    private const MODELS = [
        'stock-in-requests'  => StockInRequest::class,
        'stock-out-requests' => StockOutRequest::class,
        'receipts'           => StockReceipt::class,
        'issues'             => StockIssue::class,
    ];

    /** prefix => [kind, nhãn] */
    private const KINDS = [
        'stock-in-requests'  => ['stock_in_request', 'Yêu cầu Nhập'],
        'stock-out-requests' => ['stock_out_request', 'Yêu cầu Xuất'],
        'receipts'           => ['receipt', 'Phiếu nhập'],
        'issues'             => ['issue', 'Phiếu xuất'],
    ];

    private Account $manager;   // A: Quản lý Kho
    private Account $staff;     // B: Nhân viên Kho, được cấp riêng quyền yêu cầu
    private Warehouse $warehouse;
    private Location $location;
    private Product $product;
    private Employee $receiver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        $this->manager = $this->memberOf('Kho', 'Quản lý');
        $this->staff = $this->memberOf('Kho');
        (new PermissionCatalogSeeder())->run();
        app(PermissionOverrideService::class)->apply($this->admin(), $this->staff, array_fill_keys([
            'stock_request.create', 'stock_request.edit', 'stock_request.cancel',
            'stock_request.complete', 'stock_request.delete',
        ], 'allow'), 'Task 6.6');

        $this->warehouse = Warehouse::factory()->create();
        $this->location  = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->product   = Product::factory()->create();
        $this->receiver  = Employee::factory()->create();

        $lot = Lot::create(['product_id' => $this->product->id, 'lot_code' => 'L1', 'lot_number' => 1]);
        Stock::create([
            'warehouse_id' => $this->warehouse->id, 'product_id' => $this->product->id, 'lot_id' => $lot->id,
            'current_location_id' => $this->location->id, 'quantity' => 100, 'reserved_qty' => 0,
        ]);
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function admin(): Account
    {
        $admin = Account::factory()->create();
        $admin->assignRole('Admin');

        return $admin;
    }

    private function payload(string $prefix, float $qty = 5): array
    {
        $line = [
            'product_id' => $this->product->id, 'uom_id' => $this->product->uom_id,
            'expected_qty' => $qty, 'actual_qty' => $qty,
            'location_id' => $this->location->id, 'receiver_id' => $this->receiver->id, 'lot_number' => '',
        ];
        $detail = ['product_code' => 'VT01', 'product_name' => 'Vật tư 1', 'quantity' => $qty];
        $head = ['warehouse_id' => $this->warehouse->id, 'note' => 'Ghi chú'];

        return $head + match ($prefix) {
            'stock-in-requests'  => ['details' => [$detail + ['received_date' => '2026-12-18']]],
            'stock-out-requests' => ['details' => [$detail + ['issue_date' => '2026-12-18', 'actual_qty' => 0]]],
            'receipts'           => ['receipt_date' => now()->toDateString(), 'code' => '', 'lines' => [$line]],
            'issues'             => ['issue_date' => now()->toDateString(), 'code' => '', 'lines' => [['actual_qty' => 0, 'lot_number' => '1'] + $line]],
        };
    }

    private function create(string $prefix): object
    {
        $before = self::MODELS[$prefix]::query()->count();
        $this->post(route("$prefix.store"), $this->payload($prefix))
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame($before + 1, self::MODELS[$prefix]::query()->count());

        return self::MODELS[$prefix]::query()->latest('id')->firstOrFail();
    }

    private function perform(string $prefix, string $action, object $doc)
    {
        return match ($action) {
            'updated'   => $this->put(route("$prefix.update", $doc), $this->payload($prefix, 6)),
            'cancelled' => $this->post(route("$prefix.cancel", $doc)),
            'completed' => $this->post(route("$prefix." . ($prefix === 'receipts' ? 'approve' : 'complete'), $doc)),
            'deleted'   => $this->delete(route("$prefix.destroy", $doc)),
        };
    }

    private function succeed(string $prefix, string $action, object $doc): void
    {
        $this->perform($prefix, $action, $doc)
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('error');
    }

    /** Toàn bộ dữ liệu các bảng kho/chứng từ, để khẳng định thao tác bị chặn không ghi gì. */
    private function stockData(): array
    {
        $tables = collect(Schema::getTables())->pluck('name')
            ->filter(fn (string $t) => str_contains($t, 'stock'))->sort()->values();
        $this->assertNotEmpty($tables);

        return $tables->mapWithKeys(fn (string $t) => [
            $t => DB::table($t)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
        ])->all();
    }

    private function unreadOf(Account $account): int
    {
        return $this->actingAs($account)->getJson(route('notifications.index'))->assertOk()->json('unread');
    }

    private function seedNotifications(Account $account, int $count): array
    {
        $ids = [];
        for ($i = 1; $i <= $count; $i++) {
            $n = $account->notifications()->create([
                'id' => (string) Str::uuid(), 'type' => 'test',
                'data' => ['message' => "Số $i", 'url' => null],
            ]);
            $n->forceFill(['created_at' => now()->subMinutes($count - $i + 1)])->save();
            $ids[] = $n->id;
        }

        return $ids;
    }

    // ── TC-NOTI-003..019, 024, 025: Nhân viên Kho thao tác ───────────────

    public static function staffActions(): array
    {
        $actions = [
            'created' => ['tạo', 3], 'updated' => ['sửa', 7], 'cancelled' => ['hủy', 11],
            'completed' => ['hoàn thành', 15], 'deleted' => ['xóa', 17],
        ];
        $cases = [];

        foreach ($actions as $action => [$verb, $first]) {
            $prefixes = array_keys(self::KINDS);
            if (in_array($action, ['completed', 'deleted'], true)) {
                $prefixes = array_slice($prefixes, 0, 2);
            }
            foreach ($prefixes as $i => $prefix) {
                $cases[sprintf('TC-NOTI-%03d %s %s', $first + $i, $prefix, $action)] = [$prefix, $action, $verb];
            }
        }

        return $cases;
    }

    #[DataProvider('staffActions')]
    public function test_staff_action_notifies_only_warehouse_manager_once(string $prefix, string $action, string $verb): void
    {
        $admin = $this->admin();
        $electric = $this->memberOf('Điện', 'Quản lý');
        $colleague = $this->memberOf('Kho');   // Nhân viên Kho khác, không được nhận
        $this->actingAs($this->staff);
        $doc = $action === 'created' ? null : $this->create($prefix);

        $unread = $this->unreadOf($this->manager);
        $known = DatabaseNotification::pluck('id')->all();

        $this->actingAs($this->staff);
        $doc ? $this->succeed($prefix, $action, $doc) : $doc = $this->create($prefix);

        $new = DatabaseNotification::whereNotIn('id', $known)->get();
        $this->assertCount(1, $new);
        $this->assertTrue($new[0]->notifiable->is($this->manager));
        $this->assertNull($new[0]->read_at);

        [$kind, $label] = self::KINDS[$prefix];
        $this->assertEquals([
            'kind' => $kind, 'action' => $action, 'document_id' => $doc->id, 'code' => $doc->code,
            'actor_id' => $this->staff->id, 'actor_name' => $this->staff->display_name,
            'message' => "{$this->staff->display_name} đã {$verb} {$label} {$doc->code}",
            'url' => $action === 'deleted' ? null : "/{$prefix}/{$doc->id}",
        ], $new[0]->data);
        $this->assertNotEmpty($doc->code);
        $this->assertSame($unread + 1, $this->unreadOf($this->manager));

        foreach ([$this->staff, $colleague, $admin, $electric] as $account) {
            $this->assertSame(0, $account->notifications()->count());
        }
    }

    // ── TC-NOTI-020..023, 026: không phát sinh ──────────────────────────

    public static function prefixes(): array
    {
        return array_combine(array_keys(self::MODELS), array_map(fn ($p) => [$p], array_keys(self::MODELS)));
    }

    #[DataProvider('prefixes')]
    public function test_tc_noti_020_manager_is_not_notified_of_own_document(string $prefix): void
    {
        $second = $this->memberOf('Kho', 'Quản lý');
        $this->actingAs($this->manager);

        $this->create($prefix);

        $this->assertSame(0, $this->manager->notifications()->count());
        $this->assertSame(1, $second->notifications()->count());
    }

    public static function approvals(): array
    {
        return ['TC-NOTI-021 receipts' => ['receipts'], 'TC-NOTI-022 issues' => ['issues']];
    }

    #[DataProvider('approvals')]
    public function test_manager_approval_adds_no_notification(string $prefix): void
    {
        $second = $this->memberOf('Kho', 'Quản lý');
        $this->actingAs($this->staff);
        $doc = $this->create($prefix);
        $ids = DatabaseNotification::orderBy('id')->pluck('id')->all();
        $this->assertCount(2, $ids);

        $this->actingAs($this->manager);
        $this->succeed($prefix, 'completed', $doc);

        $this->assertSame('completed', strtolower($doc->fresh()->status->name));
        $this->assertSame($ids, DatabaseNotification::orderBy('id')->pluck('id')->all());
        $this->assertSame(1, $second->notifications()->count());
    }

    public function test_tc_noti_023_issue_over_stock_is_rejected_and_silent(): void
    {
        $this->actingAs($this->staff);
        $before = $this->stockData();

        $response = $this->post(route('issues.store'), $this->payload('issues', 1000));

        $response->assertRedirect();
        $errors = session('errors')?->all() ?? [];
        $this->assertStringContainsString('không đủ để giữ chỗ', implode(' ', [...$errors, (string) session('error')]));
        $this->assertSame($before, $this->stockData());
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_tc_noti_026_unlocking_sends_no_backlog(): void
    {
        $locked = $this->memberOf('Kho', 'Quản lý');
        $locked->update(['status' => ActiveStatus::Inactive]);
        $this->actingAs($this->staff);
        $this->create('receipts');
        $this->assertSame(0, $locked->notifications()->count());

        $locked->update(['status' => ActiveStatus::Active]);
        $this->assertSame(0, $this->unreadOf($locked));

        $this->actingAs($this->staff);
        $doc = $this->create('receipts');

        $this->assertSame([$doc->id], $locked->notifications()->get()->pluck('data.document_id')->all());
    }

    // ── TC-NOTI-030: mốc biên của danh sách ─────────────────────────────

    public static function boundaries(): array
    {
        return ['0' => [0], '1' => [1], '9' => [9], '10' => [10], '11' => [11]];
    }

    #[DataProvider('boundaries')]
    public function test_tc_noti_030_list_returns_at_most_ten_latest(int $count): void
    {
        $ids = $this->seedNotifications($this->manager, $count);

        $response = $this->actingAs($this->manager)->getJson(route('notifications.index'))->assertOk();

        $response->assertJsonPath('unread', $count);
        $this->assertSame(
            array_slice(array_reverse($ids), 0, 10),
            array_column($response->json('items'), 'id'),
        );
    }

    // ── TC-NOTI-037: đăng xuất, đăng nhập lại ───────────────────────────

    public function test_tc_noti_037_notifications_survive_logout_and_login(): void
    {
        [$old, $new] = $this->seedNotifications($this->manager, 2);
        $this->actingAs($this->manager)->postJson(route('notifications.read', $old))->assertOk();

        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
        $this->post(route('login'), ['username' => $this->manager->username, 'password' => 'password'])
            ->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->manager);

        $response = $this->getJson(route('notifications.index'))->assertOk()->assertJsonPath('unread', 1);
        $this->assertSame([$new, $old], array_column($response->json('items'), 'id'));
        $this->assertSame([false, true], array_column($response->json('items'), 'read'));
    }

    // ── TC-NOTI-044: dữ liệu không hợp lệ ───────────────────────────────

    #[DataProvider('prefixes')]
    public function test_tc_noti_044_invalid_create_is_silent(string $prefix): void
    {
        $this->actingAs($this->staff);
        $before = $this->stockData();
        $payload = $this->payload($prefix);
        unset($payload['warehouse_id']);

        $this->post(route("$prefix.store"), $payload)->assertSessionHasErrors('warehouse_id');

        $this->assertSame($before, $this->stockData());
        $this->assertDatabaseCount('notifications', 0);
    }

    #[DataProvider('prefixes')]
    public function test_tc_noti_044_invalid_update_is_silent(string $prefix): void
    {
        $this->actingAs($this->staff);
        $doc = $this->create($prefix);
        $before = $this->stockData();
        $payload = $this->payload($prefix, 6);
        unset($payload['warehouse_id']);

        $this->put(route("$prefix.update", $doc), $payload)->assertSessionHasErrors('warehouse_id');

        $this->assertSame($before, $this->stockData());
        $this->assertDatabaseCount('notifications', 1);
    }

    // ── TC-NOTI-045: bị từ chối quyền ───────────────────────────────────

    public static function forbidden(): array
    {
        return [
            'tạo Yêu cầu Nhập không có quyền' => ['stock-in-requests', 'created'],
            'tạo Yêu cầu Xuất không có quyền' => ['stock-out-requests', 'created'],
            'Nhân viên Kho duyệt phiếu nhập'  => ['receipts', 'completed'],
            'Nhân viên Kho hoàn thành xuất'   => ['issues', 'completed'],
        ];
    }

    #[DataProvider('forbidden')]
    public function test_tc_noti_045_forbidden_action_is_silent(string $prefix, string $action): void
    {
        $plain = $this->memberOf('Kho');   // Nhân viên Kho chỉ có quyền mặc định
        $this->actingAs($plain);
        $doc = $action === 'created' ? null : $this->create($prefix);
        $before = $this->stockData();
        $count = DatabaseNotification::count();

        ($doc ? $this->perform($prefix, $action, $doc) : $this->post(route("$prefix.store"), $this->payload($prefix)))
            ->assertForbidden();

        $this->assertSame($before, $this->stockData());
        $this->assertSame($count, DatabaseNotification::count());
    }

    public function test_tc_noti_045_account_without_department_cannot_create_and_is_silent(): void
    {
        $account = Account::factory()->create([
            'employee_id' => Employee::factory()->create(['department_id' => null])->id,
        ]);
        $account->assignRole('Nhân viên');
        $this->actingAs($account);
        $before = $this->stockData();

        $this->post(route('receipts.store'), $this->payload('receipts'))->assertForbidden();

        $this->assertSame($before, $this->stockData());
        $this->assertDatabaseCount('notifications', 0);
    }

    // ── TC-NOTI-047: request lặp ────────────────────────────────────────

    public static function repeats(): array
    {
        $cases = [];
        foreach (array_keys(self::MODELS) as $prefix) {
            $cases["$prefix cancelled"] = [$prefix, 'cancelled'];
        }
        foreach (['stock-in-requests', 'stock-out-requests'] as $prefix) {
            $cases["$prefix completed"] = [$prefix, 'completed'];
            $cases["$prefix deleted"] = [$prefix, 'deleted'];
        }

        return $cases;
    }

    #[DataProvider('repeats')]
    public function test_tc_noti_047_repeated_request_adds_nothing(string $prefix, string $action): void
    {
        $this->actingAs($this->staff);
        $doc = $this->create($prefix);
        $this->succeed($prefix, $action, $doc);
        $this->assertDatabaseCount('notifications', 2); // tạo + thao tác
        $before = $this->stockData();

        $response = $this->perform($prefix, $action, $doc);

        // Đã xóa: không còn tìm thấy. Phiếu không còn Nháp cần thêm quyền duyệt (PQ chú thích 1):
        // Nhân viên Kho bị 403. Yêu cầu: chặn theo trạng thái.
        match (true) {
            $action === 'deleted'                   => $response->assertNotFound(),
            str_ends_with($prefix, 'requests')      => $response->assertSessionHas('error'),
            default                                 => $response->assertForbidden(),
        };
        $this->assertSame($before, $this->stockData());
        $this->assertDatabaseCount('notifications', 2);
    }

    /** Tài liệu không yêu cầu chống gửi trùng khi tạo: hai lần là hai chứng từ. */
    public function test_tc_noti_047_creating_twice_gives_one_notification_per_document(): void
    {
        $this->actingAs($this->staff);

        $first = $this->create('receipts');
        $second = $this->create('receipts');

        $this->assertNotSame($first->code, $second->code);
        $this->assertEqualsCanonicalizing(
            [$first->id, $second->id],
            $this->manager->notifications()->get()->pluck('data.document_id')->all(),
        );
        $this->assertDatabaseCount('notifications', 2);
    }
}
