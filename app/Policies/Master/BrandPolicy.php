<?php

namespace App\Policies\Master;

use App\Models\Master\Account;
use App\Models\Master\Brand;

class BrandPolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('brand.view');
    }

    public function view(Account $account, Brand $brand): bool
    {
        return $account->can('brand.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('brand.create');
    }

    public function update(Account $account, Brand $brand): bool
    {
        return $account->can('brand.edit');
    }

    public function delete(Account $account, Brand $brand): bool
    {
        return $account->can('brand.delete');
    }
}
