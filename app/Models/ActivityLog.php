<?php

namespace App\Models;

use Spatie\Activitylog\Models\Activity;

/**
 * A4: chụp lại tên người thực hiện và mã/tên đối tượng ngay lúc ghi,
 * để vẫn truy vết được sau khi tài khoản hoặc đối tượng bị xóa cứng.
 */
class ActivityLog extends Activity
{
    protected static function booted(): void
    {
        static::creating(function (self $log) {
            $extra = [];

            if ($causer = $log->causer) {
                $extra['causer_name'] = $causer->display_name ?? $causer->username ?? null;
            }

            $subject = $log->subject;
            if ($subject && method_exists($subject, 'activityLabel')) {
                $extra['subject_label'] = $subject->activityLabel();
                $extra['subject_code']  = $subject->activityCode();
            }

            $log->properties = collect($log->properties)->merge(array_filter($extra, fn ($v) => $v !== null));
        });
    }
}
