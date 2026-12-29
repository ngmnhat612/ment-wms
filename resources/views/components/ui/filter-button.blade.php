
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
