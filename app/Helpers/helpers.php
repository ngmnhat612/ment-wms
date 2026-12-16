<?php

if (! function_exists('truncate_text')) {
    /**
     * Rút gọn chuỗi văn bản, thêm dấu "..." nếu vượt quá độ dài cho phép.
     * Dùng chung cho các cột "Ghi chú", "Thông số kỹ thuật" ở index.blade các module master data.
     *
     * @param  string|null  $value
     * @param  int  $limit
     * @return string
     */
    function truncate_text(?string $value, int $limit = 100): string
    {
        return \Illuminate\Support\Str::limit($value ?? '-', $limit);
    }
}

if (! function_exists('format_qty')) {
    /**
     * Định dạng số lượng: phân cách nghìn ",", thập phân ".", bỏ số 0 thừa.
     * Trả về $empty khi giá trị null hoặc không phải số.
     */
    function format_qty(mixed $value, int $maxDecimals = 3, string $empty = '—'): string
    {
        if (! is_numeric($value) || ! is_finite((float) $value)) {
            return $empty;
        }

        $formatted = number_format((float) $value, max(0, $maxDecimals), '.', ',');

        return str_contains($formatted, '.') ? rtrim(rtrim($formatted, '0'), '.') : $formatted;
    }
}

if (! function_exists('format_date')) {
    /**
     * Định dạng ngày. Chỉ nhận DateTimeInterface hoặc chuỗi ISO (Y-m-d[ H:i[:s]]).
     * Chuỗi có múi giờ được đổi sang múi giờ của ứng dụng.
     * Trả về $empty khi giá trị null hoặc không hợp lệ.
     */
    function format_date(mixed $value, string $format = 'd/m/Y', string $empty = '—'): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format($format);
        }

        $iso = '/^(\d{4})-(\d{2})-(\d{2})(?:[ T](?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d(?:\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/';

        if (! is_string($value) || ! preg_match($iso, $value, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $empty;
        }

        $date = new \DateTimeImmutable($value);

        if (! empty($m[4])) {
            $date = $date->setTimezone(new \DateTimeZone(config('app.timezone')));
        }

        return $date->format($format);
    }
}
