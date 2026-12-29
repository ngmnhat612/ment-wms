<?php

namespace App\Policies\Master;

use App\Models\Master\Account;
use App\Models\Master\Supplier;

class SupplierPolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('supplier.view');
    }

    public function view(Account $account, Supplier $supplier): bool
    {
        return $account->can('supplier.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('supplier.create');
    }

    public function update(Account $account, Supplier $supplier): bool
    {
        return $account->can('supplier.edit');
    }

    public function delete(Account $account, Supplier $supplier): bool
    {
        return $account->can('supplier.delete');
    }
}
