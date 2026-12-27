{{--
    Thanh lọc Mẫu 1 (gọn 1 dòng trong card-header, dùng cho danh mục 1–3 tiêu chí lọc).
    Tự động gắn nút <x-ui.filter-button> ở cuối form.
--}}
@props([
    'title' => null,
    'action' => null,
    'fields' => [],
    'active' => null,
    'resetUrl' => null,
])

@php
    $action ??= url()->current();
@endphp

<div {{ $attributes->class('card-header') }}>
    <form method="GET" action="{{ $action }}" class="wms-filter-layout">
        <div class="wms-filter-fields">
            <div class="wms-inline-filter">
                @if (filled($title))
                    <span class="fw-semibold flex-shrink-0 me-auto">{{ $title }}</span>
                @endif
                {{ $slot }}
            </div>
        </div>

        <div class="wms-filter-actions">
            <x-ui.filter-button :fields="$fields" :active="$active" :reset-url="$resetUrl ?? $action" />
        </div>
    </form>
</div>
