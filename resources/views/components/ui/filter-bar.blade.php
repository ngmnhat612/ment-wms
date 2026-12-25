{{--
    Form lọc Mẫu 2 (GET, dạng lưới có nhãn). Dùng cho trang có từ 4 bộ lọc trở lên
    (Vật tư, Tồn kho, Nhật ký, Yêu cầu, Nhập/Xuất, Kiểm kê, Báo cáo, Nhật ký hệ thống).
    - Slot mặc định: các ô lọc bọc trong col-*.
    - Slot actions (tùy chọn): nút thêm bên phải nút Lọc/Xóa lọc (vd. Xuất Excel, Xuất PDF).
    - Slot extra (tùy chọn): dòng phụ dưới lưới lọc (vd. nút chọn nhanh Hôm nay / Tuần này / Tháng này).
--}}
@props(['title' => null, 'action' => null, 'resetUrl' => null, 'active' => null])

@php
    $action ??= url()->current();
    $isFiltered = $active ?? collect(request()->query())
        ->except(['page', 'sort', 'dir'])
        ->filter(fn ($v) => filled($v))
        ->isNotEmpty();
@endphp

<form method="GET" action="{{ $action }}" {{ $attributes }}>
    <div class="d-flex flex-wrap align-items-end gap-3">
        @if (filled($title))
            <span class="fw-semibold text-nowrap align-self-center">{{ $title }}</span>
        @endif

        <div class="flex-grow-1">
            <div class="row g-2 align-items-end">{{ $slot }}</div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary">
                <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-filter') }}"></use></svg>Lọc
            </button>
            @if ($isFiltered)
                <a href="{{ $resetUrl ?? $action }}" class="btn btn-outline-secondary">Xóa lọc</a>
            @endif
            {{ $actions ?? '' }}
        </div>
    </div>

    @isset($extra)
        <div class="d-flex flex-wrap gap-2 mt-2 pt-2 border-top">
            {{ $extra }}
        </div>
    @endisset
</form>
