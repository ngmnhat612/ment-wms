<?php

namespace Tests\Feature\Concurrency;

use Dotenv\Dotenv;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('slow')]
class SqlServerRowLockTest extends TestCase
{
    private ?array $sqlsrvConfig = null;

    private function skipOrFailSqlsrv(string $reason): void
    {
        if (filter_var(getenv('REQUIRE_SQLSRV_TESTS') ?: '', FILTER_VALIDATE_BOOLEAN)) {
            $this->fail("REQUIRE_SQLSRV_TESTS=1 nhưng không thể chạy kiểm thử SQL Server: {$reason}");
        }

        $this->markTestSkipped($reason);
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('pdo_sqlsrv')) {
            $this->skipOrFailSqlsrv('Driver pdo_sqlsrv chưa được cài đặt.');
        }

        $envFile = base_path('.env');
        if (! is_file($envFile)) {
            $this->skipOrFailSqlsrv('Không tìm thấy file .env để lấy cấu hình SQL Server.');
        }

        $env = Dotenv::parse(file_get_contents($envFile));
        if (($env['DB_CONNECTION'] ?? '') !== 'sqlsrv') {
            $this->skipOrFailSqlsrv('File .env không cấu hình DB_CONNECTION=sqlsrv.');
        }

        $this->sqlsrvConfig = array_merge(config('database.connections.sqlsrv', []), [
            'driver' => 'sqlsrv',
            'host' => $env['DB_HOST'] ?? '127.0.0.1',
            'port' => $env['DB_PORT'] ?? '1433',
            'database' => $env['DB_DATABASE'] ?? '',
            'username' => $env['DB_USERNAME'] ?? '',
            'password' => $env['DB_PASSWORD'] ?? '',
            'encrypt' => $env['DB_ENCRYPT'] ?? 'no',
            'trust_server_certificate' => $env['DB_TRUST_SERVER_CERTIFICATE'] ?? 'true',
        ]);

        Config::set('database.connections.sqlsrv_lock_a', $this->sqlsrvConfig);
        Config::set('database.connections.sqlsrv_lock_b', $this->sqlsrvConfig);

