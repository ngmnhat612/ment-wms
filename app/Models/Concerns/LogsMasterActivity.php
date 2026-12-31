<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

trait LogsMasterActivity
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName($this->activityLogName())
            ->logFillable()
            ->logExcept(array_merge($this->getHidden(), ['lock_version']))
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $event) => match ($event) {
                'created' => "Tạo {$this->activityNoun()} \"{$this->activityLabel()}\"",
                'updated' => "Cập nhật {$this->activityNoun()} \"{$this->activityLabel()}\"",
                'deleted' => "Xóa {$this->activityNoun()} \"{$this->activityLabel()}\"",
                default => $event,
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
            ?? '#'.$this->getKey());
    }
}
