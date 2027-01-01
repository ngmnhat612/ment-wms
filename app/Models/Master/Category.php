<?php

namespace App\Models\Master;

use App\Enums\ActiveStatus;
use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Category extends Model
{
    use HasFactory, LogsMasterActivity;

    protected string $activityNoun = 'danh mục';

    protected $table = 'categories';

    protected $fillable = [
        'code',
        'name',
        'parent_id',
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
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function allChildren()
    {
        return $this->children()->with('allChildren');
    }

    public function products()
    {
        return $this->hasMany(Product::class, 'category_id');
    }

    public function putawayRules(): HasMany
    {
        return $this->hasMany(PutawayRule::class, 'category_id');
    }

    public function putawayRule(): HasOne
    {
        return $this->hasOne(PutawayRule::class, 'category_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', ActiveStatus::Active->value);
    }

    public function scopeRoot($query)
    {
        return $query->whereNull('parent_id');
    }

    public function hasChildren(): bool
    {
        return $this->children()->exists();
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

        return implode(' > ', $parts);
    }
}
