<?php

namespace App\Policies\Master;

use App\Models\Master\Account;
use App\Models\Master\Product;

class ProductPolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('product.view');
    }

    public function view(Account $account, Product $product): bool
    {
        return $account->can('product.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('product.create');
    }

    public function update(Account $account, Product $product): bool
    {
        return $account->can('product.edit');
    }

    public function delete(Account $account, Product $product): bool
    {
        return $account->can('product.delete');
    }
}
