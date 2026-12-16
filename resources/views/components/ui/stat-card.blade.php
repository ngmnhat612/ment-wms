{{-- Thẻ số. value: truyền chuỗi đã định dạng, vd. format_qty($total). --}}
@props(['label', 'value', 'color' => 'primary', 'icon' => null, 'href' => null])

<div {{ $attributes->class("card h-100 border-start border-start-4 border-start-{$color}") }}>
    <div class="card-body d-flex align-items-center gap-3">
        @if ($icon)
            <svg class="icon icon-2xl text-{{ $color }}"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#' . $icon) }}"></use></svg>
        @endif
        <div>
            <div class="fs-5 fw-semibold text-{{ $color }}">{{ $value }}</div>
            @if ($href)
                <a href="{{ $href }}" class="small text-body-secondary text-decoration-none stretched-link">{{ $label }}</a>
            @else
                <div class="text-body-secondary small">{{ $label }}</div>
            @endif
        </div>
    </div>
</div>
