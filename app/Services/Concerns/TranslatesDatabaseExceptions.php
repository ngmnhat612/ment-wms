<?php

namespace App\Services\Concerns;

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

trait TranslatesDatabaseExceptions
{
    protected function isUniqueViolation(Throwable $e): bool
    {
        if ($e instanceof UniqueConstraintViolationException) {
            return true;
        }

        if (! $e instanceof QueryException) {
            return false;
        }

        $msg = strtolower($e->getMessage());
        $code = (string) ($e->errorInfo[1] ?? $e->getCode());

        return in_array($code, ['2627', '2601', '19'], true)
            || str_contains($msg, 'duplicate key')
            || str_contains($msg, 'unique constraint')
            || str_contains($msg, 'unique index');
    }

    protected function isForeignKeyViolation(Throwable $e): bool
    {
        if (! $e instanceof QueryException) {
            return false;
        }

        $msg = strtolower($e->getMessage());
        $code = (string) ($e->errorInfo[1] ?? $e->getCode());

        return $code === '547'
            || str_contains($msg, 'reference constraint')
            || str_contains($msg, 'foreign key constraint');
    }
}
