<?php

namespace App\Models\Stocktake;

use App\Models\Master\Location;
use Illuminate\Database\Eloquent\Model;

class InventoryCheckLocation extends Model
{
    protected $table = 'inventory_check_location';

    protected $fillable = ['inventory_check_id', 'location_id'];

    protected function casts(): array
    {
        return [
            'inventory_check_id' => 'integer',
            'location_id' => 'integer',
        ];
    }

    public function inventoryCheck()
    {
        return $this->belongsTo(InventoryCheck::class, 'inventory_check_id');
    }

    public function location()
    {
        return $this->belongsTo(Location::class);
    }
}
