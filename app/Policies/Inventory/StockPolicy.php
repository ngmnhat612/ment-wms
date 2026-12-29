<?php

namespace App\Policies\Inventory;

use App\Models\Master\Account;

class StockPolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('inventory.view');
    }

    public function update(Account $account): bool
    {
        return $account->can('inventory.relocate');
    }
}
