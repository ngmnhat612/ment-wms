<?php

namespace App\Models\Master;

use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Relations\Pivot;

class WarehouseEmployee extends Pivot
{
    use LogsMasterActivity;

    protected string $activityNoun = 'phân công kho';

    protected $table = 'warehouse_employees';

    public $incrementing = true;

    protected $fillable = [
        'warehouse_id',
        'employee_id',
        'is_primary',
        'lock_version',
    ];

    protected $attributes = [
        'lock_version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'lock_version' => 'integer',
        ];
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
