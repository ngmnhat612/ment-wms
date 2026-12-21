<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A4: ghi nhật ký tạo/sửa/xóa cho model danh mục.
 * Model khai báo `protected string $activityNoun = '...'` để đặt tên đối tượng.
 * Cột trong $hidden (password, remember_token) không bao giờ được ghi.
 */
trait LogsMasterActivity
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName($this->activityLogName())
            ->logFillable()
            ->logExcept($this->getHidden())
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $event) => match ($event) {
                'created' => "Tạo {$this->activityNoun()} \"{$this->activityLabel()}\"",
                'updated' => "Cập nhật {$this->activityNoun()} \"{$this->activityLabel()}\"",
                'deleted' => "Xóa {$this->activityNoun()} \"{$this->activityLabel()}\"",
                default   => $event,
            });
    }

    protected function activityLogName(): string
    {
        return 'master';
    }

    public function activityCode(): ?string
    {
        $code = $this->getAttribute('code') ?? $this->getAttribute('username');

        return $code === null ? null : (string) $code;
    }

    protected function activityNoun(): string
    {
        return property_exists($this, 'activityNoun')
            ? $this->activityNoun
            : Str::headline(class_basename($this));
    }

    public function activityLabel(): string
    {
        return (string) ($this->getAttribute('name')
            ?? $this->getAttribute('code')
            ?? $this->getAttribute('username')
            ?? '#' . $this->getKey());
    }
}
