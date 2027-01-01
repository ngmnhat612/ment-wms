<?php

namespace Tests\Feature;

use Database\Seeders\AccountSeeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_endpoint_returns_ok_and_security_headers(): void
    {
        $response = $this->get('/health');

        $response->assertStatus(200)
            ->assertExactJson([
                'status' => 'ok',
                'database' => 'ok',
            ])
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_health_endpoint_returns_503_without_leaking_exception_when_database_is_down(): void
    {
        config([
            'session.driver' => 'database',
            'database.connections.broken_health' => [
                'driver' => 'sqlite',
                'database' => storage_path('framework/nonexistent_dir_health/missing.sqlite'),
            ],
            'database.default' => 'broken_health',
        ]);
        DB::purge('broken_health');

        $response = $this->get('/health');

        $response->assertStatus(503)
            ->assertExactJson([
                'status' => 'error',
                'database' => 'unavailable',
            ]);

        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
        $this->assertStringNotContainsString('nonexistent_dir_health', $response->getContent());
    }

    public function test_account_seeder_reads_admin_password_from_config_in_production(): void
    {
        $this->app['env'] = 'production';
        config([
            'app.seed_demo' => false,
            'app.seed_admin_password' => 'short',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SEED_ADMIN_PASSWORD');

        (new AccountSeeder)->run();
    }
}
