{{--
    Hàng đầu trang.
    Index (không title):  chỉ nhóm nút, căn phải.
    Chi tiết / form:      h4 + badge (+ subtitle tùy chọn) bên trái, nhóm nút bên phải.
--}}
@props(['title' => null, 'subtitle' => null])

<div {{ $attributes->class([
    'd-flex flex-wrap align-items-center gap-2 mb-4',
    'justify-content-between' => filled($title),
    'justify-content-end' => blank($title),
]) }}>
    @if (filled($title))
        <div>
            <h4 class="mb-0 fw-semibold d-flex flex-wrap align-items-center gap-2">
                {{ $title }}
                {{ $badge ?? '' }}
            </h4>
            @if (filled($subtitle))
                <small class="text-body-secondary">{{ $subtitle }}</small>
            @endif
        </div>
    @endif

    @isset($actions)
        <div class="d-flex flex-wrap gap-2">{{ $actions }}</div>
    @endisset
</div>
