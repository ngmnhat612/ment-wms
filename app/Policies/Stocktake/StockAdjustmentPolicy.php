<?php

namespace App\Policies\Stocktake;

use App\Models\Master\Account;
use App\Models\Stocktake\StockAdjustment;
use App\Enums\DocumentStatus;

class StockAdjustmentPolicy
{
    public function view(Account $account, StockAdjustment $adjustment): bool
    {
        return $account->can('adjustment.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('adjustment.create');
    }

    public function complete(Account $account, StockAdjustment $adjustment): bool
    {
        return $account->can('adjustment.complete');
    }

    public function cancel(Account $account, StockAdjustment $adjustment): bool
    {
        return $account->can('adjustment.cancel');
    }

    public function update(Account $account, StockAdjustment $adjustment): bool
    {
        return $account->can('adjustment.edit') && $adjustment->status === DocumentStatus::Draft;
    }
}
