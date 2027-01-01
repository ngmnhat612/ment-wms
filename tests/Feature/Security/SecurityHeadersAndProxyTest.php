<?php

namespace Tests\Feature\Security;

use App\Models\Master\Account;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class SecurityHeadersAndProxyTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TrustProxies::at([]);
        parent::tearDown();
    }

    public function test_http_response_sets_security_headers_without_hsts(): void
    {
        $response = $this->get('/login');

        $response->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeader('X-Permitted-Cross-Domain-Policies', 'none')
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_https_response_includes_hsts_header(): void
    {
        $response = $this->get('https://localhost/login');

        $response->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_trusted_proxies_ignores_spoofed_forwarded_for_when_unconfigured_and_honors_when_configured(): void
    {
        TrustProxies::at([]);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
            ->get('/health', [
                'X-Forwarded-For' => '203.0.113.99',
            ])
            ->assertOk();
        $this->assertSame('198.51.100.10', request()->ip());

        TrustProxies::at(['127.0.0.1']);

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('/health', [
                'X-Forwarded-For' => '203.0.113.99',
                'X-Forwarded-Proto' => 'https',
            ])
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');

        $this->assertSame('203.0.113.99', request()->ip());
    }

    public function test_password_update_endpoint_is_rate_limited(): void
    {
        $this->seed(RoleSeeder::class);
        $account = Account::factory()->create();
        $account->assignRole('Admin');

        RateLimiter::clear(sha1('password.update|'.$account->id));

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($account)
                ->put(route('password.update'), [
                    'current_password' => 'wrong-password',
                    'password' => 'NewValidPass123',
                    'password_confirmation' => 'NewValidPass123',
                ])
                ->assertStatus(302);
        }

        $this->actingAs($account)
            ->put(route('password.update'), [
                'current_password' => 'wrong-password',
                'password' => 'NewValidPass123',
                'password_confirmation' => 'NewValidPass123',
            ])
            ->assertStatus(429);
    }
}
