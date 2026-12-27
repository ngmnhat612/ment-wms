<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Repositories\Eloquent\ActivityLogRepository;
use BackedEnum;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Đổi dữ liệu thô của nhật ký thành nhãn tiếng Việt để hiển thị. */
class ActivityLogPresenter
{
    private const EVENTS = [
        'created' => ['Tạo', 'success'], 'updated' => ['Sửa', 'info'], 'deleted' => ['Xóa', 'danger'],
        'approved' => ['Duyệt', 'success'], 'completed' => ['Hoàn thành', 'success'],
        'cancelled' => ['Hủy', 'danger'], 'started' => ['Bắt đầu', 'primary'],
        'counted' => ['Nhập số đếm', 'info'], 'assigned' => ['Giao người kiểm', 'info'],
        'frozen' => ['Đóng băng', 'warning'], 'unfrozen' => ['Mở băng', 'primary'],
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
        'check_scope' => 'Phạm vi kiểm kê', 'check_type' => 'Loại kiểm kê',
        'check_id' => 'Phiếu kiểm kê', 'unfrozen_at' => 'Thời điểm mở băng',
        'stock_in_request_id' => 'Yêu cầu nhập', 'stock_out_request_id' => 'Yêu cầu xuất',
        'received_date' => 'Ngày nhận', 'parent_id' => 'Trực thuộc', 'type' => 'Loại',
        'tracking_type' => 'Kiểu theo dõi', 'stock_rotation' => 'Phương thức xuất',
        'specification' => 'Thông số kỹ thuật', 'alert_before_expiry' => 'Cảnh báo trước hết hạn (ngày)',
        'image_path' => 'Hình ảnh', 'min_qty' => 'Tồn tối thiểu', 'max_qty' => 'Tồn tối đa',
        'tax_code' => 'Mã số thuế', 'phone' => 'Số điện thoại', 'email' => 'Email',
        'address' => 'Địa chỉ', 'manager_id' => 'Người quản lý',
        'root_location_id' => 'Vị trí gốc', 'is_primary' => 'Phụ trách chính',
        'is_protected' => 'Tài khoản hệ thống',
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

    private const MODULE_GROUPS = [
        'document'  => ['Nhập / Xuất', ['document', 'default']],
        'stocktake' => ['Kiểm kê', ['stocktake']],
        'master'    => ['Danh mục', ['master']],
        'account'   => ['Tài khoản & Phân quyền', ['account', 'permission']],
        'auth'      => ['Xác thực', ['auth']],
    ];

    private const EVENT_GROUPS = [
        'create'  => ['Tạo mới', ['created']],
        'update'  => ['Chỉnh sửa', ['updated', 'counted', 'assigned', 'permission_changed', 'role_changed', 'password_changed']],
        'delete'  => ['Xóa', ['deleted']],
        'approve' => ['Duyệt / Hoàn thành', ['started', 'approved', 'completed']],
        'cancel'  => ['Hủy', ['cancelled']],
        'lock'    => ['Khóa / Mở khóa', ['frozen', 'unfrozen', 'locked', 'unlocked', 'lockout']],
        'auth'    => ['Đăng nhập / Đăng xuất', ['login', 'logout', 'login_failed']],
    ];

    /** @return array<string, array{0: string, 1: string}> */
    public static function eventBadges(): array
    {
        return self::EVENTS;
    }

    /** @return array<string, string> */
    public static function moduleOptions(): array
    {
        return array_map(fn (array $g) => $g[0], self::MODULE_GROUPS);
    }

    /** @return string[]|null */
    public static function moduleLogNames(string $module): ?array
    {
        return self::MODULE_GROUPS[$module][1] ?? null;
    }

    public function moduleLabel(?string $logName): string
    {
        foreach (self::MODULE_GROUPS as [$label, $names]) {
            if (in_array($logName, $names, true)) {
                return $label;
            }
        }

        return $this->logName($logName);
    }

    /** @return array<string, string> */
    public static function eventGroupOptions(): array
    {
        return array_map(fn (array $g) => $g[0], self::EVENT_GROUPS);
    }

    /** @return string[]|null */
    public static function eventGroupEvents(string $group): ?array
    {
        return self::EVENT_GROUPS[$group][1] ?? null;
    }

    public function event(?string $event): array
    {
        return self::EVENTS[$event] ?? [$event ?? '-', 'secondary'];
    }

    public function logName(?string $name): string
    {
        return self::LOG_NAMES[$name] ?? $name ?? '-';
    }

    public function subjectType(?string $type): string
    {
        return $type ? (self::SUBJECTS[class_basename($type)] ?? class_basename($type)) : '-';
    }

    /** Mã hiển thị của đối tượng: ưu tiên subject_code, sau đó username (cho Tài khoản/Xác thực), bỏ qua #id nội bộ. */
    public function subjectCode(ActivityLog $log): ?string
    {
        $code = $log->properties->get('subject_code');
        if (filled($code)) {
            return (string) $code;
        }

        $username = $log->properties->get('username');
        if (filled($username)) {
            return (string) $username;
        }

        if ($log->subject_type === \App\Models\Master\Account::class
            && $log->subject_id
            && (int) $log->subject_id === (int) $log->causer_id
            && filled($log->causer?->username)) {
            return (string) $log->causer->username;
        }

        return null;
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
                    'old'     => self::OVERRIDES[$old[$permission] ?? 'default'] ?? '-',
                    'new'     => self::OVERRIDES[$value] ?? '-',
                    'changed' => true,
                ];
            }

