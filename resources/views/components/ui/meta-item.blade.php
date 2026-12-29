@props([
    'label',
    'value' => null,
    'empty' => '-',
])

<div {{ $attributes }}>
    <span class="wms-meta-label">{{ $label }}</span>
    <div class="wms-meta-value">
        @if ($slot->isNotEmpty())
            {{ $slot }}
        @else
            {{ filled($value) ? $value : $empty }}
        @endif
    </div>
</div>
