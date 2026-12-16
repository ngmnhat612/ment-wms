{{--
    Hàng đầu trang.
    Index (không title):  chỉ nhóm nút, căn phải.
    Chi tiết / form:      h4 + badge bên trái, nhóm nút bên phải.
--}}
@props(['title' => null])

<div {{ $attributes->class([
    'd-flex flex-wrap align-items-center gap-2 mb-4',
    'justify-content-between' => filled($title),
    'justify-content-end' => blank($title),
]) }}>
    @if (filled($title))
        <h4 class="mb-0 fw-semibold d-flex align-items-center gap-2">
            {{ $title }}
            {{ $badge ?? '' }}
        </h4>
    @endif

    @isset($actions)
        <div class="d-flex flex-wrap gap-2">{{ $actions }}</div>
    @endisset
</div>
