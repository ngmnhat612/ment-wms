<?php

namespace App\Policies\Master;

use App\Models\Master\Account;
use App\Models\Master\PutawayRule;

class PutawayRulePolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('putaway_rule.view');
    }

    public function view(Account $account, PutawayRule $rule): bool
    {
        return $account->can('putaway_rule.view');
    }

    public function create(Account $account): bool
    {
        return $account->can('putaway_rule.create');
    }

    public function update(Account $account, PutawayRule $rule): bool
    {
        return $account->can('putaway_rule.edit');
    }

    public function delete(Account $account, PutawayRule $rule): bool
    {
        return $account->can('putaway_rule.delete');
    }
}
