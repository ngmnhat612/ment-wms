<?php

namespace App\Policies\Master;

use App\Models\Master\Account;
use App\Models\Master\Warehouse;

class WarehousePolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('warehouse.view');
    }

    public function view(Account $account, Warehouse $warehouse): bool
    {
        return $account->can('warehouse.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('warehouse.create');
    }

    public function update(Account $account, Warehouse $warehouse): bool
    {
        return $account->can('warehouse.edit');
    }

    public function delete(Account $account, Warehouse $warehouse): bool
    {
        return $account->can('warehouse.delete');
    }
}
