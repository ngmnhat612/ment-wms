<?php

namespace App\Policies\Master;

use App\Models\Master\Account;
use App\Models\Master\Sn;

class SnPolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('project.view');
    }

    public function view(Account $account, Sn $sn): bool
    {
        return $account->can('project.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('project.create');
    }

    public function update(Account $account, Sn $sn): bool
    {
        return $account->can('project.edit');
    }

    public function delete(Account $account, Sn $sn): bool
    {
        return $account->can('project.delete');
    }
}
