<?php

namespace App\Models\Master;

use App\Enums\ActiveStatus;
use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Uom extends Model
{
    use HasFactory, LogsMasterActivity;

    protected string $activityNoun = 'đơn vị tính';

    protected $table = 'uoms';

    protected $fillable = [
        'code',
        'name',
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

    public function products()
    {
        return $this->hasMany(Product::class, 'uom_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', ActiveStatus::Active->value);
    }
}
