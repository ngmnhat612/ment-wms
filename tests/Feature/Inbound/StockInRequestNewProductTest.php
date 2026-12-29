<?php

namespace Tests\Feature\Inbound;

use App\Enums\ActiveStatus;
use App\Enums\DocumentStatus;
use App\Models\Inventory\Lot;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Product;
use App\Models\Master\Uom;
use App\Models\Master\Warehouse;
use App\Models\StockRequest\StockInRequest;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class StockInRequestNewProductTest extends TestCase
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

    public function test_create_form_renders_uom_autocomplete_and_uppercase_new_code(): void
    {
        Uom::factory()->create(['name' => 'Cuộn', 'status' => ActiveStatus::Active->value]);

        $this->get(route('stock-in-requests.create'))
            ->assertOk()
            ->assertSee('id="uomDatalist"', false)
            ->assertSee('value="Cuộn"', false)
            ->assertSee('list="uomDatalist"', false)
            ->assertSee('input-code new-product-code-input', false);
    }

    public function test_completing_stock_in_request_with_new_product_creates_product_and_uom_and_prefills_receipt(): void
    {
        $this->post(route('stock-in-requests.store'), [
            'warehouse_id' => $this->warehouse->id,
            'request_date' => '2026-12-29',
            'note' => 'Nhập vật tư mới',
            'details' => [[
                'received_date' => '2026-12-29',
                'product_code' => '',
                'new_product_code' => '  vtnew01  ',
                'product_name' => 'Cảm biến nhiệt độ PT100',
                'product_specification' => 'Dải -50..200C',
                'uom_name' => 'Bộ mới',
                'quantity' => 6,
                'lot_number' => 2,
            ]],
        ])->assertSessionHasNoErrors();

        $req = StockInRequest::query()->latest('id')->firstOrFail();
        $this->assertSame('VTNEW01', $req->details()->firstOrFail()->new_product_code);

        $this->assertDatabaseMissing('products', ['code' => 'VTNEW01']);
        $this->assertDatabaseMissing('uoms', ['name' => 'Bộ mới']);

        $this->post(route('stock-in-requests.complete', $req), [
            'lock_version' => $req->lock_version,
        ])->assertRedirect(route('stock-in-requests.show', $req))
            ->assertSessionHas('success');

        $this->assertSame(DocumentStatus::Completed, $req->fresh()->status);

        $uom = Uom::where('name', 'Bộ mới')->first();
        $this->assertNotNull($uom);

        $product = Product::where('code', 'VTNEW01')->first();
        $this->assertNotNull($product);
        $this->assertSame('Cảm biến nhiệt độ PT100', $product->name);
        $this->assertSame('Dải -50..200C', $product->specification);
        $this->assertNull($product->category_id);
        $this->assertSame($uom->id, (int) $product->uom_id);

        $this->get(route('receipts.create', ['stock_in_request_id' => $req->id]))
            ->assertOk()
            ->assertViewHas('prefillLines', function (array $lines) use ($product) {
                return count($lines) === 1
                    && $lines[0]['product_id'] === $product->id
                    && (float) $lines[0]['expected_qty'] === 6.0
                    && (int) $lines[0]['lot_number'] === 2;
            });
    }

    public function test_completing_blocks_when_new_product_code_already_exists_in_products(): void
    {
        $this->post(route('stock-in-requests.store'), [
            'warehouse_id' => $this->warehouse->id,
            'request_date' => '2026-12-29',
            'details' => [[
                'received_date' => '2026-12-29',
                'new_product_code' => 'DUP001',
                'product_name' => 'Vật tư trùng',
                'uom_name' => 'Cái',
                'quantity' => 3,
            ]],
        ])->assertSessionHasNoErrors();

        $req = StockInRequest::query()->latest('id')->firstOrFail();

        Product::factory()->create(['code' => 'DUP001']);

        $this->post(route('stock-in-requests.complete', $req), [
            'lock_version' => $req->lock_version,
        ])->assertRedirect(route('stock-in-requests.show', $req))
            ->assertSessionHas('error');

        $this->assertSame(DocumentStatus::Draft, $req->fresh()->status);
    }

    public function test_completing_with_new_product_blocks_user_without_product_create_permission(): void
    {

        $this->post(route('stock-in-requests.store'), [
            'warehouse_id' => $this->warehouse->id,
            'request_date' => '2026-12-29',
            'details' => [[
                'received_date' => '2026-12-29',
                'new_product_code' => 'NOPERM01',
                'product_name' => 'Vật tư cần quyền tạo',
                'uom_name' => 'Cái',
                'quantity' => 2,
            ]],
        ])->assertSessionHasNoErrors();

        $req = StockInRequest::query()->latest('id')->firstOrFail();

        $dept = Department::create(['code' => 'KT', 'name' => 'Kế toán', 'status' => 1]);
        $emp = Employee::factory()->create(['department_id' => $dept->id]);
        $mgr = Account::factory()->create(['employee_id' => $emp->id]);
        $mgr->assignRole('Quản lý');
        $this->actingAs($mgr);

        $this->assertTrue($mgr->can('stock_request.complete'));
        $this->assertFalse($mgr->can('product.create'));

        $this->post(route('stock-in-requests.complete', $req), [
            'lock_version' => $req->lock_version,
        ])->assertRedirect(route('stock-in-requests.show', $req))
            ->assertSessionHas('error');

        $this->assertSame(DocumentStatus::Draft, $req->fresh()->status);
        $this->assertDatabaseMissing('products', ['code' => 'NOPERM01']);
    }

    public function test_store_rejects_lot_number_already_existing_in_warehouse(): void
    {
        $product = Product::factory()->create(['code' => 'VT-LOT-01']);
        Lot::create([
            'product_id' => $product->id,
            'lot_code' => 'LO5',
            'lot_number' => 5,
        ]);

        $this->post(route('stock-in-requests.store'), [
            'warehouse_id' => $this->warehouse->id,
            'request_date' => '2026-12-29',
            'details' => [[
                'received_date' => '2026-12-29',
                'product_code' => 'VT-LOT-01',
                'product_name' => $product->name,
                'uom_name' => $product->uom->name,
                'quantity' => 10,
                'lot_number' => 5,
            ]],
        ])->assertSessionHasErrors('details.0.lot_number');
    }
}
