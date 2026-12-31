<?php

namespace App\Policies\Master;

use App\Models\Master\Account;

class AccountPolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('account.view');
    }

    public function view(Account $account, Account $target): bool
    {
        return $account->can('account.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('account.create');
    }

    public function update(Account $account, Account $target): bool
    {
        if (! $account->can('account.edit')) {
            return false;
        }

        if ($target->is_protected) {
            return false;
        }

        return $account->id !== $target->id;
    }

    public function delete(Account $account, Account $target): bool
    {
        if (! $account->can('account.delete')) {
            return false;
        }

        if ($account->id === $target->id) {
            return false;
        }

        if ($target->is_protected) {
            return false;
        }

        if ($target->hasRole('Admin') && Account::active()->role('Admin')->count() <= 1) {
            return false;
        }

        return true;
    }
}
