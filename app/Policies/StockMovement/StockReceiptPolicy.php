<?php

namespace App\Policies\StockMovement;

use App\Enums\DocumentStatus;
use App\Models\Master\Account;
use App\Models\StockMovement\StockReceipt;
use App\Rules\ReservedWarehouseDepartmentName;

class StockReceiptPolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('receipt.view');
    }

    public function view(Account $account, StockReceipt $stockReceipt): bool
    {
        return $account->can('receipt.view');
    }

    public function print(Account $account, StockReceipt $stockReceipt): bool
    {
        return $this->view($account, $stockReceipt)
            && ($account->hasRole('Admin') || $account->isInDepartmentNamed(ReservedWarehouseDepartmentName::NAME));
    }

    public function create(Account $account): bool
    {
        return $account->can('receipt.create');
    }

    public function approve(Account $account, StockReceipt $stockReceipt): bool
    {
        return $account->can('receipt.approve');
    }

    public function update(Account $account, StockReceipt $stockReceipt): bool
    {
        return $account->can('receipt.edit') && ($stockReceipt->status === DocumentStatus::Draft || $account->can('receipt.approve'));
    }

    public function cancel(Account $account, StockReceipt $stockReceipt): bool
    {
        return $account->can('receipt.cancel') && ($stockReceipt->status === DocumentStatus::Draft || $account->can('receipt.approve'));
    }
}
