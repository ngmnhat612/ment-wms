<?php

namespace App\Repositories\Eloquent;

use App\Models\ActivityLog;
use App\Models\Master\Account;
use App\Repositories\Contracts\ActivityLogRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ActivityLogRepository implements ActivityLogRepositoryInterface
{
    public const FAILED_EVENTS = ['login_failed', 'lockout'];

    public function paginate(array $f, int $perPage = 20): LengthAwarePaginator
    {
        $like = fn (string $v) => '%' . addcslashes($v, '%_\\') . '%';

        return ActivityLog::query()
            ->with('causer.employee')
            // So sánh theo khoảng thời gian (không dùng whereDate) để tận dụng index.
            ->when($f['date_from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', Carbon::parse($v)->startOfDay()))
            ->when($f['date_to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', Carbon::parse($v)->addDay()->startOfDay()))
            ->when($f['causer_id'] ?? null, fn ($q, $v) => $q
                ->where('causer_type', (new Account)->getMorphClass())
                ->where('causer_id', $v))
            ->when($f['log_name'] ?? null, fn ($q, $v) => $q->where('log_name', $v))
            ->when($f['event'] ?? null, fn ($q, $v) => $q->where('event', $v))
            ->when($f['subject_type'] ?? null, fn ($q, $v) => $q->where('subject_type', $v))
            ->when($f['subject_code'] ?? null, fn ($q, $v) => $q->where('properties->subject_code', 'like', $like($v)))
            ->when($f['result'] ?? null, fn ($q, $v) => $v === 'failed'
                ? $q->whereIn('event', self::FAILED_EVENTS)
                : $q->where(fn ($w) => $w->whereNull('event')->orWhereNotIn('event', self::FAILED_EVENTS)))
            ->when($f['search'] ?? null, fn ($q, $v) => $q->where('description', 'like', $like($v)))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function find(int $id): ActivityLog
    {
        return ActivityLog::query()->with('causer.employee')->findOrFail($id);
    }

    public function distinctValues(string $column): Collection
    {
        return ActivityLog::query()->whereNotNull($column)->distinct()->orderBy($column)->pluck($column);
    }
}
