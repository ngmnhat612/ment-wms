{{-- Thẻ số liệu chuẩn CoreUI Free Widget Card:
     - variant="solid" (mặc định): nền màu nổi (card text-white bg-*)
     - variant="icon": nền trắng + ô icon màu bên trái (CoreUI Widget Stats F)
     value: truyền chuỗi đã định dạng, vd. format_qty($total). --}}
@props(['label', 'value', 'color' => 'primary', 'icon' => null, 'href' => null, 'variant' => 'solid'])

@if ($variant === 'icon')
<div {{ $attributes->class('card h-100 overflow-hidden') }}>
    <div class="card-body p-0 d-flex align-items-center">
        @if ($icon)
            <div class="bg-{{ $color }} text-white p-4 me-3 align-self-stretch d-flex align-items-center flex-shrink-0">
                <svg class="icon icon-xl">
                    <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#' . $icon) }}"></use>
                </svg>
            </div>
        @endif
        <div class="py-2 pe-4">
            <div class="fs-6 fw-semibold text-{{ $color }} wms-stat-value">{{ $value }}</div>
            @if ($href)
                <a href="{{ $href }}" class="text-body-secondary text-uppercase fw-semibold small text-decoration-none stretched-link">{{ $label }}</a>
            @else
                <div class="text-body-secondary text-uppercase fw-semibold small">{{ $label }}</div>
            @endif
        </div>
    </div>
</div>
@else
<div {{ $attributes->class("card h-100 text-white bg-{$color} wms-stat-card") }}>
    <div class="card-body d-flex justify-content-between align-items-start gap-3">
        <div>
            <div class="fs-4 fw-semibold wms-stat-value">{{ $value }}</div>
            @if ($href)
                <a href="{{ $href }}" class="text-white text-opacity-75 text-decoration-none stretched-link">{{ $label }}</a>
            @else
                <div class="text-white text-opacity-75">{{ $label }}</div>
            @endif
        </div>
        @if ($icon)
            <svg class="icon icon-2xl text-white text-opacity-75 flex-shrink-0">
                <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#' . $icon) }}"></use>
            </svg>
        @endif
    </div>
</div>
@endif
