<?php

namespace App\Models\Master;

use App\Enums\ActiveStatus;
use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\Contracts\Activity;
use Spatie\Permission\Traits\HasRoles;

class Account extends Authenticatable
{
    use HasFactory, LogsMasterActivity;
    use HasRoles, Notifiable;

    protected string $activityNoun = 'tài khoản';

    protected $table = 'accounts';

    protected function activityLogName(): string
    {
        return 'account';
    }

    public function tapActivity(Activity $activity, ?string $eventName): void
    {
        if ($eventName === 'updated' && $this->wasChanged('status')) {
            $locked = ! $this->isActive();
            $activity->event = $locked ? 'locked' : 'unlocked';
            $activity->description = ($locked ? 'Khóa' : 'Mở khóa')." tài khoản \"{$this->username}\"";
        }
    }

    protected $fillable = [
        'employee_id',
        'username',
        'password',
        'status',
        'lock_version',
    ];

    protected $attributes = [
        'lock_version' => 1,
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'employee_id' => 'integer',
            'password' => 'hashed',
            'status' => ActiveStatus::class,
            'is_protected' => 'boolean',
            'lock_version' => 'integer',
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', ActiveStatus::Active->value);
    }

    public function isActive(): bool
    {
        return $this->status === ActiveStatus::Active;
    }

    public function getDepartmentAttribute(): ?Department
    {
        return $this->employee?->department;
    }

    public function isInDepartmentNamed(string $departmentName): bool
    {
        return $this->employee?->department?->name === $departmentName;
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->employee?->unique_name ?? $this->username;
    }
}
