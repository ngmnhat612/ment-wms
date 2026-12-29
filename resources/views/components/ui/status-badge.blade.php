
@props(['status' => null, 'label' => null, 'color' => 'secondary'])

@php
    $badgeClass = $status !== null
        ? $status->badgeClass()
        : "badge bg-{$color}-subtle text-{$color} border border-{$color}-subtle";
    $badgeLabel = $status !== null
        ? $status->label()
        : ($label ?? $slot);
@endphp

<span {{ $attributes->merge(['class' => $badgeClass]) }}>{{ $badgeLabel }}</span>
