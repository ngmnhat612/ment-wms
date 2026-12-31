<?php

namespace App\Models\Master;

use App\Enums\ActiveStatus;
use App\Enums\LocationType;
use App\Models\Concerns\LogsMasterActivity;
use App\Models\Inventory\Stock;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Location extends Model
{
    use HasFactory, LogsMasterActivity;

    protected string $activityNoun = 'vị trí';

    protected $table = 'locations';

    protected $fillable = [
        'parent_id',
        'warehouse_id',
        'code',
        'name',
        'type',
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
            'type' => LocationType::class,
            'status' => ActiveStatus::class,
            'lock_version' => 'integer',
        ];
    }

    public function parent()
    {
        return $this->belongsTo(Location::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Location::class, 'parent_id');
    }

    public function allChildren()
    {
        return $this->children()->with('allChildren');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function warehouseAsRoot()
    {
        return $this->hasOne(Warehouse::class, 'root_location_id');
    }

    public function stocks()
    {
        return $this->hasMany(Stock::class, 'current_location_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', ActiveStatus::Active->value);
    }

    public function scopeInternal($query)
    {
        return $query->where('type', LocationType::Internal->value);
    }

    public function scopeVirtual($query)
    {
        return $query->where('type', LocationType::Virtual->value);
    }

    public function scopeForWarehouse($query, int $warehouseId)
    {
        return $query->where('warehouse_id', $warehouseId);
    }

    public function getFullPathAttribute(): string
    {
        $parts = [$this->name];
        $visited = [$this->id => true];
        $node = $this->parent;

        while ($node && ! isset($visited[$node->id])) {
            $visited[$node->id] = true;
            array_unshift($parts, $node->name);
            $node = $node->parent;
        }

        return implode(' › ', $parts);
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->type?->label() ?? '-';
    }

    public function isVirtual(): bool
    {
        return $this->type === LocationType::Virtual;
    }

    public function isInternal(): bool
    {
        return $this->type === LocationType::Internal;
    }

    public function hasChildren(): bool
    {
        return $this->children()->exists();
    }

    public function isRootLocation(): bool
    {
        return $this->warehouseAsRoot()->exists();
    }

    public function getDescendantIds(array $visited = []): array
    {
        $visited[$this->id] = true;
        $ids = [];
        $children = $this->children()->get();

        foreach ($children as $child) {
            if (isset($visited[$child->id])) {
                continue;
            }
            $ids[] = $child->id;
            $ids = array_merge($ids, $child->getDescendantIds($visited));
        }

        return array_values(array_unique($ids));
    }

    public function getAncestorIds(): array
    {
        $ids = [];
        $visited = [$this->id => true];
        $node = $this->parent;

        while ($node && ! isset($visited[$node->id])) {
            $visited[$node->id] = true;
            $ids[] = $node->id;
            $node = $node->parent;
        }

        return $ids;
    }
}
