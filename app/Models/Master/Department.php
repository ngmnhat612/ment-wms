<?php

namespace App\Models\Master;

use App\Enums\ActiveStatus;
use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Department extends Model
{
    use HasFactory, LogsMasterActivity;

    protected string $activityNoun = 'phòng ban';

    protected $table = 'departments';

    protected $fillable = [
        'code',
        'name',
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
            'status' => ActiveStatus::class,
            'lock_version' => 'integer',
        ];
    }

    public function employees()
    {
        return $this->hasMany(Employee::class, 'department_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', ActiveStatus::Active->value);
    }

    public function isActive(): bool
    {
        return $this->status === ActiveStatus::Active;
    }
}
