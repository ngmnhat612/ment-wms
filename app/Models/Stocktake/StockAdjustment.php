<?php

namespace App\Models\Stocktake;

use App\Enums\DocumentStatus;
use App\Models\Master\Account;
use App\Models\Master\Warehouse;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\LogsDocumentActivity;

class StockAdjustment extends Model
{
    use LogsDocumentActivity;

    protected string $activityNoun = 'phiếu điều chỉnh';
    protected array $activityAttributes = ['code', 'status', 'warehouse_id', 'check_id', 'adjustment_date', 'note'];

    protected function activityLogName(): string
    {
        return 'stocktake';
    }


    protected $table = 'stock_adjustment';

    protected $fillable = [
        'warehouse_id', 'code', 'check_id', 'approved_by', 'created_by',
        'status', 'adjustment_date', 'note', 'lock_version',
    ];

    protected $attributes = [
        'lock_version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'warehouse_id'    => 'integer',
            'check_id'        => 'integer',
            'approved_by'     => 'integer',
            'created_by'      => 'integer',
            'status'          => DocumentStatus::class,
            'adjustment_date' => 'date',
            'lock_version'    => 'integer',
        ];
    }

    // ===== RELATIONSHIPS =====

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function inventoryCheck()
    {
        return $this->belongsTo(InventoryCheck::class, 'check_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(Account::class, 'created_by');
    }

    public function approvedBy()
    {
        return $this->belongsTo(Account::class, 'approved_by');
    }

    public function details()
    {
        return $this->hasMany(StockAdjustmentDetail::class, 'stock_adjustment_id');
    }

    // ===== SCOPES =====

    public function scopeDraft($query)
    {
        return $query->where('status', DocumentStatus::Draft);
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', DocumentStatus::Completed);
    }

    public function scopeCancelled($query)
    {
        return $query->where('status', DocumentStatus::Cancelled);
    }

}