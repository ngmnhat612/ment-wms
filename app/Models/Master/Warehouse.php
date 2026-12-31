<?php

namespace App\Models\Master;

use App\Enums\ActiveStatus;
use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    use HasFactory, LogsMasterActivity;

    protected string $activityNoun = 'kho';

    protected $table = 'warehouses';

    protected $fillable = [
        'parent_id',
        'manager_id',
        'root_location_id',
        'code',
        'name',
        'phone',
        'address',
        'note',
        'status',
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

    public function parent()
    {
        return $this->belongsTo(Warehouse::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Warehouse::class, 'parent_id');
    }

    public function manager()
    {
        return $this->belongsTo(Employee::class, 'manager_id');
    }

    public function rootLocation()
    {
        return $this->belongsTo(Location::class, 'root_location_id');
    }

    public function locations()
    {
        return $this->hasMany(Location::class, 'warehouse_id');
    }

    public function employees()
    {
        return $this->belongsToMany(
            Employee::class,
            'warehouse_employees',
            'warehouse_id',
            'employee_id'
        )
            ->using(WarehouseEmployee::class)
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public function reorderRules()
    {
        return $this->hasMany(ReorderRule::class, 'warehouse_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', ActiveStatus::Active->value);
    }

    public function isActive(): bool
    {
        return $this->status === ActiveStatus::Active;
    }

    public function hasChildren(): bool
    {
        return $this->children()->exists();
    }
}
