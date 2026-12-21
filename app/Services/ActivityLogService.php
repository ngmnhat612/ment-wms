<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Master\Account;
use App\Repositories\Contracts\ActivityLogRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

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

    /** Dữ liệu cho các ô lọc; gồm cả tài khoản đã bị xóa nhưng còn nhật ký. */
    public function filterOptions(): array
    {
        $accounts = Account::query()->with('employee')->orderBy('username')->get()
            ->mapWithKeys(fn (Account $a) => [$a->id => ($a->employee?->name ?? $a->username) . " ({$a->username})"]);

        foreach ($this->repository->distinctValues('causer_id') as $id) {
            if (! $accounts->has($id)) {
                $accounts[$id] = "Tài khoản đã xóa #{$id}";
            }
        }

        return [
            'accounts'     => $accounts,
            'logNames'     => $this->repository->distinctValues('log_name'),
            'events'       => $this->repository->distinctValues('event'),
            'subjectTypes' => $this->repository->distinctValues('subject_type'),
        ];
    }
}
