<?php

namespace App\Models\Master;

use App\Enums\ActiveStatus;
use App\Models\Concerns\LogsMasterActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ReorderRule extends Model
{
    use HasFactory, LogsMasterActivity;

    protected string $activityNoun = 'quy tắc tái đặt hàng';

    protected $table = 'reorder_rules';

    protected $fillable = [
        'product_id',
        'warehouse_id',
        'employee_id',
        'min_qty',
        'max_qty',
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
            'min_qty' => 'decimal:3',
            'max_qty' => 'decimal:3',
            'status' => ActiveStatus::class,
            'lock_version' => 'integer',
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

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', ActiveStatus::Active->value);
    }

    public function scopeBelowMin($query)
    {
        return $query
            ->active()
            ->with(['product', 'warehouse', 'employee'])
            ->selectRaw('reorder_rules.*, COALESCE(s.total_qty, 0) AS current_stock')
            ->leftJoinSub(
                DB::table('stocks')
                    ->selectRaw('product_id, warehouse_id, SUM(available_qty) AS total_qty')
                    ->groupBy('product_id', 'warehouse_id'),
                's',
                function ($join) {
                    $join->on('s.product_id', '=', 'reorder_rules.product_id')
                        ->on('s.warehouse_id', '=', 'reorder_rules.warehouse_id');
                }
            )
            ->whereRaw('COALESCE(s.total_qty, 0) < reorder_rules.min_qty');
    }

    public function getQtyToOrderAttribute(): float
    {
        $currentQty = DB::table('stocks')
            ->where('product_id', $this->product_id)
            ->where('warehouse_id', $this->warehouse_id)
            ->sum('available_qty');

        $needed = (float) $this->max_qty - (float) $currentQty;

        return $needed > 0 ? $needed : 0.0;
    }

    public function isBelowMin(): bool
    {
        $currentQty = DB::table('stocks')
            ->where('product_id', $this->product_id)
            ->where('warehouse_id', $this->warehouse_id)
            ->sum('available_qty');

        return (float) $currentQty < (float) $this->min_qty;
    }
}
