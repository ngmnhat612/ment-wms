<?php

namespace App\Policies\Master;

use App\Models\Master\Account;
use App\Models\Master\WarehouseEmployee;

class WarehouseEmployeePolicy
{
    public function create(Account $account): bool
    {
        return $account->can('warehouse.edit');
    }

    public function update(Account $account, WarehouseEmployee $warehouseEmployee): bool
    {
        return $account->can('warehouse.edit');
    }

    public function delete(Account $account, WarehouseEmployee $warehouseEmployee): bool
    {
        return $account->can('warehouse.edit');
    }
}
