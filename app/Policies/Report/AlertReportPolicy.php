<?php

namespace App\Policies\Report;

use App\Models\Master\Account;

class AlertReportPolicy
{
    /** Báo cáo chỉ đọc: mọi tài khoản đã đăng nhập được xem và xuất Excel. */
    public function view(Account $account): bool
    {
        return true;
    }
}
