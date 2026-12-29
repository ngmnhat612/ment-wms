@props([
    'value' => null,
    'type' => 'neutral',
    'sign' => false,
    'decimals' => 3,
    'empty' => '-',
])

@php
    $colorClass = match ($type) {
        'in' => 'text-success',
        'out' => 'text-warning',
        'primary' => 'text-primary',
        'danger' => 'text-danger',
        'muted' => 'text-body-secondary',
        default => null,
    };

    $formatted = format_qty($value, (int) $decimals, $empty);
    $prefix = '';

    if ($sign && $formatted !== $empty && is_numeric($value) && (float) $value > 0) {
        $prefix = match ($type) {
            'in' => '+',
            'out' => '-',
            default => '',
        };
    }
@endphp

<span {{ $attributes->class(['fw-semibold', 'wms-tabular', $colorClass]) }}>{{ $prefix }}{{ $formatted }}</span>
