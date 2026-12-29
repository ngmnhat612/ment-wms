<?php

namespace App\Policies\Report;

use App\Models\Master\Account;

class AlertReportPolicy
{
    public function view(Account $account): bool
    {
        return $account->can('report.view');
    }
}
