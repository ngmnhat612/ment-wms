<?php

namespace Tests\Feature\Notification;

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
use App\Services\StockMovement\StockIssueService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class StockNotificationFlowTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPermissionCatalog;

    private Account $manager;

    private Account $actor;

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
        $this->actor = Account::factory()->create();
        $this->actor->assignRole('Admin');
        $this->actingAs($this->actor);

        $this->warehouse = Warehouse::factory()->create();
        $this->location = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->product = Product::factory()->create();
        $this->receiver = Employee::factory()->create();

        $lot = Lot::create(['product_id' => $this->product->id, 'lot_code' => 'L1', 'lot_number' => 1]);
        Stock::create([
            'warehouse_id' => $this->warehouse->id, 'product_id' => $this->product->id, 'lot_id' => $lot->id,
            'current_location_id' => $this->location->id, 'quantity' => 100, 'reserved_qty' => 0,
        ]);
    }

    private const MODELS = [
        'stock-in-requests' => StockInRequest::class,
        'stock-out-requests' => StockOutRequest::class,
        'receipts' => StockReceipt::class,
        'issues' => StockIssue::class,
    ];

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
            'stock-in-requests' => ['details' => [$detail + ['received_date' => '2026-12-18']]],
            'stock-out-requests' => ['details' => [$detail + ['issue_date' => '2026-12-18', 'actual_qty' => 0, 'lot_number' => 1]]],
            'receipts' => ['receipt_date' => now()->toDateString(), 'code' => '', 'lines' => [$line]],
            'issues' => ['issue_date' => now()->toDateString(), 'code' => '', 'lines' => [['actual_qty' => 0, 'lot_number' => '1'] + $line]],
        };
    }

    private function create(string $prefix): object
    {
        $this->post(route("$prefix.store"), $this->payload($prefix))->assertSessionHasNoErrors();

        return self::MODELS[$prefix]::query()->latest('id')->firstOrFail();
    }

    private function perform(string $prefix, string $action, object $doc)
    {
        $ver = ['lock_version' => $doc->fresh()->lock_version];

        return match ($action) {
            'updated' => $this->put(route("$prefix.update", $doc), $this->payload($prefix, 6) + $ver),
            'cancelled' => $this->post(route("$prefix.cancel", $doc), $ver),
            'completed' => $this->post(route("$prefix.".($prefix === 'receipts' ? 'approve' : 'complete'), $doc), $ver),
            'deleted' => $this->delete(route("$prefix.destroy", $doc), $ver),
        };
    }

    private function messages(): array
    {
        return $this->manager->notifications()->get()->pluck('data.message')->all();
    }

    private function forgetNotifications(): void
    {
        $this->manager->notifications()->delete();
    }

    public static function a1(): array
    {
        $labels = [
            'stock-in-requests' => 'Yêu cầu Nhập', 'stock-out-requests' => 'Yêu cầu Xuất',
            'receipts' => 'Phiếu nhập', 'issues' => 'Phiếu xuất',
        ];
        $cases = [];

        foreach ($labels as $prefix => $label) {
            $actions = ['created' => 'tạo', 'updated' => 'sửa', 'cancelled' => 'hủy'];
            if (str_ends_with($prefix, 'requests')) {
                $actions += ['completed' => 'hoàn thành'];
            }
            foreach ($actions as $action => $verb) {
                $cases["$prefix $action"] = [$prefix, $action, $verb, $label];
            }
        }

        return $cases;
    }

    #[DataProvider('a1')]
    public function test_each_action_notifies_manager_exactly_once(string $prefix, string $action, string $verb, string $label): void
    {
        $doc = $this->create($prefix);

        if ($action !== 'created') {
            $this->forgetNotifications();
            $this->perform($prefix, $action, $doc)->assertSessionHasNoErrors()->assertSessionMissing('error');
        }

        $this->assertSame(["{$this->actor->display_name} đã {$verb} {$label} {$doc->code}"], $this->messages());
        $data = $this->manager->notifications()->first()->data;
        $this->assertSame($action === 'deleted' ? null : "/{$prefix}/{$doc->id}", $data['url']);
    }

    public static function documents(): array
    {
        return ['receipts' => ['receipts'], 'issues' => ['issues']];
    }

    #[DataProvider('documents')]
    public function test_approving_receipt_or_completing_issue_is_silent(string $prefix): void
    {
        $doc = $this->create($prefix);
        $this->forgetNotifications();

        $this->perform($prefix, 'completed', $doc)->assertSessionMissing('error');

        $this->assertSame([], $this->messages());
    }

    public static function allDocuments(): array
    {
        return array_combine(array_keys(self::MODELS), array_map(fn ($p) => [$p], array_keys(self::MODELS)));
    }

    #[DataProvider('allDocuments')]
    public function test_rejected_actions_are_silent(string $prefix): void
    {
        $doc = $this->create($prefix);
        $this->perform($prefix, 'cancelled', $doc);
        $this->forgetNotifications();

        foreach (['updated', 'cancelled'] as $action) {
            $this->perform($prefix, $action, $doc->fresh())->assertSessionHas('error');
        }

        $this->assertSame([], $this->messages());
    }

    public function test_failure_inside_transaction_is_silent(): void
    {

        try {
            app(StockIssueService::class)
                ->create($this->payload('issues', 1000), $this->payload('issues', 1000)['lines']);
            $this->fail('Phải báo không đủ tồn.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Không đủ tồn khả dụng', $e->getMessage());
        }

        $this->assertSame(0, StockIssue::count());
        $this->assertSame([], $this->messages());
    }

    public static function realActors(): array
    {
        return [
            'Nhân viên Kho tạo phiếu nhập' => ['Kho', 'Nhân viên', 'receipts'],
            'Quản lý Điện tạo yêu cầu nhập' => ['Điện', 'Quản lý', 'stock-in-requests'],
        ];
    }

    #[DataProvider('realActors')]
    public function test_only_warehouse_manager_is_notified(string $department, string $role, string $prefix): void
    {
        $others = [$this->memberOf('Điện', 'Quản lý'), $this->memberOf('Điện'), $this->actor];
        $actor = $this->memberOf($department, $role);
        $this->actingAs($actor);

        $this->create($prefix);

        $this->assertCount(1, $this->messages());
        foreach ([...$others, $actor] as $account) {
            $this->assertSame(0, $account->notifications()->count());
        }
    }

    public function test_manager_does_not_notify_himself(): void
    {
        $this->actingAs($this->manager);

        $this->create('stock-in-requests');

        $this->assertSame([], $this->messages());
    }

    public function test_ten_edits_give_ten_notifications(): void
    {
        $doc = $this->create('stock-in-requests');
        $this->forgetNotifications();

        for ($i = 0; $i < 10; $i++) {
            $this->perform('stock-in-requests', 'updated', $doc)->assertSessionHasNoErrors();
        }

        $this->assertCount(10, $this->messages());
    }

    public function test_reverb_down_does_not_break_the_action(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb' => [
                'driver' => 'reverb', 'key' => 'k', 'secret' => 's', 'app_id' => '1',
                'options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false],
            ],
        ]);

        $this->create('receipts');

        $this->assertCount(1, $this->messages());
    }

    public function test_demo_seeder_does_not_notify(): void
    {
        $this->seed();

        $this->assertDatabaseCount('notifications', 0);
        $this->assertGreaterThan(0, StockReceipt::count());
    }
}
