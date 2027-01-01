<?php

namespace App\Models;

use App\Models\Master\Employee;
use Spatie\Activitylog\Models\Activity;

class ActivityLog extends Activity
{
    protected static function booted(): void
    {
        static::creating(function (self $log) {
            $extra = [];

            if ($causer = $log->causer) {
                if (method_exists($causer, 'employee') && ! empty($causer->employee_id)) {
                    if (! $causer->relationLoaded('employee')) {
                        $causer->load('employee');
                    }
                    $extra['causer_name'] = $causer->employee?->unique_name ?? $causer->username ?? null;
                } elseif (! empty($causer->employee_id)) {
                    $extra['causer_name'] = Employee::query()->whereKey($causer->employee_id)->value('unique_name')
                        ?? $causer->username
                        ?? null;
                } else {
                    $extra['causer_name'] = $causer->username ?? null;
                }
            }

            $subject = $log->subject;
            if ($subject && method_exists($subject, 'activityLabel')) {
                $extra['subject_label'] = $subject->activityLabel();
                $extra['subject_code'] = $subject->activityCode();
            }

            $log->properties = collect($log->properties)->merge(array_filter($extra, fn ($v) => $v !== null));
        });
    }
}
