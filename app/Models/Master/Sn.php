<?php

namespace App\Models\Master;

use App\Enums\ActiveStatus;
use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Sn extends Model
{
    use HasFactory, LogsMasterActivity;

    protected string $activityNoun = 'serial';

    protected $table = 'sns';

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
