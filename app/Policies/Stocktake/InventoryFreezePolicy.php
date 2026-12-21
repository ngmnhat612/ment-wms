<?php

namespace App\Policies\Stocktake;

use App\Models\Master\Account;
use App\Models\Stocktake\InventoryFreeze;

class InventoryFreezePolicy
{
    public function view(Account $account, InventoryFreeze $freeze): bool
    {
        return $account->can('stocktake.view');
    }

    public function manage(Account $account, InventoryFreeze $freeze): bool
    {
        return $account->can('stocktake.manage');
    }
}
