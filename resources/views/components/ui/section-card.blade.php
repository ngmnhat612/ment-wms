{{--
    Thẻ khối chuẩn cho trang chi tiết / form chứng từ (Thông tin phiếu, Chi tiết phiếu...).
    - flush: đặt true khi nội dung là table-responsive (áp dụng card-body p-0).
    - Slot actions: nhóm nút bên phải card-header.
    - Slot footer: chân card tùy chọn.
--}}
@props([
    'title',
    'icon' => null,
    'iconColor' => 'primary',
    'flush' => false,
    'bodyClass' => '',
])

<div {{ $attributes->class('card') }}>
    <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
        <span class="fw-semibold d-inline-flex align-items-center gap-2">
            @if ($icon)
                <svg class="icon text-{{ $iconColor }}">
                    <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#' . $icon) }}"></use>
                </svg>
            @endif
            {{ $title }}
        </span>
        @isset($actions)
            <div class="d-flex flex-wrap gap-2 align-items-center">{{ $actions }}</div>
        @endisset
    </div>

    <div class="card-body {{ $flush ? 'p-0' : '' }} {{ $bodyClass }}">
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="card-footer d-flex justify-content-between align-items-center py-2">
            {{ $footer }}
        </div>
    @endisset
</div>
