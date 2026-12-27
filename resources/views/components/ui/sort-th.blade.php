{{-- Tiêu đề cột sắp xếp: chỉ hiện mũi tên ↑/↓ khi đang sort; thao tác sắp xếp qua menu cột (⋮) hoặc bấm tiêu đề --}}
@props(['col', 'label', 'align' => null])

@php
    $dir = request('sort') === $col ? request('dir', '') : '';
    $next = match (true) {
        request('sort') !== $col => 'asc',
        $dir === 'asc' => 'desc',
        default => '',
    };
    $url = request()->fullUrlWithQuery(['sort' => $next === '' ? '' : $col, 'dir' => $next, 'page' => 1]);
    $ascUrl = request()->fullUrlWithQuery(['sort' => $col, 'dir' => 'asc', 'page' => 1]);
    $descUrl = request()->fullUrlWithQuery(['sort' => $col, 'dir' => 'desc', 'page' => 1]);
    $clearUrl = request()->fullUrlWithQuery(['sort' => '', 'dir' => '', 'page' => 1]);
    $icon = match ($dir) {
        'asc' => 'cil-arrow-top',
        'desc' => 'cil-arrow-bottom',
        default => null,
    };
    $alignClass = match ($align) {
        'end' => 'text-end',
        'center' => 'text-center',
        default => '',
    };
@endphp

<th {{ $attributes->class($alignClass) }}
    data-sort-active="{{ $dir }}"
    data-sort-asc-url="{{ $ascUrl }}"
    data-sort-desc-url="{{ $descUrl }}"
    data-sort-clear-url="{{ $clearUrl }}">
    <a href="{{ $url }}" class="text-decoration-none text-body d-inline-flex align-items-center">
        {{ $label }}
        @if ($icon)
            <svg class="icon icon-sm ms-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#' . $icon) }}"></use></svg>
        @endif
    </a>
</th>
