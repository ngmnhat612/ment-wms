<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Repositories\Eloquent\ActivityLogRepository;
use BackedEnum;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Đổi dữ liệu thô của nhật ký thành nhãn tiếng Việt để hiển thị. */
class ActivityLogPresenter
{
    private const EVENTS = [
        'created' => ['Tạo', 'success'], 'updated' => ['Sửa', 'info'], 'deleted' => ['Xóa', 'danger'],
        'approved' => ['Duyệt', 'success'], 'completed' => ['Hoàn thành', 'success'],
        'cancelled' => ['Hủy', 'danger'], 'started' => ['Bắt đầu', 'primary'],
        'counted' => ['Nhập số đếm', 'info'], 'assigned' => ['Giao người đếm', 'info'],
        'frozen' => ['Khóa kho', 'warning'], 'unfrozen' => ['Mở khóa kho', 'primary'],
        'permission_changed' => ['Đổi quyền', 'warning'],
        'locked' => ['Khóa tài khoản', 'warning'], 'unlocked' => ['Mở khóa tài khoản', 'primary'],
        'role_changed' => ['Đổi vai trò', 'warning'], 'password_changed' => ['Đổi mật khẩu', 'warning'],
        'login' => ['Đăng nhập', 'primary'], 'logout' => ['Đăng xuất', 'secondary'],
        'login_failed' => ['Đăng nhập lỗi', 'danger'], 'lockout' => ['Tạm khóa', 'danger'],
    ];

    private const LOG_NAMES = [
        'auth' => 'Xác thực', 'account' => 'Tài khoản', 'master' => 'Danh mục',
        'document' => 'Chứng từ', 'stocktake' => 'Kiểm kê', 'default' => 'Chứng từ (cũ)',
        'permission' => 'Phân quyền',
    ];

    private const SUBJECTS = [
        'Account' => 'Tài khoản', 'Employee' => 'Nhân viên', 'Department' => 'Phòng ban',
        'Category' => 'Danh mục', 'Brand' => 'Thương hiệu', 'Uom' => 'Đơn vị tính',
        'Product' => 'Vật tư', 'Supplier' => 'Nhà cung cấp', 'Sn' => 'Dự án/SN',
        'Warehouse' => 'Kho', 'Location' => 'Vị trí', 'WarehouseEmployee' => 'Phân công kho',
        'ReorderRule' => 'Quy tắc tái đặt hàng', 'PutawayRule' => 'Quy tắc gán vị trí',
        'StockReceipt' => 'Phiếu nhập', 'StockIssue' => 'Phiếu xuất',
        'StockInRequest' => 'Yêu cầu nhập', 'StockOutRequest' => 'Yêu cầu xuất',
        'InventoryCheck' => 'Phiếu kiểm kê', 'StockAdjustment' => 'Phiếu điều chỉnh',
        'InventoryFreeze' => 'Đóng băng kho',
    ];

    private const FIELDS = [
        'code' => 'Mã', 'name' => 'Tên', 'status' => 'Trạng thái', 'note' => 'Ghi chú',
        'warehouse_id' => 'Kho', 'location_id' => 'Vị trí', 'product_id' => 'Vật tư',
        'category_id' => 'Danh mục', 'brand_id' => 'Thương hiệu', 'uom_id' => 'Đơn vị tính',
        'department_id' => 'Phòng ban', 'employee_id' => 'Nhân viên', 'username' => 'Tên đăng nhập',
        'unique_name' => 'Tên định danh', 'phone_number' => 'Số điện thoại', 'role' => 'Vai trò',
        'receipt_date' => 'Ngày nhập', 'issue_date' => 'Ngày xuất', 'request_date' => 'Ngày yêu cầu',
        'check_date' => 'Ngày kiểm kê', 'adjustment_date' => 'Ngày điều chỉnh', 'purpose' => 'Mục đích',
        'lines' => 'Dòng hàng', 'details' => 'Chi tiết', 'quantity' => 'Số lượng',
        'expected_qty' => 'SL dự kiến', 'actual_qty' => 'SL thực tế', 'system_qty' => 'SL hệ thống',
        'actual_location_id' => 'Vị trí thực tế', 'product_code' => 'Mã vật tư',
        'product_name' => 'Tên vật tư', 'uom_name' => 'ĐVT', 'lot_number' => 'Số lô',
        'serial_number' => 'Số sê-ri', 'expiry_date' => 'Hạn dùng', 'detail_ids' => 'Dòng kiểm kê',
        'lot_id' => 'Lô', 'serial_id' => 'Sê-ri', 'sn_id' => 'Dự án/SN', 'receiver_id' => 'Người nhận',
        'requester_id' => 'Người yêu cầu', 'qc_employee_id' => 'Người QC',
        'system_location_id' => 'Vị trí hệ thống', 'selectedLocations' => 'Khu vực kiểm kê',
    ];

