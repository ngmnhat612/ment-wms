<?php

namespace App\Policies\Master;

use App\Models\Master\Account;
use App\Models\Master\Employee;

class EmployeePolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('employee.view');
    }

    public function view(Account $account, Employee $employee): bool
    {
        return $account->can('employee.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('employee.create');
    }

    public function update(Account $account, Employee $employee): bool
    {
        return $account->can('employee.edit');
    }

    public function delete(Account $account, Employee $employee): bool
    {
        return $account->can('employee.delete');
    }
}
