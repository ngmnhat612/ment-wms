<?php

namespace App\Models\Inventory;

use App\Enums\LotSerialStatus;
use App\Models\Master\Brand;
use App\Models\Master\Product;
use App\Models\Master\Supplier;
use Illuminate\Database\Eloquent\Model;

class Lot extends Model
{
    protected $table = 'lots';

    protected $fillable = [
        'product_id',
        'supplier_id',
        'brand_id',
        'lot_code',
        'lot_number',
        'received_date',
        'manufacture_date',
        'expiry_date',
        'status',
        'scan_code',
    ];

    protected function casts(): array
    {
        return [
            'received_date' => 'date',
            'manufacture_date' => 'date',
            'expiry_date' => 'date',
            'status' => LotSerialStatus::class,
            'product_id' => 'integer',
            'supplier_id' => 'integer',
            'brand_id' => 'integer',
            'lot_number' => 'integer',
        ];
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function serials()
    {
        return $this->hasMany(Serial::class, 'lot_id');
    }

    public function stocks()
    {
        return $this->hasMany(Stock::class, 'lot_id');
    }

    public function scopeInStock($query)
    {
        return $query->where('status', LotSerialStatus::InStock);
    }

    public function scopeExpiringSoon($query, int $days = 30)
    {
        return $query->whereNotNull('expiry_date')
            ->whereBetween('expiry_date', [today()->toDateString(), today()->addDays($days)->toDateString()]);
    }

    public function isExpired(): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->lt(today());
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? '-';
    }
}
