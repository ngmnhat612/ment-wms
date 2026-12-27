{{-- Nhóm nút thao tác đồng bộ (btn-group btn-group-sm) trong cột Thao tác của bảng. --}}
<div {{ $attributes->class('btn-group btn-group-sm') }} role="group" aria-label="Thao tác">
    {{ $slot }}
</div>
