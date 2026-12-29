<?php

namespace App\Services\Notification;

use App\Events\StockDocumentChanged;
use App\Models\Master\Account;
use App\Rules\ReservedWarehouseDepartmentName;
use Illuminate\Support\Collection;

class StockNotificationRecipients
{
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

            ->filter(fn (Account $account) => $account->isInDepartmentNamed($department))
            ->values();
    }
}
