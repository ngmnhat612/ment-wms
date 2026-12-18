<?php

namespace App\Services;

use App\Models\Master\Account;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

class ActivityLogService
{
    public function paginate(array $f, int $perPage = 20): LengthAwarePaginator
    {
        return Activity::query()
            ->with('causer.employee')
            ->when($f['date_from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($f['date_to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when($f['causer_id'] ?? null, fn ($q, $v) => $q
                ->where('causer_type', (new Account)->getMorphClass())
                ->where('causer_id', $v))
            ->when($f['event'] ?? null, fn ($q, $v) => $q->where('event', $v))
            ->when($f['subject_type'] ?? null, fn ($q, $v) => $q->where('subject_type', $v))
            ->when($f['search'] ?? null, fn ($q, $v) => $q
                ->where('description', 'like', '%' . addcslashes($v, '%_\\') . '%'))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function causers(): Collection
    {
        return Account::query()->with('employee')->orderBy('username')->get();
    }

    public function subjectTypes(): Collection
    {
        return Activity::query()->whereNotNull('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type');
    }

    public function events(): Collection
    {
        return Activity::query()->whereNotNull('event')->distinct()->orderBy('event')->pluck('event');
    }
}
