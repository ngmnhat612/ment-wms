{{--
    Form lọc Mẫu 2 (GET, dạng lưới). Dùng cho trang có từ 4 bộ lọc trở lên
    (Vật tư, Tồn kho, Nhật ký, Yêu cầu, Nhập/Xuất, Kiểm kê, Báo cáo, Nhật ký hệ thống).
    - Slot mặc định: các ô lọc bọc trong col-*.
    - Slot actions (tùy chọn): nút thêm bên phải nhóm nút lọc (vd. Xuất Excel, Xuất PDF).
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
    <div class="wms-filter-layout">
        <div class="wms-filter-fields">
            @if (filled($title))
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="fw-semibold text-nowrap">{{ $title }}</span>
                    <div class="flex-grow-1 min-w-0">
                        <div class="row g-2 align-items-end">{{ $slot }}</div>
                    </div>
                </div>
            @else
                <div class="row g-2 align-items-end">{{ $slot }}</div>
            @endif
        </div>

        <div class="wms-filter-actions">
            <x-ui.filter-button :active="$isFiltered" :reset-url="$resetUrl ?? $action" />
            {{ $actions ?? '' }}
        </div>
    </div>

    @isset($extra)
        <div class="d-flex flex-wrap gap-2 mt-2 pt-2 border-top">
            {{ $extra }}
        </div>
    @endisset
</form>
