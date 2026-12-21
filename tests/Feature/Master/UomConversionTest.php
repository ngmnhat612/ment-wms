<?php

namespace Tests\Feature\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Uom;
use App\Models\Master\UomConversion;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UomConversionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    // =========================================================
    // ===== HELPERS =====
    // =========================================================

    private function actingAsAdmin(): Account
    {
        $account = Account::factory()->create();
        $account->assignRole('Admin');
        $this->actingAs($account);

        return $account;
    }

    private function actingAsQuanLy(?string $departmentName = 'Kho'): Account
    {
        $department = $departmentName
            ? Department::create(['code' => 'KHO', 'name' => $departmentName, 'status' => 1])
            : null;

        $employee = Employee::factory()->create(['department_id' => $department?->id]);
        $account  = Account::factory()->create(['employee_id' => $employee->id]);
        $account->assignRole('Quản lý');
        $this->actingAs($account);

        return $account;
    }

    private function actingAsNhanVien(): Account
    {
        $account = Account::factory()->create();
        $account->assignRole('Nhân viên');
        $this->actingAs($account);

        return $account;
    }

    private function makeConversion(?Uom $from = null, ?Uom $to = null, float $factor = 1000, int $status = 1): UomConversion
    {
        return UomConversion::create([
            'from_uom_id' => ($from ?? Uom::factory()->create())->id,
            'to_uom_id'   => ($to ?? Uom::factory()->create())->id,
            'factor'      => $factor,
            'status'      => $status,
        ]);
    }

    private function payload(Uom $from, Uom $to, array $override = []): array
    {
        return array_merge([
            'from_uom_id' => $from->id,
            'to_uom_id'   => $to->id,
            'factor'      => 1000,
            'status'      => 1,
        ], $override);
    }

    // =========================================================
    // ===== GUEST =====
    // =========================================================

    public function test_guest_cannot_view_index(): void
    {
        $this->get(route('master.uom-conversion.index'))
            ->assertRedirect(route('login'));
    }

    public function test_guest_cannot_store_update_or_destroy(): void
    {
        $conversion = $this->makeConversion();
        $from = Uom::factory()->create();
        $to   = Uom::factory()->create();

        $this->post(route('master.uom-conversion.store'), $this->payload($from, $to))
            ->assertRedirect(route('login'));

        $this->put(route('master.uom-conversion.update', $conversion), $this->payload($from, $to))
            ->assertRedirect(route('login'));

        $this->delete(route('master.uom-conversion.destroy', $conversion))
            ->assertRedirect(route('login'));
    }

    // =========================================================
    // ===== PHÂN QUYỀN =====
    // =========================================================

    public function test_admin_can_view_index_and_manage_buttons_are_shown(): void
    {
        $this->actingAsAdmin();
        $this->makeConversion();

        $this->get(route('master.uom-conversion.index'))
            ->assertOk()
            ->assertViewIs('master.uom_conversion.index')
            ->assertViewHas('canManage', true)
            ->assertSee('onclick="openModal()"', false)
            ->assertSee('title="Chỉnh sửa"', false);
    }

    public function test_nhan_vien_can_view_index_but_cannot_see_manage_buttons(): void
    {
        $this->actingAsNhanVien();
        $this->makeConversion();

        $this->get(route('master.uom-conversion.index'))
            ->assertOk()
            ->assertViewHas('canManage', false)
            ->assertDontSee('onclick="openModal()"', false)
            ->assertDontSee('title="Chỉnh sửa"', false);
    }

    public function test_nhan_vien_cannot_store_update_or_destroy(): void
    {
        $this->actingAsNhanVien();
        $conversion = $this->makeConversion();
        $from = Uom::factory()->create();
        $to   = Uom::factory()->create();

        $this->post(route('master.uom-conversion.store'), $this->payload($from, $to))->assertForbidden();
        $this->put(route('master.uom-conversion.update', $conversion), $this->payload($from, $to))->assertForbidden();
        $this->delete(route('master.uom-conversion.destroy', $conversion))->assertForbidden();

        $this->assertDatabaseCount('uom_conversions', 1);
    }

    public function test_quan_ly_in_kho_department_can_create_update_and_delete(): void
    {
        $this->actingAsQuanLy('Kho');
        $from = Uom::factory()->create();
        $to   = Uom::factory()->create();

        $this->post(route('master.uom-conversion.store'), $this->payload($from, $to))
            ->assertRedirect(route('master.uom-conversion.index'));
        $this->assertDatabaseCount('uom_conversions', 1);

        $conversion = UomConversion::first();

        $this->put(route('master.uom-conversion.update', $conversion), $this->payload($from, $to, ['factor' => 12]))
            ->assertRedirect(route('master.uom-conversion.index'));
        $this->assertEquals(12, (float) $conversion->fresh()->factor);

        $this->delete(route('master.uom-conversion.destroy', $conversion))
            ->assertRedirect(route('master.uom-conversion.index'));
        $this->assertDatabaseCount('uom_conversions', 0);
    }

    public function test_quan_ly_outside_kho_department_cannot_manage(): void
    {
        $this->actingAsQuanLy('Kế toán');
        $conversion = $this->makeConversion();
        $from = Uom::factory()->create();
        $to   = Uom::factory()->create();

        $this->post(route('master.uom-conversion.store'), $this->payload($from, $to))->assertForbidden();
        $this->put(route('master.uom-conversion.update', $conversion), $this->payload($from, $to))->assertForbidden();
        $this->delete(route('master.uom-conversion.destroy', $conversion))->assertForbidden();
    }

    public function test_quan_ly_without_department_cannot_manage(): void
    {
        $this->actingAsQuanLy(null);
        $from = Uom::factory()->create();
        $to   = Uom::factory()->create();

        $this->post(route('master.uom-conversion.store'), $this->payload($from, $to))->assertForbidden();
        $this->assertDatabaseCount('uom_conversions', 0);
    }

    // =========================================================
    // ===== CRUD =====
    // =========================================================

    public function test_admin_can_create_conversion(): void
    {
        $this->actingAsAdmin();
        $from = Uom::factory()->create();
        $to   = Uom::factory()->create();

        $response = $this->post(route('master.uom-conversion.store'), $this->payload($from, $to, ['factor' => 0.5]));

        $response->assertRedirect(route('master.uom-conversion.index'));
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('uom_conversions', [
            'from_uom_id' => $from->id,
            'to_uom_id'   => $to->id,
            'factor'      => 0.5,
            'status'      => 1,
        ]);
    }

    public function test_admin_can_update_conversion(): void
    {
        $this->actingAsAdmin();
        $from = Uom::factory()->create();
        $to   = Uom::factory()->create();
        $conversion = $this->makeConversion($from, $to, 10);

        $response = $this->put(
            route('master.uom-conversion.update', $conversion),
            $this->payload($from, $to, ['factor' => 25, 'status' => 0])
        );

        $response->assertRedirect(route('master.uom-conversion.index'));
        $response->assertSessionHas('success');

        $fresh = $conversion->fresh();
        $this->assertEquals(25, (float) $fresh->factor);
        $this->assertSame(ActiveStatus::Inactive, $fresh->status);
    }

    public function test_admin_can_delete_conversion_and_uoms_are_kept(): void
    {
        $this->actingAsAdmin();
        $from = Uom::factory()->create();
        $to   = Uom::factory()->create();
        $conversion = $this->makeConversion($from, $to);

        $response = $this->delete(route('master.uom-conversion.destroy', $conversion));

        $response->assertRedirect(route('master.uom-conversion.index'));
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('uom_conversions', ['id' => $conversion->id]);
        $this->assertDatabaseHas('uoms', ['id' => $from->id]);
        $this->assertDatabaseHas('uoms', ['id' => $to->id]);
    }

    public function test_index_shows_status_badge_from_enum(): void
    {
        $this->actingAsAdmin();
        $this->makeConversion(null, null, 5, 0);

        $this->get(route('master.uom-conversion.index'))
            ->assertOk()
            ->assertSee('<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Ngưng hoạt động</span>', false);
    }

    public function test_index_filters_by_search_and_status(): void
    {
        $this->actingAsAdmin();
        $kg  = Uom::factory()->create(['name' => 'Kilogram']);
        $g   = Uom::factory()->create(['name' => 'Gram']);
        $box = Uom::factory()->create(['name' => 'Thùng']);
        $pcs = Uom::factory()->create(['name' => 'Cái']);
        $this->makeConversion($kg, $g, 1000, 1);
        $this->makeConversion($box, $pcs, 24, 0);

        $this->get(route('master.uom-conversion.index', ['search' => 'Kilogram']))
            ->assertViewHas('conversions', fn ($p) => $p->total() === 1);

        $this->get(route('master.uom-conversion.index', ['status' => '0']))
            ->assertViewHas('conversions', fn ($p) => $p->total() === 1);
    }

    // =========================================================
    // ===== VALIDATION =====
    // =========================================================

    public function test_store_fails_validation_when_required_fields_missing(): void
    {
        $this->actingAsAdmin();

        $this->post(route('master.uom-conversion.store'), [])
            ->assertSessionHasErrors(['from_uom_id', 'to_uom_id', 'factor', 'status']);

        $this->assertDatabaseCount('uom_conversions', 0);
    }

    public function test_store_fails_when_from_and_to_are_the_same(): void
    {
        $this->actingAsAdmin();
        $uom = Uom::factory()->create();

        $this->post(route('master.uom-conversion.store'), $this->payload($uom, $uom))
            ->assertSessionHasErrors('to_uom_id');

        $this->assertDatabaseCount('uom_conversions', 0);
    }

    public function test_store_fails_when_uom_does_not_exist(): void
    {
        $this->actingAsAdmin();
        $to = Uom::factory()->create();

        $this->post(route('master.uom-conversion.store'), [
            'from_uom_id' => 999999,
            'to_uom_id'   => $to->id,
            'factor'      => 10,
            'status'      => 1,
        ])->assertSessionHasErrors('from_uom_id');
    }

    public function test_store_fails_when_uom_is_inactive(): void
    {
        $this->actingAsAdmin();
        $from = Uom::factory()->inactive()->create();
        $to   = Uom::factory()->create();

        $this->post(route('master.uom-conversion.store'), $this->payload($from, $to))
            ->assertSessionHasErrors('from_uom_id');

        $this->assertDatabaseCount('uom_conversions', 0);
    }

    #[DataProvider('invalidFactorProvider')]
    public function test_store_fails_with_invalid_factor(mixed $factor): void
    {
        $this->actingAsAdmin();
        $from = Uom::factory()->create();
        $to   = Uom::factory()->create();

        $this->post(route('master.uom-conversion.store'), $this->payload($from, $to, ['factor' => $factor]))
            ->assertSessionHasErrors('factor');

        $this->assertDatabaseCount('uom_conversions', 0);
    }

    public static function invalidFactorProvider(): array
    {
        return [
            'bằng 0'              => [0],
            'số âm'               => [-5],
            'không phải số'       => ['abc'],
            'nhỏ hơn 0,001'       => [0.0005],
            'quá 3 chữ số lẻ'     => [1.2345],
            'quá lớn'             => ['1000000000000000'],
        ];
    }

    public function test_store_fails_when_status_is_invalid(): void
    {
        $this->actingAsAdmin();
        $from = Uom::factory()->create();
        $to   = Uom::factory()->create();

        $this->post(route('master.uom-conversion.store'), $this->payload($from, $to, ['status' => 5]))
            ->assertSessionHasErrors('status');
    }

    // =========================================================
    // ===== QUY TẮC TRÙNG CẶP (Service) =====
    // =========================================================

    public function test_store_fails_when_pair_already_exists(): void
    {
        $this->actingAsAdmin();
        $from = Uom::factory()->create();
        $to   = Uom::factory()->create();
        $this->makeConversion($from, $to, 10);

        $this->post(route('master.uom-conversion.store'), $this->payload($from, $to, ['factor' => 20]))
            ->assertSessionHasErrors('to_uom_id');

        $this->assertDatabaseCount('uom_conversions', 1);
    }

    public function test_store_fails_when_reverse_pair_already_exists(): void
    {
        $this->actingAsAdmin();
        $from = Uom::factory()->create();
        $to   = Uom::factory()->create();
        $this->makeConversion($from, $to, 1000);

        $this->post(route('master.uom-conversion.store'), $this->payload($to, $from, ['factor' => 1]))
            ->assertSessionHasErrors('to_uom_id');

        $this->assertDatabaseCount('uom_conversions', 1);
    }

    public function test_update_can_keep_its_own_pair(): void
    {
        $this->actingAsAdmin();
        $from = Uom::factory()->create();
        $to   = Uom::factory()->create();
        $conversion = $this->makeConversion($from, $to, 10);

        $this->put(route('master.uom-conversion.update', $conversion), $this->payload($from, $to, ['factor' => 11]))
            ->assertSessionHasNoErrors();

        $this->assertEquals(11, (float) $conversion->fresh()->factor);
    }

    public function test_update_fails_when_pair_taken_by_another_conversion(): void
    {
        $this->actingAsAdmin();
        $a = Uom::factory()->create();
        $b = Uom::factory()->create();
        $c = Uom::factory()->create();
        $this->makeConversion($a, $b, 10);
        $other = $this->makeConversion($a, $c, 5);

        $this->put(route('master.uom-conversion.update', $other), $this->payload($a, $b))
            ->assertSessionHasErrors('to_uom_id');

        $this->assertSame($c->id, $other->fresh()->to_uom_id);
    }

    public function test_update_fails_when_reverse_pair_taken_by_another_conversion(): void
    {
        $this->actingAsAdmin();
        $a = Uom::factory()->create();
        $b = Uom::factory()->create();
        $c = Uom::factory()->create();
        $this->makeConversion($a, $b, 10);
        $other = $this->makeConversion($b, $c, 5);

        $this->put(route('master.uom-conversion.update', $other), $this->payload($b, $a))
            ->assertSessionHasErrors('to_uom_id');

        $this->assertSame($c->id, $other->fresh()->to_uom_id);
    }

    public function test_update_can_keep_inactive_uom_of_the_record(): void
    {
        $this->actingAsAdmin();
        $from = Uom::factory()->create();
        $to   = Uom::factory()->create();
        $conversion = $this->makeConversion($from, $to, 10);
        $to->update(['status' => ActiveStatus::Inactive->value]);

        $this->put(route('master.uom-conversion.update', $conversion), $this->payload($from, $to, ['factor' => 15]))
            ->assertSessionHasNoErrors();

        $this->assertEquals(15, (float) $conversion->fresh()->factor);
    }

    public function test_update_cannot_switch_to_a_different_inactive_uom(): void
    {
        $this->actingAsAdmin();
        $from     = Uom::factory()->create();
        $to       = Uom::factory()->create();
        $inactive = Uom::factory()->inactive()->create();
        $conversion = $this->makeConversion($from, $to, 10);

        $this->put(route('master.uom-conversion.update', $conversion), $this->payload($from, $inactive))
            ->assertSessionHasErrors('to_uom_id');

        $this->assertSame($to->id, $conversion->fresh()->to_uom_id);
    }

    public function test_index_form_has_hidden_id_field_and_lists_inactive_uom_in_use(): void
    {
        $this->actingAsAdmin();
        $from = Uom::factory()->create(['name' => 'Hộp']);
        $to   = Uom::factory()->create(['name' => 'Chiếc']);
        $this->makeConversion($from, $to, 6);
        $to->update(['status' => ActiveStatus::Inactive->value]);

        $this->get(route('master.uom-conversion.index'))
            ->assertOk()
            ->assertSee('name="_id"', false)
            ->assertSee('Chiếc (ngưng)');
    }
}
