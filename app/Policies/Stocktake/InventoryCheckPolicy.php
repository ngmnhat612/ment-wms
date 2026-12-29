<?php

namespace App\Policies\Stocktake;

use App\Models\Master\Account;
use App\Models\Stocktake\InventoryCheck;
use App\Rules\ReservedWarehouseDepartmentName;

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

    public function print(Account $account, InventoryCheck $inventoryCheck): bool
    {
        return $this->view($account, $inventoryCheck)
            && ($account->hasRole('Admin') || $account->isInDepartmentNamed(ReservedWarehouseDepartmentName::NAME));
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

    public function recordCount(Account $account, InventoryCheck $inventoryCheck): bool
    {
        if ($account->can('stocktake.manage')) {
            return true;
        }

        if (! $account->can('stocktake.edit')) {
            return false;
        }

        $employeeId = $account->employee_id;

        return $employeeId !== null
            && $inventoryCheck->details()->where('assignment_id', $employeeId)->exists();
    }

    public function cancel(Account $account, InventoryCheck $inventoryCheck): bool
    {
        return $account->can('stocktake.cancel');
    }
}
