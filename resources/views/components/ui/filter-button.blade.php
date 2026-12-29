
@props(['fields' => [], 'active' => null, 'resetUrl' => null])

@php
    $active ??= collect($fields)->contains(fn ($f) => filled(request($f)));
@endphp

<div {{ $attributes->class('btn-group') }} role="group" aria-label="Bộ lọc">
    <button type="submit" class="btn btn-primary" title="Lọc" aria-label="Lọc">
        <x-ui.icon name="cil-filter" />
    </button>

    @if ($active)
        <a href="{{ $resetUrl ?? url()->current() }}" class="btn btn-secondary" title="Xóa lọc" aria-label="Xóa lọc">
            <x-ui.icon name="cil-filter-x" />
        </a>
    @else
        <button type="button" class="btn btn-outline-secondary" disabled title="Xóa lọc" aria-label="Xóa lọc">
            <x-ui.icon name="cil-filter-x" />
        </button>
    @endif
</div>
