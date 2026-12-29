<?php

namespace Tests\Feature\Ui;

use App\Enums\ActiveStatus;
use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SharedComponentsTest extends TestCase
{
    public function test_format_qty(): void
    {
        $this->assertSame('1,234.5', format_qty(1234.5));
        $this->assertSame('1,234.5', format_qty('1234.500'));
        $this->assertSame('100', format_qty(100, 0));
        $this->assertSame('100', format_qty(100));
        $this->assertSame('0', format_qty(0));
        $this->assertSame('-2.125', format_qty(-2.125));
        $this->assertSame('-', format_qty(null));
        $this->assertSame('-', format_qty('abc'));
        $this->assertSame('-', format_qty('', empty: '-'));
    }

    public function test_format_date(): void
    {
        $this->assertSame('16/12/2026', format_date('2026-12-16'));
        $this->assertSame('16/12/2026', format_date('2026-12-16 23:59:59'));
        $this->assertSame('17/12/2026', format_date('2026-12-16T20:00:00.000000Z'));
        $this->assertSame('16/12/2026', format_date(Carbon::create(2026, 12, 16)));

        foreach ([null, '', 'abc', '05/12/2026', '2026-02-30', '0000-00-00', '2026-12-16 25:00', 20261216] as $invalid) {
            $this->assertSame('-', format_date($invalid));
        }
    }

    public function test_page_header_with_and_without_title(): void
    {
        $this->blade('<x-ui.page-header><x-slot:actions>Nhập</x-slot:actions></x-ui.page-header>')
            ->assertSee('justify-content-end', false)
            ->assertSee('Nhập')
            ->assertDontSee('<h4', false);

        $this->blade('<x-ui.page-header title="PN-001" subtitle="Mô tả ngắn"><x-slot:badge>Nháp</x-slot:badge></x-ui.page-header>')
            ->assertSeeInOrder(['<h4', 'PN-001', 'Nháp', 'Mô tả ngắn'], false);
    }

    public function test_filter_bar_shows_reset_only_when_filtered(): void
    {
        $this->blade('<x-ui.filter-bar title="Nhập/Xuất">ô lọc<x-slot:extra>Hôm nay</x-slot:extra></x-ui.filter-bar>')
            ->assertSee('method="GET"', false)
            ->assertSee('wms-filter-layout', false)
            ->assertSee('wms-filter-fields', false)
            ->assertSee('wms-filter-actions', false)
            ->assertSee('btn-group', false)
            ->assertSee('btn-outline-secondary', false)
            ->assertSee('cil-filter', false)
            ->assertSee('cil-filter-x', false)
            ->assertSee('disabled', false)
            ->assertSee('ô lọc')
            ->assertSee('Hôm nay')
            ->assertDontSee('href="/reset"', false);

        $this->app['request']->query->set('search', 'PN');

        $this->blade('<x-ui.filter-bar reset-url="/reset">x</x-ui.filter-bar>')
            ->assertSee('btn-secondary', false)
            ->assertSee('cil-filter-x', false)
            ->assertSee('href="/reset"', false)
            ->assertDontSee('disabled', false);
    }

    public function test_stat_card(): void
    {
        $this->blade('<x-ui.stat-card label="Tổng nhập" value="1,200" color="success" href="/r" />')
            ->assertSee('text-white bg-success', false)
            ->assertSee('1,200')
            ->assertSee('stretched-link', false)
            ->assertDontSee('<svg', false);

        $this->blade('<x-ui.stat-card variant="icon" label="Tổng nhập trong kỳ" value="+1,279" color="success" icon="cil-arrow-thick-bottom" />')
            ->assertSee('card h-100 overflow-hidden', false)
            ->assertSee('bg-success text-white p-4 me-3', false)
            ->assertSee('text-success', false)
            ->assertSee('+1,279')
            ->assertSee('cil-arrow-thick-bottom', false);
    }

    public function test_form_field_renders_value_and_error(): void
    {
        $this->withViewErrors(['lines.0.qty' => 'Số lượng không hợp lệ'])
            ->blade('<x-ui.form-field name="lines[0][qty]" label="Số lượng" value="5" step="any" required />')
            ->assertSee('name="lines[0][qty]"', false)
            ->assertSee('id="lines_0_qty"', false)
            ->assertSee('value="5"', false)
            ->assertSee('step="any"', false)
            ->assertSee('is-invalid', false)
            ->assertSee('Số lượng không hợp lệ');
    }

    public function test_form_field_accepts_custom_control(): void
    {
        $this->withViewErrors([])
            ->blade('<x-ui.form-field name="kind" label="Loại"><select id="kind" name="kind"></select></x-ui.form-field>')
            ->assertSee('<select', false)
            ->assertDontSee('<input', false);
    }

    public function test_form_field_supports_named_error_bag_and_readonly(): void
    {
        $this->withViewErrors(['password' => 'Mật khẩu quá ngắn'], 'updatePassword')
            ->blade('<x-ui.form-field name="password" label="Mật khẩu" type="password" error-bag="updatePassword" readonly />')
            ->assertSee('is-invalid', false)
            ->assertSee('bg-body-secondary', false)
            ->assertSee('Mật khẩu quá ngắn');
    }

    public function test_status_badge_with_enum_and_fallback(): void
    {
        $this->blade('<x-ui.status-badge :status="$s" />', ['s' => ActiveStatus::Active])
            ->assertSee('bg-success-subtle', false)
            ->assertSee('Hoạt động');

        $this->blade('<x-ui.status-badge :status="$s" />', ['s' => LedgerTransactionType::Transfer])
            ->assertSee('bg-info-subtle', false)
            ->assertSee('Chuyển vị trí');

        $this->blade('<x-ui.status-badge label="Hết hạn" color="danger" />')
            ->assertSee('bg-danger-subtle', false)
            ->assertSee('Hết hạn');
    }

    public function test_code_component(): void
    {
        $this->blade('<x-ui.code value="PN-001" href="/receipts/1" />')
            ->assertSee('href="/receipts/1"', false)
            ->assertSee('PN-001');

        $this->blade('<x-ui.code :value="null" />')
            ->assertSee('-')
            ->assertDontSee('<code', false);
    }

    public function test_section_card(): void
    {
        $this->blade('<x-ui.section-card title="Thông tin phiếu" flush><x-slot:actions>Thêm</x-slot:actions> Nội dung <x-slot:footer>Tổng: 2</x-slot:footer></x-ui.section-card>')
            ->assertSee('Thông tin phiếu')
            ->assertSee('card-body p-0', false)
            ->assertSee('Tổng: 2');
    }

    public function test_inline_filter(): void
    {
        $this->blade('<x-ui.inline-filter title="Danh mục" action="/master/category" :fields="[\'search\']"><input name="search" /></x-ui.inline-filter>')
            ->assertSee('wms-filter-layout', false)
            ->assertSee('wms-filter-fields', false)
            ->assertSee('wms-filter-actions', false)
            ->assertSee('wms-inline-filter', false)
            ->assertSee('Danh mục');
    }

    public function test_confirm_modal(): void
    {
        $this->blade('<x-ui.confirm-modal id="okModal" title="Xác nhận duyệt" confirm-label="Duyệt" variant="success" action="/receipts/1/approve" />')
            ->assertSee('id="okModal"', false)
            ->assertSee('action="/receipts/1/approve"', false)
            ->assertSee('btn-success', false)
            ->assertSee('Duyệt');
    }

    public function test_ui_guardrail_all_enum_badges_use_subtle_style(): void
    {
        $enumFiles = File::files(app_path('Enums'));
        $violations = [];

        foreach ($enumFiles as $file) {
            $class = 'App\\Enums\\'.$file->getFilenameWithoutExtension();
            if (! enum_exists($class) || ! method_exists($class, 'badgeClass')) {
                continue;
            }

            foreach ($class::cases() as $case) {
                $cls = $case->badgeClass();
                if (! str_contains($cls, '-subtle')) {
                    $violations[] = "{$class}::{$case->name} => {$cls}";
                }
            }
        }

        $this->assertSame([], $violations, "Enum badgeClass chưa theo chuẩn subtle:\n".implode("\n", $violations));
        $this->assertStringContainsString('-subtle', LedgerDirection::In->badgeClass());
        $this->assertStringContainsString('-subtle', LedgerDirection::Out->badgeClass());
    }

    public function test_ui_guardrail_blade_views_follow_design_system(): void
    {
        $violations = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            $rel = str_replace('\\', '/', $file->getRelativePathname());
            if (
                ! str_ends_with($rel, '.blade.php')
                || str_starts_with($rel, 'vendor/')
                || str_contains($rel, 'print')
                || str_ends_with($rel, '/pdf.blade.php')
            ) {
                continue;
            }

            $content = File::get($file->getPathname());

            if (preg_match('/<style\b/i', $content)) {
                $violations[] = "{$rel}: chứa thẻ <style> inline";
            }
            if (preg_match('/\bstyle="/i', $content)) {
                $violations[] = "{$rel}: chứa thuộc tính style=\"...\" inline";
            }
            if (preg_match('/(?:window\.)?confirm\s*\(|return\s+confirm\s*\(/i', $content)) {
                $violations[] = "{$rel}: dùng window.confirm() thay vì x-ui.confirm-modal";
            }
            if (preg_match('/Route::has\s*\(/', $content)) {
                $violations[] = "{$rel}: còn Route::has() thừa trong view";
            }
            if (preg_match('/Carbon::parse\s*\(/', $content)) {
                $violations[] = "{$rel}: gọi Carbon::parse() trực tiếp thay vì format_date()";
            }
            if (preg_match('/\$fmt\s*=/', $content)) {
                $violations[] = "{$rel}: tự định nghĩa \$fmt thay vì format_qty()";
            }

            $visible = preg_replace('/\{\{--.*?--\}\}|^\s*\/\/.*$/ms', '', $content);
            if (str_contains((string) $visible, '—')) {
                $violations[] = "{$rel}: chứa dấu '—' thay vì '-'";
            }
        }

        $this->assertSame([], $violations, "Vi phạm chuẩn Design System:\n".implode("\n", $violations));
    }
}
