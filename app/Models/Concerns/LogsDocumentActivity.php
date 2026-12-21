<?php

namespace App\Models\Concerns;

use Spatie\Activitylog\Contracts\Activity;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A4: nhật ký chứng từ. Đổi trạng thái được ghi thành hành động nghiệp vụ
 * (duyệt, hoàn thành, hủy, bắt đầu) thay vì "Cập nhật" chung chung.
 * Model khai báo $activityNoun và $activityAttributes.
 */
trait LogsDocumentActivity
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName($this->activityLogName())
            ->logOnly($this->activityAttributes)
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $event) => $this->activityDescription(match ($event) {
                'created' => 'Tạo',
                'deleted' => 'Xóa',
                default   => 'Cập nhật',
            }));
    }

    public function tapActivity(Activity $activity, ?string $eventName): void
    {
        if ($eventName !== 'updated' || ! $this->wasChanged('status') || ! $this->status) {
            return;
        }

        $action = match ($this->status->name) {
            'Completed'  => [$this->completedEvent(), $this->completedEvent() === 'approved' ? 'Duyệt' : 'Hoàn thành'],
            'Cancelled'  => ['cancelled', 'Hủy'],
            'InProgress' => ['started', 'Bắt đầu'],
            default      => null,
        };

        if ($action) {
            $activity->event = $action[0];
            $activity->description = $this->activityDescription($action[1]);
        }
    }

    public function activityDescription(string $verb): string
    {
        return "{$verb} {$this->activityNoun} \"{$this->activityLabel()}\"";
    }

    public function activityLabel(): string
    {
        return (string) ($this->activityCode() ?? '#' . $this->getKey());
    }

    public function activityCode(): ?string
    {
        return $this->getAttribute('code');
    }

    public function activityAttributes(): array
    {
        return $this->activityAttributes;
    }

    protected function completedEvent(): string
    {
        return 'completed';
    }

    protected function activityLogName(): string
    {
        return 'document';
    }
}
