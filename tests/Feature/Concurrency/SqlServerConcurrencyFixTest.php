<?php

namespace Tests\Feature\Concurrency;

use App\Enums\ActiveStatus;
use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckStatus;
use App\Enums\LocationType;
use App\Enums\LotSerialStatus;
use App\Enums\StockRotation;
use App\Enums\TrackingType;
use App\Models\Master\Account;
use App\Services\Concurrency\LockManager;
use App\Services\Inventory\StockService;
use Dotenv\Dotenv;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Live SQL Server 2-connection & 2-process verification suite for Phase 2 concurrency fixes (RC-01..RC-27).
 * Uses real SQL Server connections configured in .env and cleans up 100% of created fixture rows in finally blocks.
 */
#[Group('slow')]
class SqlServerConcurrencyFixTest extends TestCase
{
    private array $envVars = [];

    private array $sqlsrvConfig = [];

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

        $this->envVars = Dotenv::parse(file_get_contents($envFile));
        if (($this->envVars['DB_CONNECTION'] ?? '') !== 'sqlsrv') {
            $this->skipOrFailSqlsrv('File .env không cấu hình DB_CONNECTION=sqlsrv.');
        }

        $targetDb = $this->envVars['SQLSRV_TEST_DATABASE']
            ?? (getenv('SQLSRV_TEST_DATABASE') ?: ($this->envVars['DB_DATABASE'] ?? ''));

