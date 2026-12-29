<?php

namespace App\Services\Concerns;

use App\Exceptions\DocumentConflictException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

trait HandlesDocumentConcurrency
{
    protected function runInTransaction(callable $callback, int $attempts = 3): mixed
    {
        return DB::transaction($callback, $attempts);
    }

    protected function assertLockVersion(?Model $locked, ?int $expectedVersion, ?string $message = null): void
    {
        if (! $locked) {
            throw new DocumentConflictException($message ?? DocumentConflictException::DEFAULT_MESSAGE);
        }

        if ($expectedVersion === null || (int) ($locked->lock_version ?? 1) !== $expectedVersion) {
            throw new DocumentConflictException($message ?? DocumentConflictException::DEFAULT_MESSAGE);
        }
    }

    protected function nextLockVersion(Model $locked): int
    {
        return ((int) ($locked->lock_version ?? 1)) + 1;
    }

    protected function authorizeLocked(string $ability, Model $locked, bool $enforcePolicy): void
    {
        if ($enforcePolicy && Auth::check()) {
            Gate::authorize($ability, $locked);
        }
    }
}
