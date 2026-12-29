<?php

namespace App\Models\StockMovement;

use App\Enums\DocumentStatus;
use App\Models\Concerns\LogsDocumentActivity;
use App\Models\Master\Account;
use App\Models\Master\Warehouse;
use App\Models\StockRequest\StockOutRequest;
use Illuminate\Database\Eloquent\Model;

class StockIssue extends Model
{
    use LogsDocumentActivity;

    protected string $activityNoun = 'phiếu xuất kho';

    protected array $activityAttributes = ['code', 'status', 'warehouse_id', 'stock_out_request_id', 'issue_date', 'note'];

    protected $table = 'stock_issue';

    protected $fillable = [
        'warehouse_id', 'stock_out_request_id', 'code',
        'created_by', 'approved_by', 'status', 'note', 'issue_date', 'lock_version',
    ];

    protected $attributes = [
        'lock_version' => 1,
    ];

    protected $casts = [
        'issue_date' => 'date',
        'status' => DocumentStatus::class,
        'warehouse_id' => 'integer',
        'stock_out_request_id' => 'integer',
        'created_by' => 'integer',
        'approved_by' => 'integer',
        'lock_version' => 'integer',
    ];

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function stockOutRequest()
    {
        return $this->belongsTo(StockOutRequest::class, 'stock_out_request_id');
    }

    public function lines()
    {
        return $this->hasMany(StockIssueLine::class, 'stock_issue_id');
    }

    public function details()
    {
        return $this->hasManyThrough(
            StockIssueDetail::class,
            StockIssueLine::class,
            'stock_issue_id',
            'stock_issue_line_id',
            'id',
            'id'
        );
    }

    public function createdBy()
    {
        return $this->belongsTo(Account::class, 'created_by');
    }

    public function approvedBy()
    {
        return $this->belongsTo(Account::class, 'approved_by');
    }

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
