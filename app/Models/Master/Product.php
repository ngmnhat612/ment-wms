<?php

namespace App\Models\Master;

use App\Enums\ActiveStatus;
use App\Enums\StockRotation;
use App\Enums\TrackingType;
use App\Models\Concerns\LogsMasterActivity;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Inventory\Stock;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Product extends Model
{
    use HasFactory, LogsMasterActivity;

    protected string $activityNoun = 'vật tư';

    protected $table = 'products';

    protected $fillable = [
        'code',
        'name',
        'category_id',
        'uom_id',
        'parent_id',
        'specification',
        'alert_before_expiry',
        'stock_rotation',
        'image_path',
        'status',
        'tracking_type',
        'lock_version',
    ];

    protected $attributes = [
        'lock_version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'tracking_type' => TrackingType::class,
            'stock_rotation' => StockRotation::class,
            'alert_before_expiry' => 'integer',
            'status' => ActiveStatus::class,
            'lock_version' => 'integer',
        ];
    }

    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function uom()
    {
        return $this->belongsTo(Uom::class, 'uom_id');
    }

    public function lots()
    {
        return $this->hasMany(Lot::class, 'product_id');
    }

    public function serials()
    {
        return $this->hasManyThrough(
            Serial::class,
            Lot::class,
            'product_id',
            'lot_id',
        );
    }

    public function stocks()
    {
        return $this->hasMany(Stock::class, 'product_id');
    }

    public function reorderRules(): HasMany
    {
        return $this->hasMany(ReorderRule::class, 'product_id');
    }

    public function reorderRule(): HasOne
    {
        return $this->hasOne(ReorderRule::class);
    }

    public function putawayRules(): HasMany
    {
        return $this->hasMany(PutawayRule::class, 'product_id');
    }

    public function putawayRule(): HasOne
    {
        return $this->hasOne(PutawayRule::class, 'product_id');
    }

    public function parent()
    {
        return $this->belongsTo(Product::class, 'parent_id');
    }

    public function variants()
    {
        return $this->hasMany(Product::class, 'parent_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', ActiveStatus::Active->value);
    }

    public function isLotTracked(): bool
    {
        return $this->tracking_type === TrackingType::Lot;
    }

    public function isSerialTracked(): bool
    {
        return $this->tracking_type === TrackingType::LotAndSerial;
    }

    public function getTrackingLabelAttribute(): string
    {
        return $this->tracking_type?->label() ?? '-';
    }

    public function getRotationLabelAttribute(): string
    {
        return $this->stock_rotation?->label() ?? '-';
    }
}
