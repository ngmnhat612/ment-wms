<?php

use Illuminate\Support\Str;

if (! function_exists('truncate_text')) {

    function truncate_text(?string $value, int $limit = 100): string
    {
        return Str::limit($value ?? '-', $limit);
    }
}

if (! function_exists('format_qty')) {

    function format_qty(mixed $value, int $maxDecimals = 3, string $empty = '-'): string
    {
        if (! is_numeric($value) || ! is_finite((float) $value)) {
            return $empty;
        }

        $formatted = number_format((float) $value, max(0, $maxDecimals), '.', ',');

        return str_contains($formatted, '.') ? rtrim(rtrim($formatted, '0'), '.') : $formatted;
    }
}

if (! function_exists('format_date')) {

    function format_date(mixed $value, string $format = 'd/m/Y', string $empty = '-'): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format($format);
        }

        $iso = '/^(\d{4})-(\d{2})-(\d{2})(?:[ T](?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d(?:\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/';

        if (! is_string($value) || ! preg_match($iso, $value, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $empty;
        }

        $date = new DateTimeImmutable($value);

        if (! empty($m[4])) {
            $date = $date->setTimezone(new DateTimeZone(config('app.timezone')));
        }

        return $date->format($format);
    }
}

if (! function_exists('current_printer_name')) {

    function current_printer_name(): string
    {
        $employee = auth()->user()?->employee;

        if ($employee) {
            return $employee->name.($employee->code ? " ({$employee->code})" : '');
        }

        return auth()->user()?->username ?? '-';
    }
}
