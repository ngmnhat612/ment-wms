<?php

namespace Tests\Feature\ActivityLog;

use App\Enums\ActiveStatus;
use App\Enums\DocumentStatus;
use App\Models\Master\Account;
use App\Models\Master\Category;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Services\Master\AccountService;
use App\Services\StockMovement\StockIssueService;
use App\Services\StockMovement\StockReceiptService;
use App\Models\Master\Warehouse;
use App\Models\StockRequest\StockInRequest;
use App\Services\StockRequest\StockInRequestService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ActivityLogAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    private function admin(): Account
    {
        $account = Account::factory()->create();
        $account->assignRole('Admin');
        $this->actingAs($account);

        return $account;
    }

    private function events(): array
    {
        return Activity::query()->orderBy('id')->pluck('event')->all();
    }

    private function request(Account $by): StockInRequest
    {
        $warehouse = Warehouse::factory()->create();

        return app(StockInRequestService::class)->create([
            'warehouse_id' => $warehouse->id, 'created_by' => $by->id,
            'code' => 'YCN-TEST', 'request_date' => '2026-12-21',
        ], [['product_code' => 'VT1', 'product_name' => 'Cáp', 'quantity' => 1]]);
    }

    public function test_locked_account_login_is_logged_as_failed_only(): void
    {
        $account = Account::factory()->create(['password' => 'password', 'status' => ActiveStatus::Inactive]);
        Activity::query()->delete();

        $this->post(route('login'), ['username' => $account->username, 'password' => 'password'])
            ->assertSessionHasErrors(['username' => 'Tài khoản của bạn đã bị vô hiệu hóa.']);

        $this->assertGuest();
        $this->assertSame(['login_failed'], $this->events());
    }

    public function test_line_change_makes_one_log_and_status_change_is_named(): void
    {
        $doc = $this->request($this->admin());
        $service = app(StockInRequestService::class);
        Activity::query()->delete();

        $service->update($doc, [], [['product_code' => 'VT1', 'product_name' => 'Cáp', 'quantity' => 5]]);
        $this->assertSame(['updated'], $this->events());
        $log = Activity::query()->firstOrFail();
        $this->assertEquals(5, $log->properties['attributes']['details'][0]['quantity']);
        $this->assertSame('YCN-TEST', $log->properties['subject_code']);

        $service->complete($doc->fresh());
        $this->assertSame(['updated', 'completed'], $this->events());

        $this->get(route('activity-log.show', $log->id))->assertOk()->assertSee('Số lượng: 5');
        $this->get(route('activity-log.index', ['subject_code' => 'YCN', 'result' => 'success', 'log_name' => 'document']))
            ->assertOk()->assertSee('YCN-TEST');
        $this->assertSame(DocumentStatus::Completed, $doc->fresh()->status);
    }

    public function test_rollback_leaves_no_log(): void
    {
        $doc = $this->request($this->admin());
        Activity::query()->delete();

        try {
            DB::transaction(function () use ($doc) {
                app(StockInRequestService::class)->complete($doc);
                throw new \RuntimeException('rollback');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, Activity::query()->count());
    }

    public function test_password_change_and_account_lock_are_logged_without_secrets(): void
    {
        $this->admin();
        $user = Account::factory()->create(['password' => 'password']);
        Activity::query()->delete();

        $other = Account::factory()->create(['password' => 'password']);
        Activity::query()->delete();

        $user->update(['status' => ActiveStatus::Inactive]);
        // Tài khoản đã khóa bị đăng xuất ngay, nên đổi mật khẩu bằng một tài khoản khác.
        $this->actingAs($other)->put(route('password.update'), [
            'current_password' => 'password',
            'password' => 'mat-khau-moi-123',
            'password_confirmation' => 'mat-khau-moi-123',
        ]);

        $this->assertSame(['locked', 'password_changed'], $this->events());
        $this->assertStringNotContainsString('mat-khau-moi-123', Activity::query()->get()->toJson());
    }

    public function test_causer_and_subject_stay_identifiable_after_deletion(): void
    {
        $actor = $this->admin();
        $name = $actor->display_name;
        $category = Category::create(['code' => 'C9', 'name' => 'Sẽ xóa', 'status' => 1]);
        $category->delete();
        $log = Activity::query()->where('event', 'deleted')->firstOrFail();
        $actor->delete();

        $this->admin();
        $this->get(route('activity-log.show', $log->id))->assertOk()->assertSee($name)->assertSee('C9');
    }

    public function test_non_admin_cannot_open_detail(): void
    {
        $user = Account::factory()->create();
        $user->assignRole('Nhân viên');
        $this->actingAs($user);
        $id = Activity::query()->value('id');

        $this->get(route('activity-log.show', $id))->assertForbidden();
    }

    public function test_receipt_and_issue_line_edits_and_approval_are_logged(): void
    {
        $admin     = $this->admin();
        $warehouse = Warehouse::factory()->create();
        $location  = Location::factory()->create(['warehouse_id' => $warehouse->id]);
        $product   = Product::factory()->create(['tracking_type' => 1]);
        $line      = fn (int $qty, array $extra = []) => [[
            'product_id' => $product->id, 'uom_id' => $product->uom_id, 'location_id' => $location->id,
            'expected_qty' => $qty, 'actual_qty' => $qty, 'lot_number' => '1',
        ] + $extra];

        foreach ([
            [StockReceiptService::class, 'receipt_date', 'approve', 'approved', 10],
            [StockIssueService::class, 'issue_date', 'complete', 'completed', 4],
        ] as [$class, $date, $finish, $event, $qty]) {
            $service = app($class);
            $header  = ['warehouse_id' => $warehouse->id, 'code' => "P-{$event}", $date => '2026-12-21', 'created_by' => $admin->id];
            $doc     = $service->create($header, $line($qty));
            $lotId   = $doc->details()->first()->lot_id;
            $created = Activity::query()->where('subject_type', $doc::class)->where('subject_id', $doc->id)->sole();
            $this->assertSame('created', $created->event);
            $this->assertSame('LO1', $created->properties['attributes']['lines'][0]['details'][0]['lot_id']);
            Activity::query()->delete();

            $service->update($doc, $header, $line($qty, ['lot_id' => $lotId]));
            $this->assertSame([], $this->events(), "{$event}: lưu không đổi thì không ghi");

            $service->update($doc->fresh(), $header, $line($qty - 1, ['lot_id' => $lotId]));
            $this->assertSame(['updated'], $this->events());
            $this->get(route('activity-log.show', Activity::query()->value('id')))
                ->assertOk()->assertSee('SL thực tế: ' . ($qty - 1));

            $service->{$finish}($doc->fresh());
            $this->assertSame(['updated', $event], $this->events());
        }
    }

    public function test_role_change_is_logged_once(): void
    {
        $this->admin();
        $account = Account::factory()->create();
        $account->assignRole('Nhân viên');
        Activity::query()->delete();
        $data = ['account_status' => ActiveStatus::Active->value, 'role' => 'Quản lý'];

        app(AccountService::class)->update($account, $data);
        app(AccountService::class)->update($account->fresh(), $data);

        $this->assertSame(['role_changed'], $this->events());
    }

    public function test_request_creation_logs_header_and_lines_once(): void
    {
        $this->request($this->admin());

        $log = Activity::query()->where('subject_type', StockInRequest::class)->sole();
        $this->assertSame('created', $log->event);
        $this->assertSame('VT1', $log->properties['attributes']['details'][0]['product_code']);
    }
}
