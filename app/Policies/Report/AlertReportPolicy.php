<?php

namespace App\Policies\Report;

use App\Models\Master\Account;

class AlertReportPolicy
{
    /** Xuất Excel/PDF kiểm thêm quyền report.export ở controller. */
    public function view(Account $account): bool
    {
        return $account->can('report.view');
    }
}
