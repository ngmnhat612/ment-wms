<?php

namespace App\Models\Stocktake;

use App\Enums\InventoryCheckScope;
use App\Models\Master\Account;
use App\Models\Master\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Contracts\Activity;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class InventoryFreeze extends Model
{
    use LogsActivity;

    protected $table = 'inventory_freeze';

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('stocktake')
            ->logOnly(['check_id', 'warehouse_id', 'check_type', 'unfrozen_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    private ?string $cachedCheckCode = null;

    private bool $checkCodeResolved = false;

    public function tapActivity(Activity $activity, string $eventName): void
    {
        if ($eventName === 'created') {
            $activity->event = 'frozen';
            $activity->description = 'Khóa kho cho phiếu kiểm kê "'.$this->inventoryCheckCode().'"';

            return;
        }

        if ($eventName === 'updated' && $this->wasChanged('unfrozen_at') && $this->unfrozen_at !== null) {
            $activity->event = 'unfrozen';
            $activity->description = 'Mở khóa kho cho phiếu kiểm kê "'.$this->inventoryCheckCode().'"';
        }
    }

    public function activityLabel(): string
    {
        return (string) ($this->inventoryCheckCode() ?? '#'.$this->getKey());
    }

    public function activityCode(): ?string
    {
        return $this->inventoryCheckCode();
    }

    private function inventoryCheckCode(): ?string
    {
        if ($this->relationLoaded('inventoryCheck')) {
            return $this->inventoryCheck?->code;
        }

        if (! $this->checkCodeResolved) {
            $this->checkCodeResolved = true;
            $this->cachedCheckCode = $this->check_id
                ? InventoryCheck::query()->whereKey($this->check_id)->value('code')
                : null;
        }

        return $this->cachedCheckCode;
    }

    protected $fillable = [
        'check_id', 'warehouse_id', 'check_type', 'frozen_by', 'frozen_at', 'unfrozen_at',
    ];

    protected function casts(): array
    {
        return [
            'check_id' => 'integer',
            'warehouse_id' => 'integer',
            'check_type' => InventoryCheckScope::class,
            'frozen_by' => 'integer',
            'frozen_at' => 'datetime',
            'unfrozen_at' => 'datetime',
        ];
    }

    public function inventoryCheck()
    {
        return $this->belongsTo(InventoryCheck::class, 'check_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function frozenBy()
    {
        return $this->belongsTo(Account::class, 'frozen_by');
    }

    public function details()
    {
        return $this->hasMany(InventoryFreezeDetail::class, 'freeze_id');
    }

    public function scopeActive($query)
    {
        return $query->whereNull('unfrozen_at');
    }

    public function isActive(): bool
    {
        return is_null($this->unfrozen_at);
    }
}
