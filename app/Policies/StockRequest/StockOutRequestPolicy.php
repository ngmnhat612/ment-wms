<?php

namespace App\Policies\StockRequest;

use App\Models\Master\Account;
use App\Models\StockRequest\StockOutRequest;

class StockOutRequestPolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('stock_request.view');
    }

    public function view(Account $account, StockOutRequest $stockOutRequest): bool
    {
        return $account->can('stock_request.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('stock_request.create');
    }

    public function complete(Account $account, StockOutRequest $stockOutRequest): bool
    {
        return $account->can('stock_request.complete');
    }

    public function delete(Account $account, StockOutRequest $stockOutRequest): bool
    {
        return $account->can('stock_request.delete');
    }

    public function update(Account $account, StockOutRequest $stockOutRequest): bool
    {
        return $account->can('stock_request.edit');
    }

    public function cancel(Account $account, StockOutRequest $stockOutRequest): bool
    {
        return $account->can('stock_request.cancel');
    }
}