        $this->sqlsrvConfig = array_merge(config('database.connections.sqlsrv', []), [
            'driver' => 'sqlsrv',
            'host' => $this->envVars['DB_HOST'] ?? '127.0.0.1',
            'port' => $this->envVars['DB_PORT'] ?? '1433',
            'database' => $targetDb,
            'username' => $this->envVars['DB_USERNAME'] ?? '',
            'password' => $this->envVars['DB_PASSWORD'] ?? '',
            'encrypt' => $this->envVars['DB_ENCRYPT'] ?? 'no',
            'trust_server_certificate' => $this->envVars['DB_TRUST_SERVER_CERTIFICATE'] ?? 'true',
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

    private function connA(): ConnectionInterface
    {
        return DB::connection('sqlsrv_lock_a');
    }

    private function connB(): ConnectionInterface
    {
        return DB::connection('sqlsrv_lock_b');
    }

    private function workerEnv(): array
    {
        $base = [];
        foreach ([
            'SystemRoot', 'SYSTEMROOT', 'PATH', 'Path', 'TEMP', 'TMP',
            'COMSPEC', 'WINDIR', 'PATHEXT', 'USERNAME', 'USERPROFILE', 'HOMEDRIVE', 'HOMEPATH',
            'HOME', 'USER', 'LANG', 'LC_ALL', 'LD_LIBRARY_PATH', 'ODBCINI', 'ODBCSYSINI', 'SSL_CERT_FILE', 'SSL_CERT_DIR',
        ] as $key) {
            $val = getenv($key);
            if ($val !== false) {
                $base[$key] = $val;
            }
        }

        // Apply .env verbatim (DB_CONNECTION=sqlsrv, CACHE_STORE=database, etc.), force QUEUE_CONNECTION=sync
        return array_merge($base, $this->envVars, [
            'DB_DATABASE' => $this->sqlsrvConfig['database'],
            'QUEUE_CONNECTION' => 'sync',
            'BROADCAST_CONNECTION' => 'log',
        ]);
    }

    /**
     * Launch N parallel PHP worker processes synchronized via a file barrier.
     *
     * @param  array<int, array<string, mixed>>  $payloads
     * @return array<int, array<string, mixed>>
     */
    private function runParallelWorkers(array $payloads): array
    {
        $workerScript = __DIR__.'/sqlsrv_worker.php';
        $phpBin = PHP_BINARY;
        $env = $this->workerEnv();
        $runId = 'cc_'.Str::random(10);
        $tmpDir = sys_get_temp_dir();
        $goFile = $tmpDir.DIRECTORY_SEPARATOR.$runId.'_go';

        $procs = [];
        $pipesList = [];
        $readyFiles = [];

        try {
            foreach ($payloads as $i => $payload) {
                $readyFile = $tmpDir.DIRECTORY_SEPARATOR.$runId."_ready_{$i}";
                $readyFiles[] = $readyFile;

                if (count($payloads) > 1) {
                    $payload['barrier_ready'] = $readyFile;
                    $payload['barrier_go'] = $goFile;
                }

                $encoded = base64_encode(json_encode($payload, JSON_UNESCAPED_UNICODE));
                $cmd = [$phpBin, $workerScript, $encoded];

                $proc = proc_open(
                    $cmd,
                    [
                        0 => ['pipe', 'r'],
                        1 => ['pipe', 'w'],
                        2 => ['pipe', 'w'],
                    ],
                    $pipes,
                    base_path(),
                    $env
                );

                $this->assertIsResource($proc, "Không thể khởi tạo worker #{$i}");
                fclose($pipes[0]);
                $procs[$i] = $proc;
                $pipesList[$i] = $pipes;
            }

            if (count($payloads) > 1) {
                $deadline = microtime(true) + 15.0;
                while (microtime(true) < $deadline) {
                    $allReady = true;
                    foreach ($readyFiles as $rf) {
                        if (! is_file($rf)) {
                            $allReady = false;
                            break;
                        }
                    }
                    if ($allReady) {
                        break;
                    }
                    usleep(10000);
                }
                file_put_contents($goFile, '1');
            }

            $results = [];
            foreach ($procs as $i => $proc) {
                stream_set_blocking($pipesList[$i][1], false);
                stream_set_blocking($pipesList[$i][2], false);
                $stdout = '';
                $stderr = '';
                $openPipes = [1 => $pipesList[$i][1], 2 => $pipesList[$i][2]];

                while ($openPipes !== []) {
                    $read = array_values($openPipes);
                    $write = null;
                    $except = null;
                    if (@stream_select($read, $write, $except, 0, 200000) === false) {
                        break;
                    }
                    foreach ($read as $pipe) {
                        $chunk = fread($pipe, 8192);
                        if ($chunk === '' || $chunk === false) {
                            if (feof($pipe)) {
                                foreach ($openPipes as $k => $p) {
                                    if ($p === $pipe) {
                                        unset($openPipes[$k]);
                                    }
                                }
                            }
                        } elseif ($pipe === $pipesList[$i][1]) {
                            $stdout .= $chunk;
                        } else {
                            $stderr .= $chunk;
                        }
                    }
                }

                fclose($pipesList[$i][1]);
                fclose($pipesList[$i][2]);
                $exitCode = proc_close($proc);

                $decoded = json_decode(trim((string) $stdout), true);
                if (! is_array($decoded)) {
                    $this->fail("Worker #{$i} trả về output không hợp lệ (exit={$exitCode}): STDOUT=[{$stdout}] STDERR=[{$stderr}]");
                }
                $results[$i] = $decoded;
            }

            return $results;
        } finally {
            @unlink($goFile);
            foreach ($readyFiles as $rf) {
                @unlink($rf);
            }
        }
    }

    private function runSingleWorker(array $payload): array
    {
        return $this->runParallelWorkers([$payload])[0];
    }

    /**
     * Create an isolated fixture sandbox in SQL Server (dedicated Warehouse, Locations, Category, UOM, Product, Employee).
     */
    private function createSandbox(string $prefix, int $trackingType = 1): array
    {
        $conn = $this->connA();
        $tag = $prefix.strtoupper(Str::random(5));
        $now = now();

        $adminId = (int) ($conn->table('accounts')
            ->join('model_has_roles', 'model_has_roles.model_id', '=', 'accounts.id')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'Admin')
            ->where('accounts.status', ActiveStatus::Active->value)
            ->orderBy('accounts.id')
            ->value('accounts.id') ?? 0);

        $this->assertGreaterThan(0, $adminId, 'SQL Server phải có sẵn ít nhất 1 tài khoản Admin hoạt động.');

        $beforeActivityId = (int) ($conn->table('activity_log')->max('id') ?? 0);
        $beforeLedgerId = (int) ($conn->table('stock_ledger')->max('id') ?? 0);
        $beforeNotificationIds = $conn->table('notifications')->pluck('id')->all();
        $beforeSequences = $conn->table('code_sequences')->pluck('last_value', 'scope_key')->all();

        $khoDeptId = (int) ($conn->table('departments')->where('name', 'Kho')->value('id')
            ?? $conn->table('departments')->orderBy('id')->value('id'));

        $empId = $conn->table('employees')->insertGetId([
            'code' => 'E'.$tag,
            'name' => 'Test Emp '.$tag,
            'unique_name' => 'Test Emp '.$tag.' E'.$tag,
            'department_id' => $khoDeptId,
            'status' => 1,
            'lock_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $whId = $conn->table('warehouses')->insertGetId([
            'code' => 'W'.$tag,
            'name' => 'Test WH '.$tag,
            'manager_id' => $empId,
            'status' => 1,
            'lock_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $rootLocId = $conn->table('locations')->insertGetId([
            'warehouse_id' => $whId,
            'code' => 'VIR-W'.$tag,
            'name' => 'Root '.$tag,
            'type' => LocationType::Virtual->value,
            'status' => 1,
            'lock_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $conn->table('warehouses')->where('id', $whId)->update(['root_location_id' => $rootLocId]);

        $locA = $conn->table('locations')->insertGetId([
            'warehouse_id' => $whId,
            'parent_id' => $rootLocId,
            'code' => 'LA'.$tag,
            'name' => 'Loc A '.$tag,
            'type' => LocationType::Internal->value,
            'status' => 1,
            'lock_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $locB = $conn->table('locations')->insertGetId([
            'warehouse_id' => $whId,
            'parent_id' => $rootLocId,
            'code' => 'LB'.$tag,
            'name' => 'Loc B '.$tag,
            'type' => LocationType::Internal->value,
            'status' => 1,
            'lock_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $locC = $conn->table('locations')->insertGetId([
            'warehouse_id' => $whId,
            'parent_id' => $rootLocId,
            'code' => 'LC'.$tag,
            'name' => 'Loc C '.$tag,
            'type' => LocationType::Internal->value,
            'status' => 1,
            'lock_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $conn->table('warehouse_employees')->insert([
            'warehouse_id' => $whId,
            'employee_id' => $empId,
            'is_primary' => 1,
            'lock_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $uomId = $conn->table('uoms')->insertGetId([
            'code' => 'U'.$tag,
            'name' => 'Uom '.$tag,
            'status' => 1,
            'lock_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $catId = $conn->table('categories')->insertGetId([
            'code' => 'C'.$tag,
            'name' => 'Cat '.$tag,
            'status' => 1,
            'lock_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $prodId = $conn->table('products')->insertGetId([
            'code' => 'P'.$tag,
            'name' => 'Prod '.$tag,
            'category_id' => $catId,
            'uom_id' => $uomId,
            'tracking_type' => $trackingType,
            'stock_rotation' => StockRotation::FIFO->value,
            'status' => 1,
            'lock_version' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return [
            'tag' => $tag,
            'admin_id' => $adminId,
            'employee_id' => $empId,
            'warehouse_id' => $whId,
            'root_location_id' => $rootLocId,
            'loc_a' => $locA,
            'loc_b' => $locB,
            'loc_c' => $locC,
            'uom_id' => $uomId,
            'category_id' => $catId,
            'product_id' => $prodId,
            'extra_product_ids' => [],
            'extra_account_ids' => [],
            'extra_employee_ids' => [],
            'extra_department_ids' => [],
            'extra_uom_ids' => [],
            'extra_in_request_ids' => [],
            'extra_tokens' => [],
            'before_activity_id' => $beforeActivityId,
            'before_ledger_id' => $beforeLedgerId,
            'before_notification_ids' => $beforeNotificationIds,
            'before_sequences' => $beforeSequences,
        ];
    }

    private function cleanupSandbox(array $sb): void
    {
        $conn = $this->connA();
        if ($conn->transactionLevel() > 0) {
            $conn->rollBack();
        }
        if ($this->connB()->transactionLevel() > 0) {
            $this->connB()->rollBack();
        }

        $whId = $sb['warehouse_id'];
        $prodIds = array_values(array_unique(array_merge([$sb['product_id']], $sb['extra_product_ids'])));
        // Include any variants created under our test product
        $variantIds = $conn->table('products')
            ->where('parent_id', $sb['product_id'])
            ->orWhere('code', 'like', 'P'.$sb['tag'].'.%')
            ->pluck('id')
            ->all();
        $prodIds = array_values(array_unique(array_merge($prodIds, $variantIds)));

        $checkIds = $conn->table('inventory_check')->where('warehouse_id', $whId)->pluck('id')->all();
        if ($checkIds !== []) {
            $adjIds = $conn->table('stock_adjustment')->whereIn('check_id', $checkIds)->pluck('id')->all();
            if ($adjIds !== []) {
                $conn->table('inventory_check_detail')->whereIn('locked_by_adjustment_id', $adjIds)->update(['locked_by_adjustment_id' => null]);
                $conn->table('stock_adjustment_details')->whereIn('stock_adjustment_id', $adjIds)->delete();
                $conn->table('stock_adjustment')->whereIn('id', $adjIds)->delete();
            }
            $freezeIds = $conn->table('inventory_freeze')->whereIn('check_id', $checkIds)->pluck('id')->all();
            if ($freezeIds !== []) {
                $conn->table('inventory_freeze_detail')->whereIn('freeze_id', $freezeIds)->delete();
                $conn->table('inventory_freeze')->whereIn('id', $freezeIds)->delete();
            }
            $conn->table('inventory_check_location')->whereIn('inventory_check_id', $checkIds)->delete();
            $conn->table('inventory_check_detail')->whereIn('inventory_check_id', $checkIds)->delete();
            $conn->table('inventory_check')->whereIn('id', $checkIds)->delete();
        }

        $issueIds = $conn->table('stock_issue')->where('warehouse_id', $whId)->pluck('id')->all();
        if ($issueIds !== []) {
            $issueLineIds = $conn->table('stock_issue_line')->whereIn('stock_issue_id', $issueIds)->pluck('id')->all();
            if ($issueLineIds !== []) {
                $conn->table('stock_issue_detail')->whereIn('stock_issue_line_id', $issueLineIds)->delete();
                $conn->table('stock_issue_line')->whereIn('id', $issueLineIds)->delete();
            }
            $conn->table('stock_issue')->whereIn('id', $issueIds)->delete();
        }

        $receiptIds = $conn->table('stock_receipt')->where('warehouse_id', $whId)->pluck('id')->all();
        if ($receiptIds !== []) {
            $receiptLineIds = $conn->table('stock_receipt_line')->whereIn('stock_receipt_id', $receiptIds)->pluck('id')->all();
            if ($receiptLineIds !== []) {
                $conn->table('stock_receipt_detail')->whereIn('stock_receipt_line_id', $receiptLineIds)->delete();
                $conn->table('stock_receipt_line')->whereIn('id', $receiptLineIds)->delete();
            }
            $conn->table('stock_receipt')->whereIn('id', $receiptIds)->delete();
        }

        $inReqIds = array_values(array_unique(array_merge(
            $sb['extra_in_request_ids'],
            $conn->table('stock_in_request')->where('warehouse_id', $whId)->pluck('id')->all()
        )));
        if ($inReqIds !== []) {
            $conn->table('stock_in_request_detail')->whereIn('stock_in_request_id', $inReqIds)->delete();
            $conn->table('stock_in_request')->whereIn('id', $inReqIds)->delete();
        }

        $conn->table('stock_ledger')->where('id', '>', $sb['before_ledger_id'])->delete();
        $conn->table('stocks')->where('warehouse_id', $whId)->delete();
        if ($prodIds !== []) {
            $conn->table('stocks')->whereIn('product_id', $prodIds)->delete();
            $conn->table('serials')->whereIn('product_id', $prodIds)->delete();
            $conn->table('lots')->whereIn('product_id', $prodIds)->delete();
            $conn->table('putaway_rules')->whereIn('product_id', $prodIds)->delete();
            $conn->table('reorder_rules')->whereIn('product_id', $prodIds)->delete();
            $conn->table('code_sequences')->whereIn('scope_key', array_map(fn ($id) => "lot:{$id}", $prodIds))->delete();
        }

        $conn->table('putaway_rules')->where('warehouse_id', $whId)->orWhere('category_id', $sb['category_id'])->delete();
        $conn->table('reorder_rules')->where('warehouse_id', $whId)->delete();

        // Delete child variants before parent product
        $conn->table('products')->whereIn('id', $prodIds)->whereNotNull('parent_id')->delete();
        $conn->table('products')->whereIn('id', $prodIds)->delete();
        $conn->table('categories')->where('id', $sb['category_id'])->delete();

        $uomIds = array_values(array_unique(array_merge([$sb['uom_id']], $sb['extra_uom_ids'])));
        $conn->table('uoms')->whereIn('id', $uomIds)->delete();

        $conn->table('warehouse_employees')->where('warehouse_id', $whId)->delete();
        $conn->table('warehouses')->where('id', $whId)->update(['root_location_id' => null]);
        $conn->table('locations')->where('warehouse_id', $whId)->update(['parent_id' => null]);
        $conn->table('locations')->where('warehouse_id', $whId)->delete();
        $conn->table('warehouses')->where('id', $whId)->delete();

        if ($sb['extra_account_ids'] !== []) {
            $conn->table('account_permission_overrides')->whereIn('account_id', $sb['extra_account_ids'])->delete();
            $conn->table('model_has_roles')->whereIn('model_id', $sb['extra_account_ids'])->delete();
            $conn->table('accounts')->whereIn('id', $sb['extra_account_ids'])->delete();
        }

        $empIds = array_values(array_unique(array_merge([$sb['employee_id']], $sb['extra_employee_ids'])));
        $conn->table('employees')->whereIn('id', $empIds)->delete();

        if ($sb['extra_department_ids'] !== []) {
            $conn->table('role_department_permissions')->whereIn('department_id', $sb['extra_department_ids'])->delete();
            $conn->table('departments')->whereIn('id', $sb['extra_department_ids'])->delete();
        }

        if ($sb['extra_tokens'] !== []) {
            $conn->table('submission_tokens')->whereIn('token', $sb['extra_tokens'])->delete();
        }

        $conn->table('code_sequences')->where('scope_key', 'like', 'variant:P'.$sb['tag'].'%')->delete();
        // Restore any shared code_sequences counters touched during the test
        $beforeSeq = $sb['before_sequences'] ?? [];
        $currentSeq = $conn->table('code_sequences')->pluck('last_value', 'scope_key')->all();
        foreach ($currentSeq as $key => $val) {
            if (! array_key_exists($key, $beforeSeq)) {
                $conn->table('code_sequences')->where('scope_key', $key)->delete();
            } elseif ((int) $val !== (int) $beforeSeq[$key]) {
                $conn->table('code_sequences')->where('scope_key', $key)->update(['last_value' => $beforeSeq[$key]]);
            }
        }
        $conn->table('activity_log')->where('id', '>', $sb['before_activity_id'])->delete();
        $beforeNotifIds = $sb['before_notification_ids'] ?? [];
        if ($beforeNotifIds === []) {
            $conn->table('notifications')->delete();
        } else {
            $conn->table('notifications')->whereNotIn('id', $beforeNotifIds)->delete();
        }
    }

    private function assertNoDeadlock(array $results, string $label): void
    {
        foreach ($results as $idx => $res) {
            if (! ($res['ok'] ?? false)) {
                $msg = (string) ($res['error'] ?? '');
                $sqlstate = (string) ($res['sqlstate'] ?? '');
                $this->assertFalse(
                    $sqlstate === '40001' || str_contains(strtolower($msg), 'deadlock'),
                    "{$label}: Worker #{$idx} bị DEADLOCK trên SQL Server: [{$sqlstate}] {$msg}"
                );
            }
        }
    }

    public function test_rc01_concurrent_relocate_and_db_check_constraints(): void
    {
        $sb = $this->createSandbox('R01');
        $conn = $this->connA();

        try {
            $lotId = $conn->table('lots')->insertGetId([
                'product_id' => $sb['product_id'],
                'lot_code' => 'LO1',
                'lot_number' => 1,
                'status' => LotSerialStatus::InStock->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $conn->table('stocks')->insert([
                'warehouse_id' => $sb['warehouse_id'],
                'product_id' => $sb['product_id'],
                'lot_id' => $lotId,
                'current_location_id' => $sb['loc_a'],
                'quantity' => 25,
                'reserved_qty' => 0,
                'status' => LotSerialStatus::InStock->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Seed a dead zero-qty row at loc_b to verify relocate removes dead target instead of duplicating
            $conn->table('stocks')->insert([
                'warehouse_id' => $sb['warehouse_id'],
                'product_id' => $sb['product_id'],
                'lot_id' => $lotId,
                'current_location_id' => $sb['loc_b'],
                'quantity' => 0,
                'reserved_qty' => 0,
                'status' => LotSerialStatus::Consumed->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 2 parallel processes attempt to relocate the SAME stock row to Loc B and Loc C
            $results = $this->runParallelWorkers([
                [
                    'action' => 'rc01_relocate',
                    'auth_account_id' => $sb['admin_id'],
                    'params' => [
                        'product_id' => $sb['product_id'],
                        'lot_id' => $lotId,
                        'from_location_id' => $sb['loc_a'],
                        'to_location_id' => $sb['loc_b'],
                    ],
                ],
                [
                    'action' => 'rc01_relocate',
                    'auth_account_id' => $sb['admin_id'],
                    'params' => [
                        'product_id' => $sb['product_id'],
                        'lot_id' => $lotId,
                        'from_location_id' => $sb['loc_a'],
                        'to_location_id' => $sb['loc_c'],
                    ],
                ],
            ]);

            $this->assertNoDeadlock($results, 'RC-01 relocate');
            $okCount = count(array_filter($results, fn ($r) => $r['ok']));
            $this->assertSame(1, $okCount, 'Chỉ đúng 1 worker relocate thành công; worker kia bị chặn vì nguồn đã chuyển.');

            $totalQty = (float) $conn->table('stocks')->where('lot_id', $lotId)->sum('quantity');
            $activeRows = $conn->table('stocks')->where('lot_id', $lotId)->where('quantity', '>', 0)->count();
            $this->assertEqualsWithDelta(25.0, $totalQty, 0.0001);
            $this->assertSame(1, $activeRows);

            // Verify SQL Server CHECK constraints reject negative quantity, negative reserved_qty, and reserved_qty > quantity
            $stockId = (int) $conn->table('stocks')->where('lot_id', $lotId)->where('quantity', '>', 0)->value('id');
            foreach ([
                ['quantity' => -1],
                ['reserved_qty' => -1],
                ['reserved_qty' => 999],
            ] as $badUpdate) {
                $rejected = false;
                try {
                    $conn->table('stocks')->where('id', $stockId)->update($badUpdate);
                } catch (QueryException) {
                    $rejected = true;
                }
                $this->assertTrue($rejected, 'SQL Server CHECK constraint phải chặn update không hợp lệ: '.json_encode($badUpdate));
            }
        } finally {
            $this->cleanupSandbox($sb);
        }
    }

    public function test_rc02_receipt_approve_and_stocktake_start_do_not_deadlock(): void
    {
        $sb = $this->createSandbox('R02');
        $conn = $this->connA();

        try {
            $lotId = $conn->table('lots')->insertGetId([
                'product_id' => $sb['product_id'],
                'lot_code' => 'LO1',
                'lot_number' => 1,
                'status' => LotSerialStatus::InStock->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $conn->table('stocks')->insert([
                'warehouse_id' => $sb['warehouse_id'],
                'product_id' => $sb['product_id'],
                'lot_id' => $lotId,
                'current_location_id' => $sb['loc_a'],
                'quantity' => 10,
                'reserved_qty' => 0,
                'status' => LotSerialStatus::InStock->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $receiptId = $conn->table('stock_receipt')->insertGetId([
                'warehouse_id' => $sb['warehouse_id'],
                'code' => 'NK-'.$sb['tag'],
                'created_by' => $sb['admin_id'],
                'status' => DocumentStatus::Draft->value,
                'receipt_date' => now()->toDateString(),
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $lineId = $conn->table('stock_receipt_line')->insertGetId([
                'stock_receipt_id' => $receiptId,
                'product_id' => $sb['product_id'],
                'uom_id' => $sb['uom_id'],
                'expected_qty' => 5,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $conn->table('stock_receipt_detail')->insert([
                'stock_receipt_line_id' => $lineId,
                'lot_id' => $lotId,
                'location_id' => $sb['loc_a'],
                'actual_qty' => 5,
                'lot_number_snapshot' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $checkId = $conn->table('inventory_check')->insertGetId([
                'warehouse_id' => $sb['warehouse_id'],
                'code' => 'KK-'.$sb['tag'],
                'check_scope' => InventoryCheckScope::EntireWarehouse->value,
                'check_type' => 1,
                'created_by' => $sb['admin_id'],
                'status' => InventoryCheckStatus::Draft->value,
                'check_date' => now()->toDateString(),
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $conn->table('inventory_check_detail')->insert([
                'inventory_check_id' => $checkId,
                'product_id' => $sb['product_id'],
                'lot_id' => $lotId,
                'system_location_id' => $sb['loc_a'],
                'uom_id' => $sb['uom_id'],
                'assignment_id' => $sb['employee_id'],
                'system_qty' => 10,
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $results = $this->runParallelWorkers([
                ['action' => 'rc02_receipt_approve', 'auth_account_id' => $sb['admin_id'], 'receipt_id' => $receiptId],
                ['action' => 'rc02_stocktake_start', 'auth_account_id' => $sb['admin_id'], 'check_id' => $checkId],
            ]);

            $this->assertNoDeadlock($results, 'RC-02 receipt approve vs stocktake start');
            $this->assertTrue($results[1]['ok'], 'Stocktake start phải thành công không deadlock: '.json_encode($results));

            $receiptStatus = (int) $conn->table('stock_receipt')->where('id', $receiptId)->value('status');
            $stockQty = (float) $conn->table('stocks')->where('lot_id', $lotId)->sum('quantity');
            $checkSystemQty = (float) $conn->table('inventory_check_detail')->where('inventory_check_id', $checkId)->sum('system_qty');

            if ($receiptStatus === DocumentStatus::Completed->value) {
                $this->assertEqualsWithDelta(15.0, $stockQty, 0.0001);
                $this->assertEqualsWithDelta(15.0, $checkSystemQty, 0.0001, 'Snapshot phải đồng bộ nếu Receipt duyệt trước.');
            } else {
                $this->assertFalse($results[0]['ok']);
                $this->assertEqualsWithDelta(10.0, $stockQty, 0.0001);
                $this->assertEqualsWithDelta(10.0, $checkSystemQty, 0.0001);
            }
        } finally {
            $this->cleanupSandbox($sb);
        }
    }

    public function test_rc03_issue_complete_vs_stocktake_and_opposite_order_issues_do_not_deadlock(): void
    {
        $sb = $this->createSandbox('R03');
        $conn = $this->connA();

        try {
            $prod2 = $conn->table('products')->insertGetId([
                'code' => 'P2'.$sb['tag'],
                'name' => 'Prod2 '.$sb['tag'],
                'category_id' => $sb['category_id'],
                'uom_id' => $sb['uom_id'],
                'tracking_type' => TrackingType::Lot->value,
                'stock_rotation' => StockRotation::FIFO->value,
                'status' => 1,
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $sb['extra_product_ids'][] = $prod2;

            $lot1 = $conn->table('lots')->insertGetId([
                'product_id' => $sb['product_id'],
                'lot_code' => 'LO1',
                'lot_number' => 1,
                'status' => LotSerialStatus::InStock->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $lot2 = $conn->table('lots')->insertGetId([
                'product_id' => $prod2,
                'lot_code' => 'LO1',
                'lot_number' => 1,
                'status' => LotSerialStatus::InStock->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $conn->table('stocks')->insert([
                [
                    'warehouse_id' => $sb['warehouse_id'],
                    'product_id' => $sb['product_id'],
                    'lot_id' => $lot1,
                    'current_location_id' => $sb['loc_a'],
                    'quantity' => 50,
                    'reserved_qty' => 0,
                    'status' => LotSerialStatus::InStock->value,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'warehouse_id' => $sb['warehouse_id'],
                    'product_id' => $prod2,
                    'lot_id' => $lot2,
                    'current_location_id' => $sb['loc_a'],
                    'quantity' => 50,
                    'reserved_qty' => 0,
                    'status' => LotSerialStatus::InStock->value,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

            // Part A: 2 concurrent StockIssue::create() with opposite product order [P1, P2] vs [P2, P1]
            $lineP1 = [
                'product_id' => $sb['product_id'],
                'uom_id' => $sb['uom_id'],
                'expected_qty' => 5,
                'actual_qty' => 5,
                'location_id' => $sb['loc_a'],
                'lot_number' => '1',
            ];
            $lineP2 = [
                'product_id' => $prod2,
                'uom_id' => $sb['uom_id'],
                'expected_qty' => 5,
                'actual_qty' => 5,
                'location_id' => $sb['loc_a'],
                'lot_number' => '1',
            ];

            $createResults = $this->runParallelWorkers([
                [
                    'action' => 'rc03_issue_create',
                    'auth_account_id' => $sb['admin_id'],
                    'header' => ['warehouse_id' => $sb['warehouse_id'], 'code' => 'PX1-'.$sb['tag'], 'issue_date' => now()->toDateString()],
                    'lines' => [$lineP1, $lineP2],
                ],
                [
                    'action' => 'rc03_issue_create',
                    'auth_account_id' => $sb['admin_id'],
                    'header' => ['warehouse_id' => $sb['warehouse_id'], 'code' => 'PX2-'.$sb['tag'], 'issue_date' => now()->toDateString()],
                    'lines' => [$lineP2, $lineP1],
                ],
            ]);

            $this->assertNoDeadlock($createResults, 'RC-03 opposite-order issues');
            $this->assertTrue($createResults[0]['ok'], 'Issue 1 phải thành công: '.json_encode($createResults[0]));
            $this->assertTrue($createResults[1]['ok'], 'Issue 2 phải thành công: '.json_encode($createResults[1]));
            $this->assertEqualsWithDelta(10.0, (float) $conn->table('stocks')->where('lot_id', $lot1)->value('reserved_qty'), 0.0001);
            $this->assertEqualsWithDelta(10.0, (float) $conn->table('stocks')->where('lot_id', $lot2)->value('reserved_qty'), 0.0001);

            // Part B: StockIssue::complete() vs InventoryCheck::start() on same warehouse -> 0 deadlocks
            $checkId = $conn->table('inventory_check')->insertGetId([
                'warehouse_id' => $sb['warehouse_id'],
                'code' => 'KK-'.$sb['tag'],
                'check_scope' => InventoryCheckScope::EntireWarehouse->value,
                'check_type' => 1,
                'created_by' => $sb['admin_id'],
                'status' => InventoryCheckStatus::Draft->value,
                'check_date' => now()->toDateString(),
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $conn->table('inventory_check_detail')->insert([
                'inventory_check_id' => $checkId,
                'product_id' => $sb['product_id'],
                'lot_id' => $lot1,
                'system_location_id' => $sb['loc_a'],
                'uom_id' => $sb['uom_id'],
                'assignment_id' => $sb['employee_id'],
                'system_qty' => 50,
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $issue1Id = (int) $createResults[0]['result']['issue_id'];
            $vsResults = $this->runParallelWorkers([
                ['action' => 'rc03_issue_complete', 'auth_account_id' => $sb['admin_id'], 'issue_id' => $issue1Id],
                ['action' => 'rc02_stocktake_start', 'auth_account_id' => $sb['admin_id'], 'check_id' => $checkId],
            ]);

            $this->assertNoDeadlock($vsResults, 'RC-03 issue complete vs stocktake start');
            $this->assertTrue($vsResults[1]['ok'], 'Stocktake start phải thành công không deadlock: '.json_encode($vsResults));
        } finally {
            $this->cleanupSandbox($sb);
        }
    }

    public function test_rc04_employee_delete_and_account_update_do_not_deadlock(): void
    {
        $sb = $this->createSandbox('R04');
        $conn = $this->connA();

        try {
            $deptId = (int) $conn->table('departments')->orderBy('id')->value('id');
            $staffRoleId = (int) $conn->table('roles')->where('name', 'Nhân viên')->value('id');

            $empId = $conn->table('employees')->insertGetId([
                'code' => 'E4'.$sb['tag'],
                'name' => 'Target Emp '.$sb['tag'],
                'unique_name' => 'Target Emp '.$sb['tag'].' E4'.$sb['tag'],
                'department_id' => $deptId,
                'status' => 1,
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $sb['extra_employee_ids'][] = $empId;

            $accId = $conn->table('accounts')->insertGetId([
                'employee_id' => $empId,
                'username' => 'u4_'.strtolower($sb['tag']),
                'password' => bcrypt('password123'),
                'status' => 1,
                'is_protected' => 0,
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $sb['extra_account_ids'][] = $accId;

            $conn->table('model_has_roles')->insert([
                'role_id' => $staffRoleId,
                'model_type' => Account::class,
                'model_id' => $accId,
            ]);

            $results = $this->runParallelWorkers([
                ['action' => 'rc04_employee_delete', 'auth_account_id' => $sb['admin_id'], 'employee_id' => $empId],
                [
                    'action' => 'rc04_account_update',
                    'auth_account_id' => $sb['admin_id'],
                    'account_id' => $accId,
                    'data' => ['role' => 'Nhân viên', 'account_status' => 0],
                ],
            ]);

            $this->assertNoDeadlock($results, 'RC-04 employee delete vs account update');
            $this->assertTrue($results[0]['ok'], 'Employee delete phải hoàn tất không deadlock: '.json_encode($results));
            $this->assertFalse($conn->table('employees')->where('id', $empId)->exists());
            $this->assertFalse($conn->table('accounts')->where('id', $accId)->exists());
        } finally {
            $this->cleanupSandbox($sb);
        }
    }

    public function test_rc05_concurrent_serial_reuse_across_lots_is_blocked(): void
    {
        $sb = $this->createSandbox('R05', TrackingType::LotAndSerial->value);
        $conn = $this->connA();

        try {
            $serialCode = 'SER-'.$sb['tag'].'-01';

            $results = $this->runParallelWorkers([
                [
                    'action' => 'rc05_receipt_create_serial',
                    'auth_account_id' => $sb['admin_id'],
                    'header' => ['warehouse_id' => $sb['warehouse_id'], 'code' => 'NKS1-'.$sb['tag'], 'receipt_date' => now()->toDateString()],
                    'lines' => [[
                        'product_id' => $sb['product_id'],
                        'uom_id' => $sb['uom_id'],
                        'expected_qty' => 1,
                        'actual_qty' => 1,
                        'location_id' => $sb['loc_a'],
                        'lot_number' => '1',
                        'serial_numbers' => $serialCode,
                    ]],
                ],
                [
                    'action' => 'rc05_receipt_create_serial',
                    'auth_account_id' => $sb['admin_id'],
                    'header' => ['warehouse_id' => $sb['warehouse_id'], 'code' => 'NKS2-'.$sb['tag'], 'receipt_date' => now()->toDateString()],
                    'lines' => [[
                        'product_id' => $sb['product_id'],
                        'uom_id' => $sb['uom_id'],
                        'expected_qty' => 1,
                        'actual_qty' => 1,
                        'location_id' => $sb['loc_a'],
                        'lot_number' => '2',
                        'serial_numbers' => $serialCode,
                    ]],
                ],
            ]);

            $this->assertNoDeadlock($results, 'RC-05 concurrent cross-lot serial');
            $okCount = count(array_filter($results, fn ($r) => $r['ok']));
            $this->assertSame(1, $okCount, 'Chỉ đúng 1 phiếu được gán sê-ri; phiếu còn lại phải bị chặn: '.json_encode($results));
            $this->assertSame(1, $conn->table('serials')->where('product_id', $sb['product_id'])->where('serial_number', $serialCode)->count());
        } finally {
            $this->cleanupSandbox($sb);
        }
    }

    public function test_rc06_category_and_product_delete_rollback_preserves_rules(): void
    {
        $sb = $this->createSandbox('R06');
        $conn = $this->connA();

        try {
            $catRuleId = $conn->table('putaway_rules')->insertGetId([
                'warehouse_id' => $sb['warehouse_id'],
                'category_id' => $sb['category_id'],
                'product_id' => null,
                'location_id' => $sb['loc_a'],
                'status' => 1,
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $prodRuleId = $conn->table('putaway_rules')->insertGetId([
                'warehouse_id' => $sb['warehouse_id'],
                'category_id' => null,
                'product_id' => $sb['product_id'],
                'location_id' => $sb['loc_b'],
                'status' => 1,
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $reorderRuleId = $conn->table('reorder_rules')->insertGetId([
                'warehouse_id' => $sb['warehouse_id'],
                'product_id' => $sb['product_id'],
                'employee_id' => $sb['employee_id'],
                'min_qty' => 5,
                'max_qty' => 20,
                'status' => 1,
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Category is referenced by $sb['product_id'] -> delete must fail AND roll back putaway_rules deletion
            $catRes = $this->runSingleWorker([
                'action' => 'rc06_category_delete',
                'auth_account_id' => $sb['admin_id'],
                'category_id' => $sb['category_id'],
            ]);
            $this->assertFalse($catRes['ok']);
            $this->assertTrue($conn->table('putaway_rules')->where('id', $catRuleId)->exists(), 'putaway_rules của danh mục phải được bảo toàn khi xóa bị chặn.');

            // Product is referenced by a lot -> delete must fail AND preserve both putaway_rules and reorder_rules
            $conn->table('lots')->insert([
                'product_id' => $sb['product_id'],
                'lot_code' => 'LO1',
                'lot_number' => 1,
                'status' => LotSerialStatus::InStock->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $prodRes = $this->runSingleWorker([
                'action' => 'rc06_product_delete',
                'auth_account_id' => $sb['admin_id'],
                'product_id' => $sb['product_id'],
            ]);
            $this->assertFalse($prodRes['ok']);
            $this->assertTrue($conn->table('putaway_rules')->where('id', $prodRuleId)->exists(), 'putaway_rules của vật tư phải được bảo toàn.');
            $this->assertTrue($conn->table('reorder_rules')->where('id', $reorderRuleId)->exists(), 'reorder_rules của vật tư phải được bảo toàn.');
        } finally {
            $this->cleanupSandbox($sb);
        }
    }

    public function test_rc07_concurrent_location_reparent_cannot_create_cycle(): void
    {
        $sb = $this->createSandbox('R07');
        $conn = $this->connA();

        try {
            $results = $this->runParallelWorkers([
                [
                    'action' => 'rc07_location_reparent',
                    'auth_account_id' => $sb['admin_id'],
                    'location_id' => $sb['loc_a'],
                    'data' => [
                        'parent_id' => $sb['loc_b'],
                        'warehouse_id' => $sb['warehouse_id'],
                        'code' => 'LA'.$sb['tag'],
                        'name' => 'Loc A '.$sb['tag'],
                        'type' => LocationType::Internal->value,
                        'status' => 1,
                    ],
                ],
                [
                    'action' => 'rc07_location_reparent',
                    'auth_account_id' => $sb['admin_id'],
                    'location_id' => $sb['loc_b'],
                    'data' => [
                        'parent_id' => $sb['loc_a'],
                        'warehouse_id' => $sb['warehouse_id'],
                        'code' => 'LB'.$sb['tag'],
                        'name' => 'Loc B '.$sb['tag'],
                        'type' => LocationType::Internal->value,
                        'status' => 1,
                    ],
                ],
            ]);

            $this->assertNoDeadlock($results, 'RC-07 location reparent');
            $okCount = count(array_filter($results, fn ($r) => $r['ok']));
            $this->assertSame(1, $okCount, 'Chỉ đúng 1 bên đổi cha thành công; bên còn lại phải bị chặn vòng lặp: '.json_encode($results));

            $parentA = (int) $conn->table('locations')->where('id', $sb['loc_a'])->value('parent_id');
            $parentB = (int) $conn->table('locations')->where('id', $sb['loc_b'])->value('parent_id');
            $this->assertFalse($parentA === $sb['loc_b'] && $parentB === $sb['loc_a'], 'Không bao giờ được tạo chu trình cha-con.');
        } finally {
            $this->cleanupSandbox($sb);
        }
    }

    public function test_rc08_admin_account_lock_serializes_concurrent_admin_mutations_on_sql_server(): void
    {
        $connA = $this->connA();
        $connB = $this->connB();
        $originalDefault = DB::getDefaultConnection();

        try {
            DB::setDefaultConnection('sqlsrv_lock_a');
            $connA->beginTransaction();
            $lockedA = app(LockManager::class)->lockAdminAccounts();
            $this->assertNotEmpty($lockedA);

            DB::setDefaultConnection('sqlsrv_lock_b');
            $connB->unprepared('SET LOCK_TIMEOUT 300');
            $connB->beginTransaction();
            $blocked = false;
            try {
                app(LockManager::class)->lockAdminAccounts();
            } catch (QueryException $e) {
                $blocked = str_contains($e->getMessage(), '1222')
                    || str_contains(strtolower($e->getMessage()), 'lock request time out');
            } finally {
                $connB->rollBack();
            }

            $connA->rollBack();
            $this->assertTrue($blocked, 'LockManager::lockAdminAccounts() phải chặn kết nối B trên SQL Server (error 1222).');
        } finally {
            DB::setDefaultConnection($originalDefault);
            if ($connA->transactionLevel() > 0) {
                $connA->rollBack();
            }
            if ($connB->transactionLevel() > 0) {
                $connB->rollBack();
            }
        }
    }

    public function test_rc09_concurrent_code_generation_and_auto_lots_never_collide(): void
    {
        $sb = $this->createSandbox('R09');
        $conn = $this->connA();
        $receiptSeqKey = 'doc:stock_receipt:NK-'.now()->format('Ym');
        $prevSeq = $conn->table('code_sequences')->where('scope_key', $receiptSeqKey)->first();

        try {
            // Part A: 2 parallel processes generate 5 receipt codes each -> 10 unique codes
            $codeResults = $this->runParallelWorkers([
                ['action' => 'rc09_generate_codes', 'count' => 5],
                ['action' => 'rc09_generate_codes', 'count' => 5],
            ]);
            $this->assertNoDeadlock($codeResults, 'RC-09 generate codes');
            $this->assertTrue($codeResults[0]['ok'] && $codeResults[1]['ok']);
            $allCodes = array_merge($codeResults[0]['result']['codes'], $codeResults[1]['result']['codes']);
            $this->assertCount(10, array_unique($allCodes), '10 mã phiếu sinh đồng thời phải hoàn toàn duy nhất: '.json_encode($allCodes));

            // Part B: 2 parallel processes create draft receipts with empty lot_number for SAME product -> 2 distinct lots!
            $lotResults = $this->runParallelWorkers([
                [
                    'action' => 'rc09_receipt_create_autolot',
                    'auth_account_id' => $sb['admin_id'],
                    'header' => ['warehouse_id' => $sb['warehouse_id'], 'code' => 'NKL1-'.$sb['tag'], 'receipt_date' => now()->toDateString()],
                    'lines' => [[
                        'product_id' => $sb['product_id'],
                        'uom_id' => $sb['uom_id'],
                        'expected_qty' => 5,
                        'actual_qty' => 5,
                        'location_id' => $sb['loc_a'],
                        'lot_number' => '',
                    ]],
                ],
                [
                    'action' => 'rc09_receipt_create_autolot',
                    'auth_account_id' => $sb['admin_id'],
                    'header' => ['warehouse_id' => $sb['warehouse_id'], 'code' => 'NKL2-'.$sb['tag'], 'receipt_date' => now()->toDateString()],
                    'lines' => [[
                        'product_id' => $sb['product_id'],
                        'uom_id' => $sb['uom_id'],
                        'expected_qty' => 7,
                        'actual_qty' => 7,
                        'location_id' => $sb['loc_a'],
                        'lot_number' => '',
                    ]],
                ],
            ]);

            $this->assertNoDeadlock($lotResults, 'RC-09 auto-lot');
            $this->assertTrue($lotResults[0]['ok'] && $lotResults[1]['ok'], 'Cả 2 phiếu nhập auto-lot phải thành công: '.json_encode($lotResults));
            $this->assertNotSame(
                $lotResults[0]['result']['lot_id'],
                $lotResults[1]['result']['lot_id'],
                '2 phiếu nhập auto-lot đồng thời KHÔNG được gộp chung 1 Lô!'
            );
            $this->assertSame(2, $conn->table('lots')->where('product_id', $sb['product_id'])->count());
        } finally {
            if ($prevSeq) {
                $conn->table('code_sequences')->where('scope_key', $receiptSeqKey)->update(['last_value' => $prevSeq->last_value]);
            } else {
                $conn->table('code_sequences')->where('scope_key', $receiptSeqKey)->delete();
            }
            $this->cleanupSandbox($sb);
        }
    }

    public function test_rc10_concurrent_submission_token_consume_allows_exactly_one(): void
    {
        $sb = $this->createSandbox('R10');
        $conn = $this->connA();
        $token = Str::random(40);
        $sb['extra_tokens'][] = $token;

        try {
            $conn->table('submission_tokens')->insert([
                'token' => $token,
                'account_id' => $sb['admin_id'],
                'consumed_at' => null,
                'expires_at' => now()->addMinutes(10),
                'created_at' => now(),
            ]);

            $results = $this->runParallelWorkers([
                ['action' => 'rc10_consume_token', 'auth_account_id' => $sb['admin_id'], 'token' => $token],
                ['action' => 'rc10_consume_token', 'auth_account_id' => $sb['admin_id'], 'token' => $token],
            ]);

            $this->assertNoDeadlock($results, 'RC-10 submission token');
            $this->assertTrue($results[0]['ok'] && $results[1]['ok']);
            $consumedCount = (int) $results[0]['result']['consumed'] + (int) $results[1]['result']['consumed'];
            $this->assertSame(1, $consumedCount, 'Token chỉ được tiêu thụ thành công đúng 1 lần khi 2 tiến trình gửi song song.');
        } finally {
            $this->cleanupSandbox($sb);
        }
    }

    public function test_rc11_db_unique_constraints_and_concurrent_uom_find_or_create(): void
    {
        $sb = $this->createSandbox('R11');
        $conn = $this->connA();

        try {
            // 1. Concurrent UomRepository::findOrCreateByName() -> single row, zero crash
            $uomName = 'UomRace-'.$sb['tag'];
            $uomResults = $this->runParallelWorkers([
                ['action' => 'rc11_uom_find_or_create', 'name' => $uomName],
                ['action' => 'rc11_uom_find_or_create', 'name' => $uomName],
            ]);
            foreach ($uomResults as $res) {
                if (! empty($res['result']['id'])) {
                    $sb['extra_uom_ids'][] = (int) $res['result']['id'];
                }
            }
            $this->assertNoDeadlock($uomResults, 'RC-11 UOM findOrCreate');
            $this->assertTrue($uomResults[0]['ok'] && $uomResults[1]['ok'], json_encode($uomResults));
            $this->assertSame($uomResults[0]['result']['id'], $uomResults[1]['result']['id']);

            // 2. Duplicate putaway_rule on (warehouse_id, product_id) rejected by uq_putaway_rules_wh_product
            $conn->table('putaway_rules')->insert([
                'warehouse_id' => $sb['warehouse_id'],
                'product_id' => $sb['product_id'],
                'category_id' => null,
                'location_id' => $sb['loc_a'],
                'status' => 1,
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $dupPutawayBlocked = false;
            try {
                $conn->table('putaway_rules')->insert([
                    'warehouse_id' => $sb['warehouse_id'],
                    'product_id' => $sb['product_id'],
                    'category_id' => null,
                    'location_id' => $sb['loc_b'],
                    'status' => 1,
                    'lock_version' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (QueryException) {
                $dupPutawayBlocked = true;
            }
            $this->assertTrue($dupPutawayBlocked, 'uq_putaway_rules_wh_product phải chặn bản ghi trùng trên SQL Server.');

            // 3. Duplicate department named 'Kho' rejected by uq_departments_reserved_kho
            $dupKhoBlocked = false;
            try {
                $conn->table('departments')->insert([
                    'code' => 'KHO'.$sb['tag'],
                    'name' => 'Kho',
                    'status' => 1,
                    'lock_version' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (QueryException) {
                $dupKhoBlocked = true;
            }
            $this->assertTrue($dupKhoBlocked, 'uq_departments_reserved_kho phải chặn tạo bộ phận Kho thứ hai.');
        } finally {
            $this->cleanupSandbox($sb);
        }
    }

    public function test_rc12_and_rc27_concurrent_role_defaults_and_permission_overrides_no_deadlock_no_cache_crash(): void
    {
        $sb = $this->createSandbox('R12');
        $conn = $this->connA();

        try {
            $deptId = $conn->table('departments')->insertGetId([
                'code' => 'D12'.$sb['tag'],
                'name' => 'Dept12 '.$sb['tag'],
                'status' => 1,
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $sb['extra_department_ids'][] = $deptId;

            $empId = $conn->table('employees')->insertGetId([
                'code' => 'E12'.$sb['tag'],
                'name' => 'Emp12 '.$sb['tag'],
                'unique_name' => 'Emp12 '.$sb['tag'].' E12'.$sb['tag'],
                'department_id' => $deptId,
                'status' => 1,
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $sb['extra_employee_ids'][] = $empId;

            $accId = $conn->table('accounts')->insertGetId([
                'employee_id' => $empId,
                'username' => 'u12_'.strtolower($sb['tag']),
                'password' => bcrypt('password123'),
                'status' => 1,
                'is_protected' => 0,
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $sb['extra_account_ids'][] = $accId;

            $staffRoleId = (int) $conn->table('roles')->where('name', 'Nhân viên')->value('id');
            $conn->table('model_has_roles')->insert([
                'role_id' => $staffRoleId,
                'model_type' => Account::class,
                'model_id' => $accId,
            ]);

            // Part A (RC-12): 2 parallel RoleDefaultService::save() with disjoint/overlapping permissions -> 0 deadlocks, >=1 permission preserved
            $roleResults = $this->runParallelWorkers([
                [
                    'action' => 'rc12_role_default_save',
                    'auth_account_id' => $sb['admin_id'],
                    'actor_id' => $sb['admin_id'],
                    'role_name' => 'Nhân viên',
                    'department_id' => $deptId,
                    'permissions' => ['inventory.view', 'receipt.view', 'issue.view'],
                ],
                [
                    'action' => 'rc12_role_default_save',
                    'auth_account_id' => $sb['admin_id'],
                    'actor_id' => $sb['admin_id'],
                    'role_name' => 'Nhân viên',
                    'department_id' => $deptId,
                    'permissions' => ['inventory.view', 'stocktake.view', 'product.view'],
                ],
            ]);

            $this->assertNoDeadlock($roleResults, 'RC-12 role defaults');
            $this->assertTrue($roleResults[0]['ok'] && $roleResults[1]['ok'], 'Cả 2 lượt cập nhật quyền mặc định phải thành công: '.json_encode($roleResults));

            $finalCount = $conn->table('role_department_permissions')
                ->where('role_id', $staffRoleId)
                ->where('department_id', $deptId)
                ->count();
            $this->assertSame(3, $finalCount, 'Không được xảy ra write-skew làm rỗng hoặc trộn hỏng tập quyền.');

            // Part B (RC-12 + RC-27): Cold Spatie cache + 2 parallel PermissionOverrideService::apply() -> 0 cache_key_primary crashes, 0 deadlocks
            $overrideResults = $this->runParallelWorkers([
                [
                    'action' => 'rc12_rc27_override_apply',
                    'auth_account_id' => $sb['admin_id'],
                    'actor_id' => $sb['admin_id'],
                    'target_id' => $accId,
                    'forget_cache' => true,
                    'overrides' => ['receipt.create' => 'allow', 'issue.create' => 'deny'],
                ],
                [
                    'action' => 'rc12_rc27_override_apply',
                    'auth_account_id' => $sb['admin_id'],
                    'actor_id' => $sb['admin_id'],
                    'target_id' => $accId,
                    'forget_cache' => true,
                    'overrides' => ['receipt.create' => 'deny', 'issue.create' => 'allow'],
                ],
            ]);

            $this->assertNoDeadlock($overrideResults, 'RC-12/RC-27 permission overrides');
            $this->assertTrue($overrideResults[0]['ok'] && $overrideResults[1]['ok'], 'Không được vỡ cache_key_primary hay deadlock: '.json_encode($overrideResults));
        } finally {
            $this->cleanupSandbox($sb);
        }
    }

    public function test_rc13_concurrent_stock_in_request_complete_same_new_product_code(): void
    {
        $sb = $this->createSandbox('R13');
        $conn = $this->connA();

        try {
            $newCode = 'NEW'.$sb['tag'];
            $uomName = 'Uom '.$sb['tag'];

            $makeReq = function (string $suffix) use ($conn, $sb, $newCode, $uomName): int {
                $reqId = $conn->table('stock_in_request')->insertGetId([
                    'warehouse_id' => $sb['warehouse_id'],
                    'code' => 'YCN'.$suffix.'-'.$sb['tag'],
                    'created_by' => $sb['admin_id'],
                    'status' => DocumentStatus::Draft->value,
                    'request_date' => now()->toDateString(),
                    'lock_version' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $conn->table('stock_in_request_detail')->insert([
                    'stock_in_request_id' => $reqId,
                    'received_date' => now()->toDateString(),
                    'new_product_code' => $newCode,
                    'product_name' => 'Vật tư mới '.$sb['tag'],
                    'uom_name' => $uomName,
                    'quantity' => 5,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return $reqId;
            };

            $req1 = $makeReq('1');
            $req2 = $makeReq('2');
            $sb['extra_in_request_ids'] = [$req1, $req2];

            $results = $this->runParallelWorkers([
                ['action' => 'rc13_in_request_complete', 'auth_account_id' => $sb['admin_id'], 'request_id' => $req1],
                ['action' => 'rc13_in_request_complete', 'auth_account_id' => $sb['admin_id'], 'request_id' => $req2],
            ]);

            $createdProdId = $conn->table('products')->where('code', $newCode)->value('id');
            if ($createdProdId) {
                $sb['extra_product_ids'][] = (int) $createdProdId;
            }
            $createdUomId = $conn->table('uoms')->where('name', $uomName)->value('id');
            if ($createdUomId) {
                $sb['extra_uom_ids'][] = (int) $createdUomId;
            }

            $this->assertNoDeadlock($results, 'RC-13 StockInRequest complete');

            $okCount = count(array_filter($results, fn ($r) => $r['ok']));
            $this->assertSame(1, $okCount, 'Chỉ đúng 1 phiếu hoàn thành tạo vật tư mới: '.json_encode($results));

            $failed = $results[0]['ok'] ? $results[1] : $results[0];
            $this->assertSame(\DomainException::class, $failed['class'], 'Phiếu thứ 2 phải ném DomainException (không được HTTP 500 QueryException): '.json_encode($failed));
        } finally {
            $this->cleanupSandbox($sb);
        }
    }

    public function test_rc14_empty_area_overlap_start_snapshot_counter_inheritance_and_concurrent_freeze(): void
    {
        $sb = $this->createSandbox('R14');
        $conn = $this->connA();

        try {
            // Part A: 2 parallel Stocktake::create() on SAME EMPTY ByArea location -> only 1 succeeds
            $createResults = $this->runParallelWorkers([
                [
                    'action' => 'rc14_check_create',
                    'auth_account_id' => $sb['admin_id'],
                    'header' => [
                        'warehouse_id' => $sb['warehouse_id'],
                        'code' => 'KK1-'.$sb['tag'],
                        'check_scope' => InventoryCheckScope::ByArea->value,
                        'check_type' => 1,
                        'check_date' => now()->toDateString(),
                    ],
                    'location_ids' => [$sb['loc_a']],
                ],
                [
                    'action' => 'rc14_check_create',
                    'auth_account_id' => $sb['admin_id'],
                    'header' => [
                        'warehouse_id' => $sb['warehouse_id'],
                        'code' => 'KK2-'.$sb['tag'],
                        'check_scope' => InventoryCheckScope::ByArea->value,
                        'check_type' => 1,
                        'check_date' => now()->toDateString(),
                    ],
                    'location_ids' => [$sb['loc_a']],
                ],
            ]);

            $this->assertNoDeadlock($createResults, 'RC-14 empty area overlap');
            $okCount = count(array_filter($createResults, fn ($r) => $r['ok']));
            $this->assertSame(1, $okCount, '2 phiếu kiểm kê đồng thời trên khu vực trống phải chặn chồng lấn: '.json_encode($createResults));

            $winner = $createResults[0]['ok'] ? $createResults[0]['result'] : $createResults[1]['result'];
            $checkId = (int) $winner['check_id'];

            // Part B: start() refreshes snapshot when new stock arrives AND inherits counter assignment (0 unassigned)
            $lot1 = $conn->table('lots')->insertGetId([
                'product_id' => $sb['product_id'],
                'lot_code' => 'LO1',
                'lot_number' => 1,
                'status' => LotSerialStatus::InStock->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $lot2 = $conn->table('lots')->insertGetId([
                'product_id' => $sb['product_id'],
                'lot_code' => 'LO2',
                'lot_number' => 2,
                'status' => LotSerialStatus::InStock->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $conn->table('stocks')->insert([
                [
                    'warehouse_id' => $sb['warehouse_id'],
                    'product_id' => $sb['product_id'],
                    'lot_id' => $lot1,
                    'current_location_id' => $sb['loc_a'],
                    'quantity' => 5,
                    'reserved_qty' => 0,
                    'status' => LotSerialStatus::InStock->value,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'warehouse_id' => $sb['warehouse_id'],
                    'product_id' => $sb['product_id'],
                    'lot_id' => $lot2,
                    'current_location_id' => $sb['loc_a'],
                    'quantity' => 8,
                    'reserved_qty' => 0,
                    'status' => LotSerialStatus::InStock->value,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
            $conn->table('inventory_check_detail')->insert([
                'inventory_check_id' => $checkId,
                'product_id' => $sb['product_id'],
                'lot_id' => $lot1,
                'system_location_id' => $sb['loc_a'],
                'uom_id' => $sb['uom_id'],
                'assignment_id' => $sb['employee_id'],
                'system_qty' => 5,
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $startRes = $this->runSingleWorker([
                'action' => 'rc02_stocktake_start',
                'auth_account_id' => $sb['admin_id'],
                'check_id' => $checkId,
            ]);
            $this->assertTrue($startRes['ok'], 'Start phải thành công: '.json_encode($startRes));
            $this->assertSame(2, $conn->table('inventory_check_detail')->where('inventory_check_id', $checkId)->count());
            $this->assertSame(0, $conn->table('inventory_check_detail')->where('inventory_check_id', $checkId)->whereNull('assignment_id')->count(), 'Dòng mới sinh lúc start() phải kế thừa người kiểm, không được bỏ trống assignment_id.');

            // Part C: Unfreeze the start freeze, then race 2 parallel InventoryFreezeService::freeze() on the InProgress check -> exactly 1 active freeze row
            $conn->table('inventory_freeze')->where('check_id', $checkId)->update(['unfrozen_at' => now()]);
            $freezeResults = $this->runParallelWorkers([
                ['action' => 'rc14_freeze', 'auth_account_id' => $sb['admin_id'], 'check_id' => $checkId, 'scope' => InventoryCheckScope::ByArea->value, 'location_ids' => [$sb['loc_a']]],
                ['action' => 'rc14_freeze', 'auth_account_id' => $sb['admin_id'], 'check_id' => $checkId, 'scope' => InventoryCheckScope::ByArea->value, 'location_ids' => [$sb['loc_a']]],
            ]);
            $this->assertNoDeadlock($freezeResults, 'RC-14 concurrent freeze');
            $this->assertSame(1, count(array_filter($freezeResults, fn ($r) => $r['ok'])), 'Chỉ đúng 1 worker tạo được bản ghi đóng băng: '.json_encode($freezeResults));
            $this->assertSame(1, $conn->table('inventory_freeze')->where('check_id', $checkId)->whereNull('unfrozen_at')->count());
        } finally {
            $this->cleanupSandbox($sb);
        }
    }

    public function test_rc15_concurrent_variant_creation_keeps_exactly_one_active_variant(): void
    {
        $sb = $this->createSandbox('R15');
        $conn = $this->connA();

        try {
            $parentCode = 'P'.$sb['tag'];

            $results = $this->runParallelWorkers([
                [
                    'action' => 'rc15_create_variant',
                    'auth_account_id' => $sb['admin_id'],
                    'data' => [
                        'parent_code' => $parentCode,
                        'name' => 'Variant A '.$sb['tag'],
                        'status' => 1,
                    ],
                ],
                [
                    'action' => 'rc15_create_variant',
                    'auth_account_id' => $sb['admin_id'],
                    'data' => [
                        'parent_code' => $parentCode,
                        'name' => 'Variant B '.$sb['tag'],
                        'status' => 1,
                    ],
                ],
            ]);

            $this->assertNoDeadlock($results, 'RC-15 createVariant');
            $this->assertTrue($results[0]['ok'] && $results[1]['ok'], 'Cả 2 biến thể phải sinh mã khác nhau và thành công: '.json_encode($results));
            $this->assertNotSame($results[0]['result']['code'], $results[1]['result']['code']);

            $activeFamily = $conn->table('products')
                ->where(function ($q) use ($sb, $parentCode) {
                    $q->where('id', $sb['product_id'])
                        ->orWhere('code', 'like', $parentCode.'.%');
                })
                ->where('status', ActiveStatus::Active->value)
                ->count();

            $this->assertSame(1, $activeFamily, 'Phải còn đúng 1 biến thể Active sau khi 2 biến thể tạo song song (không được 0).');
        } finally {
            $this->cleanupSandbox($sb);
        }
    }

    public function test_rc16_stock_decrease_to_zero_then_increase_reactivates_lot_status(): void
    {
        $sb = $this->createSandbox('R16');
        $conn = $this->connA();

        try {
            $lotId = $conn->table('lots')->insertGetId([
                'product_id' => $sb['product_id'],
                'lot_code' => 'LO1',
                'lot_number' => 1,
                'status' => LotSerialStatus::InStock->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $conn->table('stocks')->insert([
                'warehouse_id' => $sb['warehouse_id'],
                'product_id' => $sb['product_id'],
                'lot_id' => $lotId,
                'current_location_id' => $sb['loc_a'],
                'quantity' => 10,
                'reserved_qty' => 0,
                'status' => LotSerialStatus::InStock->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $res = $this->runSingleWorker([
                'action' => 'rc16_decrease_then_increase',
                'auth_account_id' => $sb['admin_id'],
                'lot_id' => $lotId,
                'decrease_params' => [
                    'warehouse_id' => $sb['warehouse_id'],
                    'product_id' => $sb['product_id'],
                    'location_id' => $sb['loc_a'],
                    'lot_id' => $lotId,
                    'serial_id' => null,
                    'quantity' => 10,
                    'transaction_type' => StockService::TYPE_ISSUE,
                    'reference_id' => 999991,
                    'reference_type' => 'stock_issue',
                    'reference_code' => 'PX-R16-'.$sb['tag'],
                ],
                'increase_params' => [
                    'warehouse_id' => $sb['warehouse_id'],
                    'product_id' => $sb['product_id'],
                    'location_id' => $sb['loc_a'],
                    'lot_id' => $lotId,
                    'serial_id' => null,
                    'quantity' => 7,
                    'transaction_type' => StockService::TYPE_RECEIPT,
                    'reference_id' => 999992,
                    'reference_type' => 'stock_receipt',
                    'reference_code' => 'NK-R16-'.$sb['tag'],
                ],
            ]);

            $this->assertTrue($res['ok'], json_encode($res));
            $this->assertSame(LotSerialStatus::Consumed->value, $res['result']['lot_status_after_decrease']);
            $this->assertSame(LotSerialStatus::InStock->value, $res['result']['lot_status_after_increase'], 'Lô phải được khôi phục về InStock sau khi nhập/tăng tồn trở lại.');
        } finally {
            $this->cleanupSandbox($sb);
        }
    }

    public function test_rc18_and_rc19_master_lock_version_conflict_and_adjustment_override_version_bump(): void
    {
        $sb = $this->createSandbox('R18');
        $conn = $this->connA();

        try {
            $deptId = (int) $conn->table('employees')->where('id', $sb['employee_id'])->value('department_id');

            // RC-18: 2 parallel EmployeeService::update() with same expected_version = 1 -> only 1 succeeds!
            $empResults = $this->runParallelWorkers([
                [
                    'action' => 'rc18_employee_update',
                    'auth_account_id' => $sb['admin_id'],
                    'employee_id' => $sb['employee_id'],
                    'expected_version' => 1,
                    'data' => ['name' => 'Updated A '.$sb['tag'], 'department_id' => $deptId, 'status' => 1],
                ],
                [
                    'action' => 'rc18_employee_update',
                    'auth_account_id' => $sb['admin_id'],
                    'employee_id' => $sb['employee_id'],
                    'expected_version' => 1,
                    'data' => ['name' => 'Updated B '.$sb['tag'], 'department_id' => $deptId, 'status' => 1],
                ],
            ]);

            $this->assertNoDeadlock($empResults, 'RC-18 master optimistic lock');
            $okCount = count(array_filter($empResults, fn ($r) => $r['ok']));
            $this->assertSame(1, $okCount, 'Chỉ đúng 1 lần cập nhật với lock_version=1 được chấp nhận: '.json_encode($empResults));
            $this->assertSame(2, (int) $conn->table('employees')->where('id', $sb['employee_id'])->value('lock_version'));

            // RC-19: StockAdjustmentService::create() actual_qty override increments inventory_check_detail.lock_version
            $lotId = $conn->table('lots')->insertGetId([
                'product_id' => $sb['product_id'],
                'lot_code' => 'LO1',
                'lot_number' => 1,
                'status' => LotSerialStatus::InStock->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $checkId = $conn->table('inventory_check')->insertGetId([
                'warehouse_id' => $sb['warehouse_id'],
                'code' => 'KK19-'.$sb['tag'],
                'check_scope' => InventoryCheckScope::EntireWarehouse->value,
                'check_type' => 1,
                'created_by' => $sb['admin_id'],
                'status' => InventoryCheckStatus::Adjusting->value,
                'check_date' => now()->toDateString(),
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $detailId = $conn->table('inventory_check_detail')->insertGetId([
                'inventory_check_id' => $checkId,
                'product_id' => $sb['product_id'],
                'lot_id' => $lotId,
                'system_location_id' => $sb['loc_a'],
                'uom_id' => $sb['uom_id'],
                'system_qty' => 10,
                'actual_qty' => 8,
                'lock_version' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $adjRes = $this->runSingleWorker([
                'action' => 'rc19_adjustment_override',
                'auth_account_id' => $sb['admin_id'],
                'check_id' => $checkId,
                'header' => ['adjustment_date' => now()->toDateString(), 'note' => 'RC-19 override'],
                'detail_ids' => [$detailId],
                'actual_qty' => [$detailId => 7],
            ]);

            $this->assertTrue($adjRes['ok'], 'Tạo phiếu điều chỉnh override phải thành công: '.json_encode($adjRes));
            $this->assertSame(2, (int) $conn->table('inventory_check_detail')->where('id', $detailId)->value('lock_version'), 'applyActualOverrides() phải tăng lock_version trên inventory_check_detail.');
        } finally {
            $this->cleanupSandbox($sb);
        }
    }
}
