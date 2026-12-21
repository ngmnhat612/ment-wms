<?php

namespace App\Models\Inventory;

use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use App\Models\Master\Account;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use Illuminate\Database\Eloquent\Model;

/**
 * Nhật ký giao dịch kho (sổ cái tồn kho) — bản ghi CHỈ THÊM (append-only),
 * không bao giờ update/delete. Được ghi tự động bởi StockService mỗi khi
 * tồn kho thật thay đổi (increase()/decrease()), dùng để tra cứu lịch sử
 * Nhập/Xuất/Điều chỉnh cho màn "Nhật ký giao dịch".
 */
class StockLedger extends Model
{
    protected $table = 'stock_ledger';

    protected $fillable = [
        'warehouse_id',
        'product_id',
        'stock_id',
        'lot_id',
        'serial_id',
        'location_id',
        'transaction_type',
        'reference_id',
        'reference_type',
        'reference_code',
        'direction',
        'quantity',
        'balance_after',
        'transaction_date',
        'created_by',
        'note',
        'transfer_group',
    ];

    protected function casts(): array
    {
        return [
            'quantity'         => 'decimal:3',
            'balance_after'    => 'decimal:3',
            'transaction_date' => 'datetime',
            'transaction_type' => LedgerTransactionType::class,
            'direction'        => LedgerDirection::class,
        ];
    }

    /** Tồn trước giao dịch (theo dòng tồn), suy ra từ tồn sau và chiều. */
    public static function balanceBefore(float $after, float $quantity, LedgerDirection $direction): float
    {
        return round($direction === LedgerDirection::In ? $after - $quantity : $after + $quantity, 3);
    }

    // ===== RELATIONSHIPS =====

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function stock()
    {
        return $this->belongsTo(Stock::class, 'stock_id');
    }

    public function lot()
    {
        return $this->belongsTo(Lot::class, 'lot_id');
    }

    public function serial()
    {
        return $this->belongsTo(Serial::class, 'serial_id');
    }

    public function location()
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(Account::class, 'created_by');
    }
}