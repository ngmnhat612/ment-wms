<?php

namespace App\Models\Inventory;

use App\Enums\LotSerialStatus;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use Illuminate\Database\Eloquent\Model;

class Stock extends Model
{
    protected $table = 'stocks';

    protected $fillable = [
        'warehouse_id',
        'product_id',
        'previous_location_id',
        'current_location_id',
        'lot_id',
        'serial_id',
        'quantity',
        'reserved_qty',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'warehouse_id' => 'integer',
            'product_id' => 'integer',
            'previous_location_id' => 'integer',
            'current_location_id' => 'integer',
            'lot_id' => 'integer',
            'serial_id' => 'integer',
            'quantity' => 'decimal:3',
            'reserved_qty' => 'decimal:3',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'status' => LotSerialStatus::class,
        ];
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function currentLocation()
    {
        return $this->belongsTo(Location::class, 'current_location_id');
    }

    public function previousLocation()
    {
        return $this->belongsTo(Location::class, 'previous_location_id');
    }

    public function lot()
    {
        return $this->belongsTo(Lot::class, 'lot_id');
    }

    public function serial()
    {
        return $this->belongsTo(Serial::class, 'serial_id');
    }

    public function scopeAvailable($query)
    {
        return $query->where('stocks.available_qty', '>', 0);
    }

    public function scopeAtLocation($query, int $locationId)
    {
        return $query->where('stocks.current_location_id', $locationId);
    }

    public function scopeForProduct($query, int $productId)
    {
        return $query->where('stocks.product_id', $productId);
    }

    public function scopeFefo($query)
    {
        return $query->select('stocks.*')
            ->join('lots', 'stocks.lot_id', '=', 'lots.id')
            ->orderByRaw('CASE WHEN lots.expiry_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('lots.expiry_date')
            ->orderBy('lots.received_date')
            ->orderBy('stocks.id');
    }

    public function scopeFifo($query)
    {
        return $query->select('stocks.*')
            ->join('lots', 'stocks.lot_id', '=', 'lots.id')
            ->orderBy('lots.received_date')
            ->orderBy('stocks.id');
    }

    public function getAvailableQtyAttribute(): float
    {
        if (array_key_exists('available_qty', $this->attributes) && ! $this->isDirty(['quantity', 'reserved_qty'])) {
            return (float) $this->attributes['available_qty'];
        }

        return (float) $this->quantity - (float) $this->reserved_qty;
    }

    public function isLotOnly(): bool
    {
        return $this->lot_id !== null && $this->serial_id === null;
    }

    public function isLotAndSerial(): bool
    {
        return $this->lot_id !== null && $this->serial_id !== null;
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? '-';
    }
}
