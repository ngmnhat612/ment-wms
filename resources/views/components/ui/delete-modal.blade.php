{{--
    Modal xác nhận xóa dùng chung.
    Cách mở chuẩn (khuyến nghị): nút có data-delete-trigger data-delete-id="..." data-delete-name="..." [data-delete-modal="deleteModal"]
    Vẫn giữ tương thích hàm confirmDelete(id, name, modalId = 'deleteModal').
    Slot (tùy chọn): nội dung cảnh báo thêm, hiện dưới câu hỏi xác nhận.
--}}
@props(['noun', 'base', 'id' => 'deleteModal'])

<div class="modal fade" id="{{ $id }}" tabindex="-1" data-delete-base="{{ $base }}">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <button type="button" class="btn-close" data-coreui-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body text-center px-4 pb-2">
                <svg class="icon icon-3xl text-danger mb-3">
                    <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-warning') }}"></use>
                </svg>
                <h6 class="fw-semibold mb-1">Xác nhận xóa</h6>
                <p class="text-body-secondary small {{ $slot->isEmpty() ? 'mb-3' : 'mb-0' }}">
                    Bạn có chắc muốn xóa {{ $noun }}<br>
                    <strong data-delete-name class="text-body"></strong>?
                </p>
                {{ $slot }}
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-coreui-dismiss="modal">Hủy</button>
                <form method="POST" class="d-inline" data-submit-loading="Đang xóa...">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-sm">Xóa</button>
                </form>
            </div>
        </div>
    </div>
</div>

@once
    @push('scripts')
    <script>
        function confirmDelete(id, name, modalId = 'deleteModal') {
            const el = document.getElementById(modalId);
            if (!el) return;
            el.querySelector('[data-delete-name]').textContent = name;
            el.querySelector('form').action = `${el.dataset.deleteBase}/${id}`;
            coreui.Modal.getOrCreateInstance(el).show();
        }
    </script>
    @endpush
@endonce
