<?php

namespace App\Models\Master;

use App\Enums\ActiveStatus;
use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Model;

class Brand extends Model
{
    use LogsMasterActivity;

    protected string $activityNoun = 'thương hiệu';

    protected $table = 'brands';

    protected $fillable = [
        'code',
        'name',
        'note',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => ActiveStatus::class,
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('status', ActiveStatus::Active->value);
    }
}