        try {
            DB::connection('sqlsrv_lock_a')->select('SELECT 1 AS ok');
        } catch (\Throwable $e) {
            $this->skipOrFailSqlsrv('Không kết nối được SQL Server: '.$e->getMessage());
        }
    }

    protected function tearDown(): void
    {
        DB::purge('sqlsrv_lock_a');
        DB::purge('sqlsrv_lock_b');
        parent::tearDown();
    }

    public function test_two_connections_block_on_same_document_row_and_see_updated_lock_version_after_commit(): void
    {
        $connA = DB::connection('sqlsrv_lock_a');
        $connB = DB::connection('sqlsrv_lock_b');

        $warehouseId = $connA->table('warehouses')->value('id');
        $accountId = $connA->table('accounts')->value('id');
        if (! $warehouseId || ! $accountId) {
            $this->skipOrFailSqlsrv('DB SQL Server chưa có dữ liệu warehouses/accounts tối thiểu.');
        }

        $code = 'LOCKTEST-'.strtoupper(Str::random(8));
        $receiptId = $connA->table('stock_receipt')->insertGetId([
            'warehouse_id' => $warehouseId,
            'code' => $code,
            'created_by' => $accountId,
            'status' => 1,
            'receipt_date' => now()->toDateString(),
            'note' => 'SQL Server 2-connection lock test',
            'lock_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {

            $connA->beginTransaction();
            $rowA = $connA->table('stock_receipt')->where('id', $receiptId)->lockForUpdate()->first();
            $this->assertSame(1, (int) $rowA->lock_version);

            $connB->unprepared('SET LOCK_TIMEOUT 300');
            $connB->beginTransaction();

            $blocked = false;
            try {
                $connB->table('stock_receipt')->where('id', $receiptId)->lockForUpdate()->first();
            } catch (QueryException $e) {
                $blocked = str_contains($e->getMessage(), '1222')
                    || str_contains(strtolower($e->getMessage()), 'lock request time out');
            } finally {
                $connB->rollBack();
            }

            $this->assertTrue($blocked, 'Kết nối B phải bị SQL Server chặn (error 1222) khi kết nối A đang giữ lockForUpdate.');

            $connA->table('stock_receipt')
                ->where('id', $receiptId)
                ->update(['lock_version' => 2, 'status' => 2, 'updated_at' => now()]);
            $connA->commit();

            $connB->beginTransaction();
            $rowB = $connB->table('stock_receipt')->where('id', $receiptId)->lockForUpdate()->first();
            $connB->commit();

            $this->assertSame(2, (int) $rowB->lock_version);
            $this->assertSame(2, (int) $rowB->status);
        } finally {
            if ($connA->transactionLevel() > 0) {
                $connA->rollBack();
            }
            if ($connB->transactionLevel() > 0) {
                $connB->rollBack();
            }
            $connA->table('stock_receipt')->where('id', $receiptId)->delete();
        }
    }

    public function test_two_connections_do_not_block_each_other_on_different_stocktake_detail_rows(): void
    {
        $connA = DB::connection('sqlsrv_lock_a');
        $connB = DB::connection('sqlsrv_lock_b');

        $warehouseId = $connA->table('warehouses')->value('id');
        $accountId = $connA->table('accounts')->value('id');
        $productId = $connA->table('products')->value('id');
        $uomId = $connA->table('uoms')->value('id');
        $locationId = $connA->table('locations')->where('warehouse_id', $warehouseId)->value('id');

        if (! $warehouseId || ! $accountId || ! $productId || ! $uomId || ! $locationId) {
            $this->skipOrFailSqlsrv('DB SQL Server chưa đủ dữ liệu nền để test khóa từng dòng kiểm kê.');
        }

        $code = 'KKLOCK-'.strtoupper(Str::random(8));
        $checkId = $connA->table('inventory_check')->insertGetId([
            'warehouse_id' => $warehouseId,
            'code' => $code,
            'check_scope' => 1,
            'check_type' => 1,
            'created_by' => $accountId,
            'status' => 2,
            'check_date' => now()->toDateString(),
            'lock_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $detail1Id = $connA->table('inventory_check_detail')->insertGetId([
            'inventory_check_id' => $checkId,
            'product_id' => $productId,
            'system_location_id' => $locationId,
            'uom_id' => $uomId,
            'system_qty' => 10,
            'lock_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $detail2Id = $connA->table('inventory_check_detail')->insertGetId([
            'inventory_check_id' => $checkId,
            'product_id' => $productId,
            'system_location_id' => $locationId,
            'uom_id' => $uomId,
            'system_qty' => 20,
            'lock_version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $connA->beginTransaction();
            $connA->table('inventory_check_detail')->where('id', $detail1Id)->lockForUpdate()->first();

            $connB->unprepared('SET LOCK_TIMEOUT 300');
            $connB->beginTransaction();
            $row2 = $connB->table('inventory_check_detail')->where('id', $detail2Id)->lockForUpdate()->first();
            $this->assertSame($detail2Id, (int) $row2->id);

            $blockedSameRow = false;
            try {
                $connB->table('inventory_check_detail')->where('id', $detail1Id)->lockForUpdate()->first();
            } catch (QueryException $e) {
                $blockedSameRow = str_contains($e->getMessage(), '1222')
                    || str_contains(strtolower($e->getMessage()), 'lock request time out');
            }

            $connB->rollBack();
            $connA->rollBack();

            $this->assertTrue($blockedSameRow, 'Khóa cùng 1 dòng inventory_check_detail phải bị chặn trên SQL Server.');
        } finally {
            if ($connA->transactionLevel() > 0) {
                $connA->rollBack();
            }
            if ($connB->transactionLevel() > 0) {
                $connB->rollBack();
            }
            $connA->table('inventory_check_detail')->where('inventory_check_id', $checkId)->delete();
            $connA->table('inventory_check')->where('id', $checkId)->delete();
        }
    }
}
