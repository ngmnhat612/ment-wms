<?php

namespace App\Models\StockRequest;

use App\Enums\DocumentStatus;
use App\Models\Master\Account;
use App\Models\Master\Warehouse;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\LogsDocumentActivity;

class StockOutRequest extends Model
{
    use LogsDocumentActivity;

    protected string $activityNoun = 'phiếu yêu cầu xuất';
    protected array $activityAttributes = ['code', 'status', 'warehouse_id', 'request_date', 'note'];

    protected $table = 'stock_out_request';

    protected $fillable = [
        'warehouse_id', 'created_by', 'code', 'request_date', 'status', 'note', 'lock_version',
    ];

    protected $attributes = [
        'lock_version' => 1,
    ];

    protected $casts = [
        'status'       => DocumentStatus::class,
        'warehouse_id' => 'integer',
        'created_by'   => 'integer',
        'request_date' => 'date',
        'lock_version' => 'integer',
    ];

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(Account::class, 'created_by');
    }

    public function details()
    {
        return $this->hasMany(StockOutRequestDetail::class, 'stock_out_request_id');
    }
}