{{-- Tiêu đề cột sắp xếp: bấm lần lượt tăng → giảm → bỏ sắp xếp --}}
@props(['col', 'label'])

@php
    $dir = request('sort') === $col ? request('dir', '') : '';
    $next = match (true) {
        request('sort') !== $col => 'asc',
        $dir === 'asc' => 'desc',
        default => '',
    };
    $url = request()->fullUrlWithQuery(['sort' => $next === '' ? '' : $col, 'dir' => $next, 'page' => 1]);
    $icon = match ($dir) {
        '' => 'cil-swap-vertical',
        'asc' => 'cil-sort-alpha-down',
        default => 'cil-sort-alpha-up',
    };
@endphp

<th {{ $attributes }}>
    <a href="{{ $url }}" class="text-decoration-none text-body d-inline-flex align-items-center">
        {{ $label }}
        <svg class="icon icon-sm ms-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#' . $icon) }}"></use></svg>
    </a>
</th>
