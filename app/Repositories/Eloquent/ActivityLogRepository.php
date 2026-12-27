<?php

namespace App\Repositories\Eloquent;

use App\Models\ActivityLog;
use App\Models\Master\Account;
use App\Repositories\Contracts\ActivityLogRepositoryInterface;
use App\Services\ActivityLogPresenter;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ActivityLogRepository implements ActivityLogRepositoryInterface
{
    public const FAILED_EVENTS = ['login_failed', 'lockout'];

    public function paginate(array $f, int $perPage = 20): LengthAwarePaginator
    {
        $like = fn (string $v) => '%' . addcslashes($v, '%_\\') . '%';

        $sortCol = ($f['sort'] ?? null) === 'created_at' ? 'created_at' : null;
        $sortDir = ($f['dir'] ?? null) === 'asc' ? 'asc' : 'desc';

        $query = ActivityLog::query()
            ->with('causer.employee')
            // So sánh theo khoảng thời gian (không dùng whereDate) để tận dụng index.
            ->when($f['date_from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', Carbon::parse($v)->startOfDay()))
            ->when($f['date_to'] ?? null, fn ($q, $v) => $q->where('created_at', '<', Carbon::parse($v)->addDay()->startOfDay()))
            ->when($f['causer_id'] ?? null, fn ($q, $v) => $q
                ->where('causer_type', (new Account)->getMorphClass())
                ->where('causer_id', $v))
            ->when($f['module'] ?? null, function ($q, $v) {
                $logNames = ActivityLogPresenter::moduleLogNames($v);
                if ($logNames) {
                    $q->whereIn('log_name', $logNames);
                }
            })
            ->when($f['event'] ?? null, function ($q, $v) {
                $events = ActivityLogPresenter::eventGroupEvents($v);
                if ($events) {
                    $q->whereIn('event', $events);
                } else {
                    $q->where('event', $v);
                }
            })
            ->when($f['search'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w
                ->where('description', 'like', $like($v))
                ->orWhere('properties->subject_code', 'like', $like($v))));

        if ($sortCol) {
            $query->orderBy($sortCol, $sortDir)->orderByDesc('id');
        } else {
            $query->orderByDesc('id');
        }

        return $query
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
