{{--
    Thanh lọc Mẫu 1 (gọn 1 dòng trong card-header, dùng cho danh mục 1–3 tiêu chí lọc).
    Tự động gắn nút <x-ui.filter-button> ở cuối form.
--}}
@props([
    'title',
    'action' => null,
    'fields' => [],
    'active' => null,
    'resetUrl' => null,
])

@php
    $action ??= url()->current();
@endphp

<div {{ $attributes->class('card-header d-flex align-items-center gap-2 flex-wrap') }}>
    <span class="fw-semibold flex-shrink-0">{{ $title }}</span>
    <form method="GET" action="{{ $action }}" class="wms-inline-filter">
        {{ $slot }}
        <x-ui.filter-button :fields="$fields" :active="$active" :reset-url="$resetUrl ?? $action" />
    </form>
</div>
