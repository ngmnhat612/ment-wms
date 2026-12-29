<?php

namespace App\Policies\Master;

use App\Models\Master\Account;
use App\Models\Master\Category;

class CategoryPolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('category.view');
    }

    public function view(Account $account, Category $category): bool
    {
        return $account->can('category.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('category.create');
    }

    public function update(Account $account, Category $category): bool
    {
        return $account->can('category.edit');
    }

    public function delete(Account $account, Category $category): bool
    {
        return $account->can('category.delete');
    }
}
