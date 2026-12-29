@props([
    'id',
    'title' => 'Thông tin',
    'titleId' => null,
    'wide' => true,
    'placement' => 'end',
])

@php
    $resolvedTitleId = $titleId ?? "{$id}Label";
@endphp

<div {{ $attributes->class([
    'offcanvas',
    "offcanvas-{$placement}",
    'wms-offcanvas-wide' => $wide,
]) }} tabindex="-1" id="{{ $id }}" aria-labelledby="{{ $resolvedTitleId }}">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title fw-semibold" id="{{ $resolvedTitleId }}">{{ $title }}</h5>
        <button type="button" class="btn-close" data-coreui-dismiss="offcanvas" aria-label="Đóng"></button>
    </div>

    <div class="offcanvas-body">
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="offcanvas-footer border-top px-3 py-2 d-flex justify-content-end gap-2 bg-body">
            {{ $footer }}
        </div>
    @endisset
</div>