            return $rows;
        }

        foreach (array_keys($new + $old) as $field) {
            if (preg_match(self::SENSITIVE, $field)) {
                continue;
            }

            $oldVal = $this->value($field, $old[$field] ?? null, $log->subject_type, $log->subject_id);
            $newVal = $this->value($field, $new[$field] ?? null, $log->subject_type, $log->subject_id);

            if ($oldVal === '-' && $newVal === '-') {
                continue;
            }

            $rows[] = [
                'label'   => $this->label($field),
                'old'     => $oldVal,
                'new'     => $newVal,
                'changed' => ($old[$field] ?? null) != ($new[$field] ?? null),
            ];
        }

        return $rows;
    }

    private function label(string $field): string
    {
        return self::FIELDS[$field] ?? $field;
    }

    private function value(string $field, mixed $value, ?string $type, ?int $subjectId = null): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '-';
        }

        if (is_array($value)) {
            if ($field === 'detail_ids') {
                return $this->formatStocktakeDetails($value, $subjectId);
            }

            if ($field === 'selectedLocations') {
                return $this->formatSelectedLocations($value);
            }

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

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            if (Str::endsWith($field, '_at')) {
                return Carbon::parse($value)->setTimezone(config('app.timezone'))->format('d/m/Y H:i:s');
            }
            if (Str::endsWith($field, ['_date', 'date'])) {
                return Carbon::parse($value)->setTimezone(config('app.timezone'))->format('d/m/Y');
            }
        }

        return is_bool($value) ? ($value ? 'Có' : 'Không') : (string) $value;
    }

    private function formatStocktakeDetails(array $ids, ?int $checkId = null): string
    {
        $intIds = array_values(array_filter(array_map('intval', $ids), fn (int $id) => $id > 0));
        if ($intIds === []) {
            return '-';
        }

        $positions = [];
        if ($checkId) {
            $allIds = DB::table('inventory_check_detail')
                ->where('inventory_check_id', $checkId)
                ->orderBy('id')
                ->pluck('id');

            foreach ($allIds as $idx => $detailId) {
                $positions[(int) $detailId] = $idx + 1;
            }
        }

        $labels = [];
        foreach ($intIds as $idx => $id) {
            $labels[] = 'Dòng ' . ($positions[$id] ?? ($idx + 1));
        }

        return implode(', ', $labels);
    }

    private function formatSelectedLocations(array $items): string
    {
        $names = [];
        foreach ($items as $item) {
            $loc = is_array($item) ? ($item['location_id'] ?? null) : $item;
            if ($loc === null || $loc === '') {
                continue;
            }
            $names[] = $this->value('location_id', $loc, null);
        }

        return $names !== [] ? implode(', ', $names) : '-';
    }

    private function relatedName(string $model, int $id): string
    {
        $row = $model::query()->find($id);

        return $row ? (string) ($row->name ?? $row->code ?? "#{$id}") : "#{$id}";
    }
}
