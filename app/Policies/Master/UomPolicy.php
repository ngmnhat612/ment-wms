<?php

namespace App\Policies\Master;

use App\Models\Master\Account;
use App\Models\Master\Uom;

class UomPolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('uom.view');
    }

    public function view(Account $account, Uom $uom): bool
    {
        return $account->can('uom.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('uom.create');
    }

    public function update(Account $account, Uom $uom): bool
    {
        return $account->can('uom.edit');
    }

    public function delete(Account $account, Uom $uom): bool
    {
        return $account->can('uom.delete');
    }
}
