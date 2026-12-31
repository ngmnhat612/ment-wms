<?php

namespace App\Models\Master;

use App\Enums\ActiveStatus;
use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    use HasFactory, LogsMasterActivity;

    protected string $activityNoun = 'nhân viên';

    protected $table = 'employees';

    protected $fillable = [
        'code',
        'name',
        'unique_name',
        'phone_number',
        'department_id',
        'status',
        'note',
        'lock_version',
    ];

    protected $attributes = [
        'lock_version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'status' => ActiveStatus::class,
            'lock_version' => 'integer',
        ];
    }

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function account()
    {
        return $this->hasOne(Account::class, 'employee_id');
    }

    public function warehouses()
    {
        return $this->belongsToMany(
            Warehouse::class,
            'warehouse_employees',
            'employee_id',
            'warehouse_id'
        )
            ->using(WarehouseEmployee::class)
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public function primaryWarehouse()
    {
        return $this->warehouses()->wherePivot('is_primary', true)->first();
    }

    public function managedWarehouses()
    {
        return $this->hasMany(Warehouse::class, 'manager_id');
    }

    public function reorderRules()
    {
        return $this->hasMany(ReorderRule::class, 'employee_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', ActiveStatus::Active->value);
    }

    public function isActive(): bool
    {
        return $this->status === ActiveStatus::Active;
    }

    public function isInDepartment(string $departmentCode): bool
    {
        return $this->department?->code === $departmentCode;
    }
}
