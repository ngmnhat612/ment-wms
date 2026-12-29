
@props(['title' => null, 'action' => null, 'resetUrl' => null, 'active' => null])

@php
    $action ??= url()->current();
    $isFiltered = $active ?? collect(request()->query())
        ->except(['page', 'sort', 'dir'])
        ->filter(fn ($v) => filled($v))
        ->isNotEmpty();
@endphp

<form method="GET" action="{{ $action }}" {{ $attributes }}>
    <div class="wms-filter-layout">
        <div class="wms-filter-fields">
            @if (filled($title))
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="fw-semibold text-nowrap">{{ $title }}</span>
                    <div class="flex-grow-1 min-w-0">
                        <div class="row g-2 align-items-end">{{ $slot }}</div>
                    </div>
                </div>
            @else
                <div class="row g-2 align-items-end">{{ $slot }}</div>
            @endif
        </div>

        <div class="wms-filter-actions">
            <x-ui.filter-button :active="$isFiltered" :reset-url="$resetUrl ?? $action" />
            {{ $actions ?? '' }}
        </div>
    </div>

    @isset($extra)
        <div class="d-flex flex-wrap gap-2 mt-2 pt-2 border-top">
            {{ $extra }}
        </div>
    @endisset
</form>
