<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Master\Account;
use App\Repositories\Contracts\ActivityLogRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class ActivityLogService
{
    public function __construct(private readonly ActivityLogRepositoryInterface $repository) {}

    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->repository->paginate($filters);
    }

    public function find(int $id): ActivityLog
    {
        return $this->repository->find($id);
    }

    public function filterOptions(): array
    {
        $accounts = Account::query()->with('employee')->orderBy('username')->get()
            ->mapWithKeys(fn (Account $a) => [$a->id => ($a->employee?->name ?? $a->username)." ({$a->username})"]);

        foreach ($this->repository->distinctValues('causer_id') as $id) {
            if (! $accounts->has($id)) {
                $accounts[$id] = "Tài khoản đã xóa #{$id}";
            }
        }

        return [
            'accounts' => $accounts,
            'modules' => ActivityLogPresenter::moduleOptions(),
            'eventGroups' => ActivityLogPresenter::eventGroupOptions(),
        ];
    }
}
