<?php

namespace Tests\Feature;

use App\Enums\ActiveStatus;
use App\Models\Master\Account;
use App\Models\Master\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_user_guide_endpoint_serves_html_with_security_headers(): void
    {
        $response = $this->get('/huong-dan');

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));
        $response->assertSee('Hướng dẫn sử dụng MenT WMS');
        $response->assertSee('manager@warehouse.local');
        $response->assertDontSee('Test@2026');
        $response->assertDontSee('Admin@1234');
        $response->assertDontSee('Test@1234');
    }

    public function test_login_page_links_to_user_guide(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee(route('user-guide'), false);
        $response->assertSee('Hướng dẫn sử dụng');
    }

    public function test_authenticated_header_links_to_user_guide(): void
    {
        $employee = Employee::factory()->create();
        $account = Account::create([
            'employee_id' => $employee->id,
            'username' => 'guide.viewer@warehouse.local',
            'password' => 'Secret@123456',
            'status' => ActiveStatus::Active->value,
        ]);

        $response = $this->actingAs($account)->get('/home');

        $response->assertOk();
        $response->assertSee(route('user-guide'), false);
        $response->assertSee('Hướng dẫn sử dụng');
    }
}
