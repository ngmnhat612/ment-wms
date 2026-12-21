<?php

namespace App\Policies\StockRequest;

use App\Models\Master\Account;
use App\Models\StockRequest\StockInRequest;

class StockInRequestPolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('stock_request.view');
    }

    public function view(Account $account, StockInRequest $stockInRequest): bool
    {
        return $account->can('stock_request.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('stock_request.create');
    }

    public function complete(Account $account, StockInRequest $stockInRequest): bool
    {
        return $account->can('stock_request.complete');
    }

    public function delete(Account $account, StockInRequest $stockInRequest): bool
    {
        return $account->can('stock_request.delete');
    }

    public function update(Account $account, StockInRequest $stockInRequest): bool
    {
        return $account->can('stock_request.edit');
    }

    public function cancel(Account $account, StockInRequest $stockInRequest): bool
    {
        return $account->can('stock_request.cancel');
    }
}