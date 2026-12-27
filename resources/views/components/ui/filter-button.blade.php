{{-- Nhóm nút lọc chuẩn (btn-group, chỉ icon):
     - Nút 1 (btn-primary): Lọc (cil-filter, gửi form).
     - Nút 2: Xóa lọc (cil-filter-x); đang lọc là btn-secondary (màu xám, bấm được), chưa lọc là btn-outline-secondary (outline, disabled).
     Dùng: <x-ui.filter-button :fields="['search', 'status']" :reset-url="route('master.category.index')" /> --}}
@props(['fields' => [], 'active' => null, 'resetUrl' => null])

@php
    $active ??= collect($fields)->contains(fn ($f) => filled(request($f)));
@endphp

<div {{ $attributes->class('btn-group') }} role="group" aria-label="Bộ lọc">
    <button type="submit" class="btn btn-primary" title="Lọc" aria-label="Lọc">
        <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-filter') }}"></use></svg>
    </button>

    @if ($active)
        <a href="{{ $resetUrl ?? url()->current() }}" class="btn btn-secondary" title="Xóa lọc" aria-label="Xóa lọc">
            <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-filter-x') }}"></use></svg>
        </a>
    @else
        <button type="button" class="btn btn-outline-secondary" disabled title="Xóa lọc" aria-label="Xóa lọc">
            <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-filter-x') }}"></use></svg>
        </button>
    @endif
</div>
