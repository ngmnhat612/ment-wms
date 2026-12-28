<?php

namespace App\Services\Concerns;

use App\Exceptions\DocumentConflictException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Hỗ trợ kiểm soát tranh chấp (khóa bi quan + khóa lạc quan lock_version + retry deadlock)
 * dùng chung cho 6 loại phiếu kho.
 */
trait HandlesDocumentConcurrency
{
    /**
     * Chạy transaction với retry tự động khi gặp deadlock (tối đa 3 lần).
     *
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    protected function runInTransaction(callable $callback, int $attempts = 3): mixed
    {
        return DB::transaction($callback, $attempts);
    }

    /**
     * Kiểm tra phiên bản lock_version trên bản ghi vừa đọc bằng lockForUpdate().
     * Thiếu phiên bản (null) hoặc lệch phiên bản đều từ chối.
     */
    protected function assertLockVersion(?Model $locked, ?int $expectedVersion, ?string $message = null): void
    {
        if (! $locked) {
            throw new DocumentConflictException($message ?? DocumentConflictException::DEFAULT_MESSAGE);
        }

        if ($expectedVersion === null || (int) ($locked->lock_version ?? 1) !== $expectedVersion) {
            throw new DocumentConflictException($message ?? DocumentConflictException::DEFAULT_MESSAGE);
        }
    }

    /**
     * Phiên bản kế tiếp sau khi thay đổi phiếu hoặc chi tiết của phiếu.
     */
    protected function nextLockVersion(Model $locked): int
    {
        return ((int) ($locked->lock_version ?? 1)) + 1;
    }

    /**
     * Kiểm tra lại Policy trên bản ghi mới khóa từ DB (tránh dùng model nạp trước transaction).
     */
    protected function authorizeLocked(string $ability, Model $locked, bool $enforcePolicy): void
    {
        if ($enforcePolicy && Auth::check()) {
            Gate::authorize($ability, $locked);
        }
    }
}
