@props([
    'name',
    'size' => null,
])

@php
    $sizeClass = $size ? "icon-{$size}" : null;
@endphp

<svg {{ $attributes->class(['icon', $sizeClass]) }} aria-hidden="true">
    <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#' . $name) }}"></use>
</svg>
