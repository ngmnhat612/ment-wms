{{-- Nút lọc cuối form tìm kiếm (GET), chỉ có biểu tượng.
     Chưa lọc: nút "Lọc" gửi form. Đang lọc: nút "Xóa lọc" đưa về trang không lọc.
     Dùng: <x-ui.filter-button :fields="['search', 'status']" :reset-url="route('master.category.index')" />
     - fields: tên các ô lọc; đang lọc khi có ít nhất một ô có giá trị (status "0" vẫn tính là có giá trị).
     - active: ghi đè khi điều kiện không chỉ là "ô có giá trị" (vd. :active="$direction || $search").
     - reset-url: mặc định là trang hiện tại không kèm query; truyền vào nếu cần giữ lại tham số (vd. khoảng ngày). --}}
@props(['fields' => [], 'active' => null, 'resetUrl' => null])

@php
    $active ??= collect($fields)->contains(fn ($f) => filled(request($f)));
@endphp

@if ($active)
    <a href="{{ $resetUrl ?? url()->current() }}" title="Xóa lọc" aria-label="Xóa lọc" {{ $attributes->class('btn btn-outline-secondary') }}>
        <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-filter-x') }}"></use></svg>
    </a>
@else
    <button type="submit" title="Lọc" aria-label="Lọc" {{ $attributes->class('btn btn-primary') }}>
        <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-filter') }}"></use></svg>
    </button>
@endif
