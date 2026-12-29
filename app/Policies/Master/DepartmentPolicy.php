<?php

namespace App\Policies\Master;

use App\Models\Master\Account;
use App\Models\Master\Department;

class DepartmentPolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('department.view');
    }

    public function view(Account $account, Department $department): bool
    {
        return $account->can('department.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('department.create');
    }

    public function update(Account $account, Department $department): bool
    {
        return $account->can('department.edit');
    }

    public function delete(Account $account, Department $department): bool
    {
        return $account->can('department.delete');
    }
}
