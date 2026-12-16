<?php

namespace Tests\Feature\Ui;

use Illuminate\Support\Carbon;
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
        $this->assertSame('—', format_qty(null));
        $this->assertSame('—', format_qty('abc'));
        $this->assertSame('-', format_qty('', empty: '-'));
    }

    public function test_format_date(): void
    {
        $this->assertSame('16/12/2026', format_date('2026-12-16'));
        $this->assertSame('16/12/2026', format_date('2026-12-16 23:59:59'));
        $this->assertSame('17/12/2026', format_date('2026-12-16T20:00:00.000000Z'));
        $this->assertSame('16/12/2026', format_date(Carbon::create(2026, 12, 16)));

        foreach ([null, '', 'abc', '05/12/2026', '2026-02-30', '0000-00-00', '2026-12-16 25:00', 20261216] as $invalid) {
            $this->assertSame('—', format_date($invalid));
        }
    }

    public function test_page_header_with_and_without_title(): void
    {
        $this->blade('<x-ui.page-header><x-slot:actions>Nhập</x-slot:actions></x-ui.page-header>')
            ->assertSee('justify-content-end', false)
            ->assertSee('Nhập')
            ->assertDontSee('<h4', false);

        $this->blade('<x-ui.page-header title="PN-001"><x-slot:badge>Nháp</x-slot:badge></x-ui.page-header>')
            ->assertSeeInOrder(['<h4', 'PN-001', 'Nháp'], false);
    }

    public function test_filter_bar_shows_reset_only_when_filtered(): void
    {
        $this->blade('<x-ui.filter-bar title="Nhập/Xuất">ô lọc</x-ui.filter-bar>')
            ->assertSee('method="GET"', false)
            ->assertSee('ô lọc')
            ->assertDontSee('Xóa lọc');

        $this->app['request']->query->set('search', 'PN');

        $this->blade('<x-ui.filter-bar reset-url="/reset">x</x-ui.filter-bar>')
            ->assertSee('Xóa lọc')
            ->assertSee('href="/reset"', false);
    }

    public function test_stat_card(): void
    {
        $this->blade('<x-ui.stat-card label="Tổng nhập" value="1,200" color="success" href="/r" />')
            ->assertSee('border-start-success', false)
            ->assertSee('1,200')
            ->assertSee('stretched-link', false)
            ->assertDontSee('<svg', false);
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
}
