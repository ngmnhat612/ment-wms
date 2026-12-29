@props([
    'value' => null,
    'empty' => '-',
])

@if (filled($value) && (string) $value !== '-')
    <span {{ $attributes->class('fw-medium') }}>{{ $value }}</span>
@else
    <span {{ $attributes->class('text-body-secondary') }}>{{ $empty }}</span>
@endif
