<?php

namespace App\Services\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;

trait RunsMasterTransaction
{
    protected function hasDatabase(): bool
    {
        $app = Facade::getFacadeApplication();

        return $app !== null && $app->bound('db');
    }

    protected function runMasterTransaction(callable $callback): mixed
    {
        if (! $this->hasDatabase()) {
            return $callback();
        }

        return DB::transaction($callback, 3);
    }

    protected function lockAndAssertVersion(Model $model, ?int $expectedVersion, string $conflictMessage): ?Model
    {
        if (! $this->hasDatabase() || ! $model->exists || ! $model->getKey()) {
            return null;
        }

        $locked = $model->newQuery()->whereKey($model->getKey())->lockForUpdate()->first();
        if (! $locked) {
            throw new \RuntimeException($conflictMessage);
        }

        if ($expectedVersion !== null && (int) ($locked->lock_version ?? 1) !== $expectedVersion) {
            throw new \RuntimeException($conflictMessage);
        }

        return $locked;
    }

    protected function bumpLockVersion(?Model $locked): void
    {
        if (! $locked || ! $this->hasDatabase()) {
            return;
        }

        DB::table($locked->getTable())
            ->where($locked->getKeyName(), $locked->getKey())
            ->update(['lock_version' => ((int) ($locked->lock_version ?? 1)) + 1]);
    }
}
