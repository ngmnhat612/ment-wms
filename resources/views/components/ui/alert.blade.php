@props([
    'type' => 'info',
    'dismissible' => false,
    'compact' => null,
    'icon' => null,
    'actionLabel' => null,
    'actionUrl' => null,
])

@php
    $isCompact = $compact ?? ! $dismissible;
    $iconName = $icon ?? match ($type) {
        'success' => 'cil-check-circle',
        'danger' => 'cil-warning',
        'warning' => $dismissible ? 'cil-bell' : 'cil-warning',
        default => 'cil-info',
    };
@endphp

<div {{ $attributes->class([
    'alert',
    "alert-{$type}",
    'py-2' => $isCompact,
    'alert-dismissible fade show' => $dismissible,
    'd-flex align-items-center gap-2' => ! $dismissible,
]) }} role="alert">
    @if ($dismissible)
        <x-ui.icon :name="$iconName" class="me-2" />
        {{ $slot }}
        @if (filled($actionLabel) && filled($actionUrl))
            <a href="{{ $actionUrl }}" class="alert-link ms-2">{{ $actionLabel }}</a>
        @endif
        <button type="button" class="btn-close" data-coreui-dismiss="alert" aria-label="Đóng"></button>
    @else
        <x-ui.icon :name="$iconName" class="flex-shrink-0" />
        <span>
            {{ $slot }}
            @if (filled($actionLabel) && filled($actionUrl))
                <a href="{{ $actionUrl }}" class="alert-link ms-2">{{ $actionLabel }}</a>
            @endif
        </span>
    @endif
</div>
