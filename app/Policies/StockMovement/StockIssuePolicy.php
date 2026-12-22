<?php

namespace App\Policies\StockMovement;

use App\Enums\DocumentStatus;
use App\Models\Master\Account;
use App\Rules\ReservedWarehouseDepartmentName;
use App\Models\StockMovement\StockIssue;

class StockIssuePolicy
{
    public function viewAny(Account $account): bool
    {
        return $account->can('issue.view');
    }

    public function view(Account $account, StockIssue $stockIssue): bool
    {
        return $account->can('issue.view');
    }

    /** Chỉ người xem được phiếu và thuộc bộ phận Kho (hoặc Admin) mới được in. */
    public function print(Account $account, StockIssue $stockIssue): bool
    {
        return $this->view($account, $stockIssue)
            && ($account->hasRole('Admin') || $account->isInDepartmentNamed(ReservedWarehouseDepartmentName::NAME));
    }

    public function create(Account $account): bool
    {
        return $account->can('issue.create');
    }

    public function complete(Account $account, StockIssue $stockIssue): bool
    {
        return $account->can('issue.complete');
    }

    public function update(Account $account, StockIssue $stockIssue): bool
    {
        return $account->can('issue.edit') && ($stockIssue->status === DocumentStatus::Draft || $account->can('issue.complete'));
    }

    public function cancel(Account $account, StockIssue $stockIssue): bool
    {
        return $account->can('issue.cancel') && ($stockIssue->status === DocumentStatus::Draft || $account->can('issue.complete'));
    }
}