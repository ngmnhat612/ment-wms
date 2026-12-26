<?php

namespace Tests\Feature\Notification;

use App\Enums\StockDocumentAction;
use App\Enums\StockDocumentKind;
use App\Events\StockDocumentChanged;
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
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

/** A21: bổ sung bằng chứng cho REQ-NOTI-046, 048. */
class NotificationPartialGapsTest extends TestCase
{
    use RefreshDatabase, SeedsPermissionCatalog;

    private Account $manager;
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
        $actor = Account::factory()->create();
        $actor->assignRole('Admin');
        $this->actingAs($actor);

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

    private function event(): StockDocumentChanged
    {
        return new StockDocumentChanged(
            StockDocumentKind::StockInRequest, StockDocumentAction::Created, 7, 'YCN0007', 999, 'Nguyễn Văn A'
        );
    }

    // ── REQ-NOTI-046 / TC-NOTI-046 ───────────────────────────────────────

    public function test_rolled_back_transaction_pushes_no_job(): void
    {
        Queue::fake();

        try {
            DB::transaction(function () {
                event($this->event());
                throw new \DomainException('lỗi nghiệp vụ');
            });
        } catch (\DomainException) {
        }

        Queue::assertNothingPushed();

        // Đối chứng: giao dịch thành công thì có đúng một job.
        DB::transaction(fn () => event($this->event()));
        Queue::assertCount(1);
    }

    // ── REQ-NOTI-048 / TC-NOTI-048 ───────────────────────────────────────

    public static function documents(): array
    {
        return [
            'yêu cầu nhập' => ['stock-in-requests', StockInRequest::class, 'complete'],
            'yêu cầu xuất' => ['stock-out-requests', StockOutRequest::class, 'complete'],
            'phiếu nhập'   => ['receipts', StockReceipt::class, 'approve'],
            'phiếu xuất'   => ['issues', StockIssue::class, 'complete'],
        ];
    }

    #[DataProvider('documents')]
    public function test_editing_or_cancelling_a_completed_document_is_silent(
        string $prefix, string $model, string $finish
    ): void {
        $this->post(route("{$prefix}.store"), $this->payload($prefix, 5))->assertSessionHasNoErrors();
        $document = $model::query()->latest('id')->firstOrFail();
        $draft    = $document->status;

        $this->post(route("{$prefix}.{$finish}", $document))->assertSessionHasNoErrors();
        $completed = $document->fresh()->getAttributes();
        $this->assertNotEquals($draft, $document->fresh()->status, 'Chứng từ chưa hoàn thành được.');
        $this->manager->notifications()->delete();

        foreach ([
            $this->put(route("{$prefix}.update", $document), $this->payload($prefix, 6)),
            $this->post(route("{$prefix}.cancel", $document)),
        ] as $response) {
            $this->assertTrue(
                $response->getStatusCode() === 403 || session()->has('error'),
                'Thao tác trên chứng từ đã hoàn thành phải bị từ chối.'
            );
        }

        $this->assertSame($completed, $document->fresh()->getAttributes());
        $this->assertSame(0, $this->manager->notifications()->count());
    }

    private function payload(string $prefix, float $qty): array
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
            'issues'             => ['issue_date' => now()->toDateString(), 'code' => '', 'lines' => [['lot_number' => '1'] + $line]],
        };
    }
}
