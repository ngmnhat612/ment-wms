<?php

namespace App\Policies\Stocktake;

use App\Models\Master\Account;
use App\Models\Stocktake\InventoryCheck;

class InventoryCheckPolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('stocktake.view');
    }

    public function view(Account $account, InventoryCheck $inventoryCheck): bool
    {
        return $account->can('stocktake.view');
    }

    public function export(Account $account, InventoryCheck $inventoryCheck): bool
    {
        return $account->can('stocktake.export');
    }

    public function create(Account $account): bool
    {
        return $account->can('stocktake.create');
    }

    public function update(Account $account, InventoryCheck $inventoryCheck): bool
    {
        return $account->can('stocktake.edit');
    }

    public function manage(Account $account, InventoryCheck $inventoryCheck): bool
    {
        return $account->can('stocktake.manage');
    }

    public function cancel(Account $account, InventoryCheck $inventoryCheck): bool
    {
        return $account->can('stocktake.cancel');
    }
}
