{{--
    Form lọc (GET). Chỉ render form, đặt trong card-header hoặc card-body.
    Slot mặc định: các ô lọc, mỗi ô bọc trong col-*. Slot actions: nút thêm (vd. Xuất Excel).
--}}
@props(['title' => null, 'action' => null, 'resetUrl' => null])

@php
    $action ??= url()->current();
    $isFiltered = collect(request()->query())->except(['page', 'sort', 'dir'])->filter(fn ($v) => filled($v))->isNotEmpty();
@endphp

<form method="GET" action="{{ $action }}" {{ $attributes->class('d-flex flex-wrap align-items-end gap-3') }}>
    @if (filled($title))
        <span class="fw-semibold text-nowrap align-self-center">{{ $title }}</span>
    @endif

    <div class="flex-grow-1">
        <div class="row g-2 align-items-end">{{ $slot }}</div>
    </div>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary">
            <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-filter') }}"></use></svg>Lọc
        </button>
        @if ($isFiltered)
            <a href="{{ $resetUrl ?? $action }}" class="btn btn-outline-secondary">Xóa lọc</a>
        @endif
        {{ $actions ?? '' }}
    </div>
</form>