    private const RELATIONS = [
        'warehouse_id' => \App\Models\Master\Warehouse::class,
        'location_id' => \App\Models\Master\Location::class,
        'actual_location_id' => \App\Models\Master\Location::class,
        'system_location_id' => \App\Models\Master\Location::class,
        'product_id' => \App\Models\Master\Product::class,
        'category_id' => \App\Models\Master\Category::class,
        'brand_id' => \App\Models\Master\Brand::class,
        'uom_id' => \App\Models\Master\Uom::class,
        'department_id' => \App\Models\Master\Department::class,
        'employee_id' => \App\Models\Master\Employee::class,
    ];

    private const OVERRIDES = ['allow' => 'Cấp thêm', 'deny' => 'Từ chối', 'default' => 'Theo mặc định', 'on' => 'Có', 'off' => 'Không'];

    private const SENSITIVE = '/password|token|secret/i';

    private array $names = [];

    public function event(?string $event): array
    {
        return self::EVENTS[$event] ?? [$event ?? '—', 'secondary'];
    }

    public function logName(?string $name): string
    {
        return self::LOG_NAMES[$name] ?? $name ?? '—';
    }

    public function subjectType(?string $type): string
    {
        return $type ? (self::SUBJECTS[class_basename($type)] ?? class_basename($type)) : '—';
    }

    public function causer(ActivityLog $log): string
    {
        return $log->causer?->display_name
            ?? $log->properties->get('causer_name')
            ?? ($log->causer_id ? "Tài khoản đã xóa #{$log->causer_id}" : null)
            ?? $log->properties->get('username')
            ?? 'Hệ thống';
    }

    /** null = thao tác không có khái niệm thành công/thất bại ngoài việc đã xảy ra. */
    public function failed(ActivityLog $log): bool
    {
        return in_array($log->event, ActivityLogRepository::FAILED_EVENTS, true);
    }

    /** @return array<int, array{label: string, old: string, new: string, changed: bool}> */
    public function changes(ActivityLog $log): array
    {
        $old = (array) $log->properties->get('old', []);
        $new = (array) $log->properties->get('attributes', []);
        $rows = [];

        // Lịch sử phân quyền: trường là tên quyền (vd. account.view), không lọc nhạy cảm hay ép kiểu theo model.
        if ($log->log_name === 'permission') {
            $catalog = config('permission_catalog');

            foreach ($new as $permission => $value) {
                $rows[] = [
                    'label'   => $catalog[$permission]['label'] ?? $permission,
                    'old'     => self::OVERRIDES[$old[$permission] ?? 'default'] ?? '—',
                    'new'     => self::OVERRIDES[$value] ?? '—',
                    'changed' => true,
                ];
            }

            return $rows;
        }

        foreach (array_keys($new + $old) as $field) {
            if (preg_match(self::SENSITIVE, $field)) {
                continue;
            }

            $rows[] = [
                'label'   => $this->label($field),
                'old'     => $this->value($field, $old[$field] ?? null, $log->subject_type),
                'new'     => $this->value($field, $new[$field] ?? null, $log->subject_type),
                'changed' => ($old[$field] ?? null) != ($new[$field] ?? null),
            ];
        }

        return $rows;
    }

    private function label(string $field): string
    {
        return self::FIELDS[$field] ?? $field;
    }

    private function value(string $field, mixed $value, ?string $type): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '—';
        }

        if (is_array($value)) {
            $lines = [];
            foreach ($value as $key => $item) {
                if (preg_match(self::SENSITIVE, (string) $key)) {
                    continue;
                }
                $text = $this->value((string) $key, $item, null);
                $lines[] = is_int($key)
                    ? (is_array($item) ? '• ' . str_replace("\n", "\n  ", $text) : $text)
                    : $this->label($key) . ': ' . $text;
            }

            return implode("\n", $lines);
        }

        $cast = $type && class_exists($type) ? ((new $type)->getCasts()[$field] ?? null) : null;

        if ($cast && is_subclass_of($cast, BackedEnum::class) && is_numeric($value)) {
            return $cast::tryFrom((int) $value)?->label() ?? (string) $value;
        }

        if (isset(self::RELATIONS[$field]) && is_numeric($value)) {
            return $this->names[$field][$value] ??= $this->relatedName(self::RELATIONS[$field], (int) $value);
        }

        if (is_string($value) && Str::endsWith($field, ['_date', 'date']) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            return Carbon::parse($value)->setTimezone(config('app.timezone'))->format('d/m/Y');
        }

        return is_bool($value) ? ($value ? 'Có' : 'Không') : (string) $value;
    }

    private function relatedName(string $model, int $id): string
    {
        $row = $model::query()->find($id);

        return $row ? (string) ($row->name ?? $row->code ?? "#{$id}") : "#{$id}";
    }
}
