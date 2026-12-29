<?php

namespace App\Policies\Master;

use App\Models\Master\Account;
use App\Models\Master\ReorderRule;

class ReorderRulePolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('reorder_rule.view');
    }

    public function view(Account $account, ReorderRule $rule): bool
    {
        return $account->can('reorder_rule.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('reorder_rule.create');
    }

    public function update(Account $account, ReorderRule $rule): bool
    {
        return $account->can('reorder_rule.edit');
    }

    public function delete(Account $account, ReorderRule $rule): bool
    {
        return $account->can('reorder_rule.delete');
    }
}
