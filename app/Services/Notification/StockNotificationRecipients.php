<?php

namespace App\Services\Notification;

use App\Events\StockDocumentChanged;
use App\Models\Master\Account;
use App\Rules\ReservedWarehouseDepartmentName;
use Illuminate\Support\Collection;

/**
 * Quy tắc người nhận, đổi ở đây là đủ: tài khoản đang hoạt động, chức vụ Quản lý,
 * bộ phận Kho, không phải người thao tác, không gồm Admin.
 */
class StockNotificationRecipients
{
    /** @return Collection<int, Account> */
    public function for(StockDocumentChanged $event): Collection
    {
        $department = ReservedWarehouseDepartmentName::NAME;

        return Account::query()
            ->active()
            ->whereKeyNot($event->actorId)
            ->whereHas('roles', fn ($q) => $q->where('name', 'Quản lý'))
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', 'Admin'))
            ->whereHas('employee.department', fn ($q) => $q->where('name', $department))
            ->with('employee.department')
            ->get()
            // So khớp chính xác như phần phân quyền (SQL Server không phân biệt hoa thường).
            ->filter(fn (Account $account) => $account->isInDepartmentNamed($department))
            ->values();
    }
}
