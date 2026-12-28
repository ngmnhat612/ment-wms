<?php

namespace Tests\Feature\StockRequest;

use App\Enums\DocumentStatus;
use App\Models\Master\Account;
use App\Models\Master\Warehouse;
use App\Services\StockRequest\StockInRequestService;
use App\Services\StockRequest\StockOutRequestService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

/**
 * Luồng danh sách gộp Yêu cầu nhập/xuất: lọc theo loại, trạng thái, từ khóa và sắp xếp.
 */
class StockRequestListTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPermissionCatalog;

    private Account $admin;
    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        $this->admin = Account::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);

        $this->warehouse = Warehouse::factory()->create();
    }

    public function test_stock_requests_index_filters_by_type_status_search_and_sorts(): void
    {
        $inReq = app(StockInRequestService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'code'         => 'YCN-LIST-001',
            'note'         => 'Yêu cầu nhập A',
        ], [['product_name' => 'Ốc vít', 'quantity' => 5, 'received_date' => now()->toDateString()]]);
        app(StockInRequestService::class)->complete($inReq);

        $outReq = app(StockOutRequestService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'code'         => 'YCX-LIST-001',
            'note'         => 'Yêu cầu xuất B',
        ], [['product_name' => 'Bulong', 'quantity' => 3, 'issue_date' => now()->toDateString()]]);

        $this->get(route('stock-requests.index'))
            ->assertOk()
            ->assertSee($inReq->code)
            ->assertSee($outReq->code);

        $this->get(route('stock-requests.index', ['request_type' => 'in']))
            ->assertOk()
            ->assertSee($inReq->code)
            ->assertDontSee($outReq->code);

        $this->get(route('stock-requests.index', ['request_type' => 'out']))
            ->assertOk()
            ->assertSee($outReq->code)
            ->assertDontSee($inReq->code);

        $this->get(route('stock-requests.index', ['status' => DocumentStatus::Draft->value]))
            ->assertOk()
            ->assertSee($outReq->code)
            ->assertDontSee($inReq->code);

        $this->get(route('stock-requests.index', ['search' => 'YCN-LIST', 'sort' => 'code', 'dir' => 'desc']))
            ->assertOk()
            ->assertSee($inReq->code)
            ->assertDontSee($outReq->code);
    }
}
