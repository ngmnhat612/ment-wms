<?php

namespace Tests\Unit;

use Illuminate\Database\Connectors\SqlServerConnector;
use ReflectionMethod;
use Tests\TestCase;

class SqlServerDatabaseConfigTest extends TestCase
{
    public function test_boolean_false_trust_server_certificate_is_normalized_for_sqlsrv_dsn(): void
    {
        $config = $this->loadSqlSrvConfig([
            'DB_ENCRYPT' => 'yes',
            'DB_TRUST_SERVER_CERTIFICATE' => 'false',
            'DB_LOGIN_TIMEOUT' => '60',
        ]);

        $this->assertSame('yes', $config['encrypt']);
        $this->assertSame('false', $config['trust_server_certificate']);
        $this->assertSame(60, $config['login_timeout']);

        $dsn = $this->buildSqlSrvDsn($config);

        $this->assertStringContainsString('Encrypt=yes', $dsn);
        $this->assertStringContainsString('TrustServerCertificate=false', $dsn);
        $this->assertStringContainsString('LoginTimeout=60', $dsn);
    }

    public function test_boolean_true_and_false_encrypt_values_are_normalized_to_yes_and_no(): void
    {
        $enabled = $this->loadSqlSrvConfig([
            'DB_ENCRYPT' => 'true',
            'DB_TRUST_SERVER_CERTIFICATE' => 'true',
            'DB_LOGIN_TIMEOUT' => '',
        ]);

        $this->assertSame('yes', $enabled['encrypt']);
        $this->assertSame('true', $enabled['trust_server_certificate']);
        $this->assertNull($enabled['login_timeout']);

        $disabled = $this->loadSqlSrvConfig([
            'DB_ENCRYPT' => 'false',
            'DB_TRUST_SERVER_CERTIFICATE' => 'no',
            'DB_LOGIN_TIMEOUT' => '',
        ]);

        $this->assertSame('no', $disabled['encrypt']);
        $this->assertSame('no', $disabled['trust_server_certificate']);
        $this->assertNull($disabled['login_timeout']);

        $dsn = $this->buildSqlSrvDsn($disabled);
        $this->assertStringContainsString('Encrypt=no', $dsn);
        $this->assertStringContainsString('TrustServerCertificate=no', $dsn);
        $this->assertStringNotContainsString('LoginTimeout=', $dsn);
    }

    private function loadSqlSrvConfig(array $overrides): array
    {
        $backup = [];

        foreach ($overrides as $key => $value) {
            $backup[$key] = [
                'env' => $_ENV[$key] ?? null,
                'has_env' => array_key_exists($key, $_ENV),
                'server' => $_SERVER[$key] ?? null,
                'has_server' => array_key_exists($key, $_SERVER),
                'getenv' => getenv($key),
            ];

            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
            putenv("{$key}={$value}");
        }

        try {
            $database = require dirname(__DIR__, 2).'/config/database.php';

            return $database['connections']['sqlsrv'];
        } finally {
            foreach ($backup as $key => $state) {
                if ($state['has_env']) {
                    $_ENV[$key] = $state['env'];
                } else {
                    unset($_ENV[$key]);
                }

                if ($state['has_server']) {
                    $_SERVER[$key] = $state['server'];
                } else {
                    unset($_SERVER[$key]);
                }

                if ($state['getenv'] === false) {
                    putenv($key);
                } else {
                    putenv("{$key}={$state['getenv']}");
                }
            }
        }
    }

    private function buildSqlSrvDsn(array $config): string
    {
        $connector = new SqlServerConnector;
        $method = new ReflectionMethod($connector, 'getSqlSrvDsn');

        return $method->invoke($connector, $config);
    }
}
