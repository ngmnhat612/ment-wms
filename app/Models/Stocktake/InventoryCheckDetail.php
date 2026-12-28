<?php

namespace App\Models\Stocktake;

use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Uom;
use Illuminate\Database\Eloquent\Model;

class InventoryCheckDetail extends Model
{
    protected $table = 'inventory_check_detail';

    protected $fillable = [
        'inventory_check_id', 'product_id', 'lot_id', 'serial_id',
        'system_location_id', 'actual_location_id', 'uom_id',
        'system_qty', 'actual_qty', 'assignment_id', 'note',
        'locked_by_adjustment_id', 'lock_version',
    ];

    protected $attributes = [
        'lock_version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'inventory_check_id'       => 'integer',
            'product_id'               => 'integer',
            'lot_id'                   => 'integer',
            'serial_id'                => 'integer',
            'system_location_id'       => 'integer',
            'actual_location_id'       => 'integer',
            'uom_id'                   => 'integer',
            'assignment_id'            => 'integer',
            'system_qty'               => 'decimal:3',
            'actual_qty'               => 'decimal:3',
            'diff_qty'                 => 'decimal:3',
            'locked_by_adjustment_id'  => 'integer',
            'lock_version'             => 'integer',
        ];
    }

    // ===== RELATIONSHIPS =====

    public function inventoryCheck()
    {
        return $this->belongsTo(InventoryCheck::class, 'inventory_check_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function lot()
    {
        return $this->belongsTo(Lot::class);
    }

    public function serial()
    {
        return $this->belongsTo(Serial::class);
    }

    public function systemLocation()
    {
        return $this->belongsTo(Location::class, 'system_location_id');
    }

    public function actualLocation()
    {
        return $this->belongsTo(Location::class, 'actual_location_id');
    }

    public function uom()
    {
        return $this->belongsTo(Uom::class);
    }

    public function assignment()
    {
        return $this->belongsTo(Employee::class, 'assignment_id');
    }

    public function adjustmentDetail()
    {
        return $this->hasOne(StockAdjustmentDetail::class, 'check_detail_id');
    }

    /**
     * Phiếu điều chỉnh đang khóa dòng này (nếu có). NULL nghĩa là dòng
     * chưa được đưa vào bất kỳ phiếu điều chỉnh nào — vẫn có thể chọn để
     * tạo phiếu điều chỉnh mới. Được set trong
     * StockAdjustmentService::create()/update(), và được mở lại (set về
     * NULL) trong StockAdjustmentService::cancel() hoặc khi update() bỏ
     * chọn dòng đó ra khỏi danh sách.
     *
     * Khác với adjustmentDetail() (hasOne StockAdjustmentDetail, trỏ tới
     * dòng CHI TIẾT đã lưu — chỉ tồn tại sau khi phiếu đã tạo xong): quan
     * hệ này trỏ THẲNG tới StockAdjustment (phiếu), dùng để kiểm tra
     * nhanh "dòng này đang bị khóa bởi phiếu nào" mà không cần join qua
     * bảng chi tiết.
     */
    public function lockedByAdjustment()
    {
        return $this->belongsTo(StockAdjustment::class, 'locked_by_adjustment_id');
    }

    // ===== HELPERS =====

    public function hasDifference(): bool
    {
        return (float) $this->diff_qty !== 0.0;
    }

    /**
     * Dòng này còn có thể được chọn để tạo/sửa phiếu điều chỉnh hay
     * không — true nếu chưa bị khóa bởi phiếu nào, hoặc đang bị khóa bởi
     * chính $adjustment được truyền vào (trường hợp Sửa phiếu Draft).
     */
    public function isSelectableForAdjustment(?StockAdjustment $adjustment = null): bool
    {
        if ($this->locked_by_adjustment_id === null) {
            return true;
        }

        return $adjustment !== null && $this->locked_by_adjustment_id === $adjustment->id;
    }
}