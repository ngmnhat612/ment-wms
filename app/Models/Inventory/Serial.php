<?php

namespace App\Models\Inventory;

use App\Enums\LotSerialStatus;
use App\Models\Master\Product;
use Illuminate\Database\Eloquent\Model;

class Serial extends Model
{
    protected $table = 'serials';

    protected $fillable = [
        'product_id',
        'lot_id',
        'serial_number',
        'status',
        'scan_code',
    ];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'lot_id' => 'integer',
            'status' => LotSerialStatus::class,
        ];
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function lot()
    {
        return $this->belongsTo(Lot::class, 'lot_id');
    }

    public function stock()
    {
        return $this->hasOne(Stock::class, 'serial_id');
    }

    public function scopeInStock($query)
    {
        return $query->where('status', LotSerialStatus::InStock);
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? '-';
    }
}
