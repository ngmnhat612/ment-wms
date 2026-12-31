<?php

namespace App\Services\Concurrency;

use Illuminate\Support\Facades\DB;

/**
 * Atomic sequence allocation backed by `code_sequences`.
 * Uses SQL Server `MERGE ... WITH (HOLDLOCK)` + row `lockForUpdate()` so
 * concurrent callers on the same scope never collide on duplicate codes.
 */
class SequenceGenerator
{
    public function next(string $scopeKey, callable $computeExistingMax): int
    {
        return DB::transaction(function () use ($scopeKey, $computeExistingMax): int {
            $now = now();
            $driver = DB::getDriverName();

            if ($driver === 'sqlsrv') {
                DB::statement(
                    'MERGE [code_sequences] WITH (HOLDLOCK) AS [target]
                     USING (SELECT ? AS [scope_key]) AS [src]
                     ON [target].[scope_key] = [src].[scope_key]
                     WHEN NOT MATCHED THEN
                         INSERT ([scope_key], [last_value], [updated_at])
                         VALUES ([src].[scope_key], 0, ?);',
                    [$scopeKey, $now]
                );
            } elseif ($driver === 'sqlite') {
                DB::statement(
                    'INSERT OR IGNORE INTO code_sequences (scope_key, last_value, updated_at) VALUES (?, 0, ?)',
                    [$scopeKey, $now]
                );
            } else {
                DB::table('code_sequences')->insertOrIgnore([
                    'scope_key' => $scopeKey,
                    'last_value' => 0,
                    'updated_at' => $now,
                ]);
            }

            $row = DB::table('code_sequences')
                ->where('scope_key', $scopeKey)
                ->lockForUpdate()
                ->first();

            $storedMax = (int) ($row?->last_value ?? 0);
            $existingMax = (int) $computeExistingMax();
            $next = max($storedMax, $existingMax) + 1;

            DB::table('code_sequences')
                ->where('scope_key', $scopeKey)
                ->update([
                    'last_value' => $next,
                    'updated_at' => $now,
                ]);

            return $next;
        }, 5);
    }

    public function sync(string $scopeKey, callable $computeExistingMax): void
    {
        DB::transaction(function () use ($scopeKey, $computeExistingMax): void {
            $row = DB::table('code_sequences')
                ->where('scope_key', $scopeKey)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                return;
            }

            DB::table('code_sequences')
                ->where('scope_key', $scopeKey)
                ->update([
                    'last_value' => (int) $computeExistingMax(),
                    'updated_at' => now(),
                ]);
        }, 5);
    }
}
