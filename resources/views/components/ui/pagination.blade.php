{{-- Chân card phân trang. Dùng cuối card danh sách: <x-ui.pagination :paginator="$products" label="vật tư" />
     Mặc định 20 dòng/trang (đặt ở repository, không đặt trong view). Tự giữ query tìm kiếm/lọc/sắp xếp. --}}
@props(['paginator', 'label' => 'dòng'])

@if ($paginator->total() > 0)
    <div class="card-footer ui-pagination d-flex justify-content-between align-items-center py-2">
        <small class="text-body-secondary">
            Hiển thị <strong>{{ $paginator->firstItem() }}</strong>-<strong>{{ $paginator->lastItem() }}</strong>
            trong tổng số <strong>{{ $paginator->total() }}</strong> {{ $label }}
        </small>
        {{ $paginator->appends(request()->query())->links('pagination::bootstrap-5') }}
    </div>
@endif
