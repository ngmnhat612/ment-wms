<?php

namespace App\Policies\Master;

use App\Models\Master\Account;
use App\Models\Master\Location;

class LocationPolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('location.view');
    }

    public function view(Account $account, Location $location): bool
    {
        return $account->can('location.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('location.create');
    }

    public function update(Account $account, Location $location): bool
    {
        return $account->can('location.edit');
    }

    public function delete(Account $account, Location $location): bool
    {
        return $account->can('location.delete');
    }
}
