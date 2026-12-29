<?php

namespace App\Services\StockRequest;

use App\Enums\ActiveStatus;
use App\Models\Inventory\Lot;
use App\Models\Master\Employee;
use App\Models\Master\Product;
use App\Models\Master\Uom;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class StockRequestExcelReader
{
    public const IN_COLUMNS = [
        'reference_no' => ['Số PO/CU', 'text', 100],
        'received_date' => ['Ngày về', 'date'],
        'product_code' => ['Mã MenT', 'text', 50],
        'new_product_code' => ['Mã mới', 'code', 50],
        'product_name' => ['Tên vật tư', 'text', 200],
        'product_specification' => ['TSKT', 'text', 500],
        'uom_name' => ['ĐVT', 'text', 50],
        'brand_name' => ['Hãng', 'text', 200],
        'quantity' => ['SL', 'number'],
        'lot_number' => ['Lô', 'int'],
        'qc_date' => ['Ngày QC', 'date'],
        'qc_employee_id' => ['Người QC', 'employee'],
        'qc_result' => ['Kết quả QC', 'text', 100],
        'solution' => ['Hướng khắc phục', 'text', 500],
        'note' => ['Ghi chú', 'text', 500],
        'requester_id' => ['Người yêu cầu', 'employee'],
    ];

    public const OUT_COLUMNS = [
        'issue_date' => ['Ngày xuất', 'date'],
        'product_code' => ['Mã vật tư', 'text', 50],
        'quantity' => ['SL', 'number'],
        'actual_qty' => ['Thực xuất', 'number'],
        'receiver_id' => ['Người nhận', 'employee'],
        'sn_code' => ['Mã dự án', 'text', 50],
        'lot_number' => ['Số Lô', 'int'],
        'serial_number' => ['Sê-ri', 'serials', 500],
        'note' => ['Ghi chú', 'text', 500],
    ];

    public function maxRows(array $columns): int
    {
        return max(1, intdiv((int) ini_get('max_input_vars') - 10, count($columns)));
    }

    public function read(UploadedFile $file, array $columns): array
    {
        try {
            $sheet = Excel::toArray(new \stdClass, $file)[0] ?? [];
        } catch (\Throwable $e) {
            report($e);
            throw new DomainException('Không đọc được file. Hãy dùng file Excel theo mẫu.');
        }

        $positions = [];
        $headers = array_map(fn ($h) => $this->normalize($h), $sheet[0] ?? []);

        foreach ($columns as $key => [$label]) {
            $position = array_search($this->normalize($label), $headers, true);

            if ($position === false) {
                throw new DomainException("File thiếu cột \"{$label}\". Hãy tải lại file mẫu.");
            }

            $positions[$key] = $position;
        }

        $rawRows = [];

        foreach (array_slice($sheet, 1) as $line) {
            $raw = array_map(fn ($p) => $line[$p] ?? null, $positions);

            if (array_filter($raw, fn ($v) => trim((string) $v) !== '')) {
                $rawRows[] = $raw;
            }
        }

        if (! $rawRows) {
            throw new DomainException('File không có dòng dữ liệu nào.');
        }

        if (count($rawRows) > $this->maxRows($columns)) {
            throw new DomainException('File vượt quá '.$this->maxRows($columns).' dòng cho một phiếu. Hãy tách thành nhiều file.');
        }

        $codesToLookup = array_values(array_unique(array_filter(array_merge(
            array_map(fn ($r) => trim((string) ($r['product_code'] ?? '')), $rawRows),
            array_map(fn ($r) => strtoupper(trim((string) ($r['new_product_code'] ?? ''))), $rawRows),
        ))));

        $products = $codesToLookup
            ? Product::with('uom')
                ->whereIn('code', $codesToLookup)
                ->get()
                ->keyBy(fn (Product $p) => mb_strtolower($p->code))
            : collect();
        $employees = Employee::all(['id', 'code', 'name']);
        $activeUoms = Uom::where('status', ActiveStatus::Active->value)
            ->pluck('name')
            ->mapWithKeys(fn ($name) => [mb_strtolower(trim($name)) => $name]);

        $isInRequest = isset($columns['received_date']);
        $existingLots = ($isInRequest && $products->isNotEmpty())
            ? Lot::whereIn('product_id', $products->pluck('id')->all())
                ->get(['product_id', 'lot_number'])
                ->map(fn (Lot $l) => $l->product_id.':'.$l->lot_number)
                ->flip()
                ->all()
            : [];

        $seenNewCodes = [];
        $seenLots = [];
        $result = [];

        foreach ($rawRows as $idx => $raw) {
            $parsed = $this->row($raw, $columns, $products, $employees, $activeUoms);
            $newCode = $parsed['values']['new_product_code'] ?? '';

            if ($newCode !== '' && ! isset($parsed['errors']['new_product_code'])) {
                $key = strtoupper($newCode);
                $name = trim((string) ($parsed['values']['product_name'] ?? ''));
                $uom = trim((string) ($parsed['values']['uom_name'] ?? ''));

                if (isset($seenNewCodes[$key])) {
                    $prev = $seenNewCodes[$key];
                    if (
                        mb_strtolower($prev['name']) !== mb_strtolower($name)
                        || mb_strtolower($prev['uom']) !== mb_strtolower($uom)
                    ) {
                        $parsed['errors']['new_product_code'] =
                            "Mã mới \"{$newCode}\" trùng với dòng {$prev['line']} nhưng khác Tên vật tư hoặc ĐVT.";
                    }
                } else {
                    $seenNewCodes[$key] = ['line' => $idx + 1, 'name' => $name, 'uom' => $uom];
                }
            }

            if ($isInRequest && ($parsed['values']['lot_number'] ?? '') !== '' && ! isset($parsed['errors']['lot_number'])) {
                $lotInt = (int) $parsed['values']['lot_number'];
                $pCode = trim((string) ($parsed['values']['product_code'] ?? ''));
                $itemKey = strtoupper($pCode !== '' ? $pCode : $newCode);

                if ($pCode !== '') {
                    $prod = $products->get(mb_strtolower($pCode));
                    if ($prod && isset($existingLots[$prod->id.':'.$lotInt])) {
                        $parsed['errors']['lot_number'] =
                            "Số Lô \"{$lotInt}\" của vật tư \"{$prod->code}\" đã tồn tại trong kho.";
                    }
                }

                if ($itemKey !== '' && ! isset($parsed['errors']['lot_number'])) {
                    $lotSeenKey = $itemKey.':'.$lotInt;
                    if (isset($seenLots[$lotSeenKey])) {
                        $parsed['errors']['lot_number'] =
                            "Số Lô \"{$lotInt}\" bị trùng với dòng {$seenLots[$lotSeenKey]} (cùng vật tư).";
                    } else {
                        $seenLots[$lotSeenKey] = $idx + 1;
                    }
                }
            }

            $result[] = $parsed;
        }

        return $result;
    }

    private function row(array $raw, array $columns, $products, $employees, $activeUoms): array
    {
        $values = $errors = [];

        foreach ($columns as $key => $column) {
            [$label, $type] = $column;
            $input = trim((string) $raw[$key]);
            $values[$key] = $input;

            if ($input === '') {
                continue;
            }

            if ($type === 'code') {
                $upper = strtoupper($input);
                if (mb_strlen($upper) > $column[2]) {
                    $upper = mb_substr($upper, 0, $column[2]);
                    $errors[$key] = "{$label}: đã cắt còn {$column[2]} ký tự.";
                }
                if (! preg_match('/^[A-Z0-9]+$/', $upper)) {
                    $errors[$key] = "{$label}: chỉ gồm chữ cái không dấu và chữ số.";
                }
                $values[$key] = $upper;
            } elseif ($type === 'text' && mb_strlen($input) > $column[2]) {
                $values[$key] = mb_substr($input, 0, $column[2]);
                $errors[$key] = "{$label}: đã cắt còn {$column[2]} ký tự.";
            } elseif ($type === 'serials') {

                $serials = array_values(array_unique(array_filter(
                    array_map('trim', preg_split('/\s*,\s*/', $input)),
                    fn ($s) => $s !== ''
                )));
                $joined = implode(' ', $serials);

                if (mb_strlen($joined) > $column[2]) {
                    $joined = mb_substr($joined, 0, $column[2]);
                    $errors[$key] = "{$label}: đã cắt còn {$column[2]} ký tự.";
                }

                $values[$key] = $joined;
            } elseif ($type === 'date') {
                $values[$key] = $this->date($raw[$key]);

                if ($values[$key] === '') {
                    $errors[$key] = "{$label}: \"{$input}\" không phải ngày hợp lệ (dd/mm/yyyy).";
                }
            } elseif ($type === 'number' || $type === 'int') {
                $valid = is_numeric($input) && $input >= 0
                    && ($type === 'number' || ((float) $input >= 1 && floor((float) $input) == (float) $input));
                $values[$key] = $valid ? $input + 0 : '';

                if (! $valid) {
                    $errors[$key] = "{$label}: \"{$input}\" không phải số hợp lệ.";
                }
            } elseif ($type === 'employee') {
                $needle = mb_strtolower($input);
                $matches = $employees->filter(fn ($e) => in_array($needle, [
                    mb_strtolower($e->code), mb_strtolower("{$e->code} - {$e->name}"),
                ], true));

                if ($matches->isEmpty()) {
                    $matches = $employees->filter(fn ($e) => mb_strtolower($e->name) === $needle);
                }

                $employee = $matches->count() === 1 ? $matches->first() : null;
                $values[$key] = $employee?->id ?? '';
                $values[$key.'_label'] = $employee ? "{$employee->code} - {$employee->name}" : $input;

                if (! $employee) {
                    $errors[$key] = "{$label}: không xác định được nhân viên \"{$input}\".";
                }
            }
        }

        $product = $products->get(mb_strtolower($values['product_code']));

        if ($product) {
            $values['product_code'] = $product->code;
            $values['product_name'] = $product->name;
            $values['uom_name'] = $product->uom->name ?? '';

            if (isset($columns['product_specification'])) {
                $values['product_specification'] = (string) $product->specification;
            }
        } elseif ($values['product_code'] !== '') {
            $errors['product_code'] = "Mã \"{$values['product_code']}\" chưa có trong danh mục vật tư.";
        }

        if (($values['new_product_code'] ?? '') !== '' && $values['product_code'] !== '') {
            $errors['new_product_code'] = "Đã có Mã MenT nên bỏ Mã mới \"{$values['new_product_code']}\".";
            $values['new_product_code'] = '';
        } elseif (($values['new_product_code'] ?? '') !== '' && $products->has(mb_strtolower($values['new_product_code']))) {
            $errors['new_product_code'] = "Mã mới \"{$values['new_product_code']}\" đã tồn tại trong danh mục vật tư.";
        }

        if (($values['uom_name'] ?? '') !== '' && $activeUoms->has(mb_strtolower($values['uom_name']))) {
            $values['uom_name'] = $activeUoms->get(mb_strtolower($values['uom_name']));
        }

        $required = isset($columns['received_date'])
            ? ['product_name', 'uom_name', 'quantity', 'received_date']
            : ['product_code', 'quantity', 'lot_number'];

        foreach ($required as $key) {
            if (($values[$key] ?? '') === '' && ! isset($errors[$key])) {
                $errors[$key] = "{$columns[$key][0]}: còn trống.";
            }
        }

        if ($values['quantity'] !== '' && $values['quantity'] < 0.001) {
            $errors['quantity'] = 'SL phải lớn hơn 0.';
        }

        if (($values['serial_number'] ?? '') !== '' && (int) ($product?->tracking_type?->value ?? 1) !== 2) {
            $errors['serial_number'] = "Vật tư không quản lý theo sê-ri nên bỏ \"{$values['serial_number']}\".";
            $values['serial_number'] = '';
        }

        return ['values' => $values, 'errors' => $errors];
    }

    private function date(mixed $value): string
    {
        if (is_numeric($value)) {
            return $value > 20000 && $value < 80000
                ? ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d')
                : '';
        }

        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, trim((string) $value));
            } catch (\Throwable) {
                continue;
            }

            $errors = \DateTime::getLastErrors();

            if ($date && (! $errors || ! ($errors['warning_count'] + $errors['error_count'])) && $date->year >= 2000) {
                return $date->format('Y-m-d');
            }
        }

        return '';
    }

    private function normalize(mixed $header): string
    {
        return mb_strtolower(trim(str_replace('*', '', (string) $header)));
    }
}
