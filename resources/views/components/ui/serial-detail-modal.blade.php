@props([
    'id' => 'serialDetailModal',
    'title' => 'Chi tiết Sê-ri',
    'showStatus' => false,
    'scrollable' => true,
])

<div class="modal fade"
     id="{{ $id }}"
     tabindex="-1"
     aria-labelledby="{{ $id }}Label"
     aria-hidden="true"
     data-wms-serial-modal
     data-show-status="{{ $showStatus ? '1' : '0' }}">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h6 class="modal-title fw-semibold" id="{{ $id }}Label">{{ $title }}</h6>
        <button type="button" class="btn-close" data-coreui-dismiss="modal" aria-label="Đóng"></button>
      </div>
      <div class="modal-body">
        <x-ui.alert type="info" class="mb-3"><strong data-serial-role="meta"></strong></x-ui.alert>
        <div data-serial-role="loading" class="text-center py-4 text-body-secondary">
          <div class="spinner-border spinner-border-sm me-2"></div> Đang tải...
        </div>
        <div data-serial-role="error" class="alert alert-danger small d-none mb-0"></div>
        <div data-serial-role="list" class="d-none">
          <div class="table-responsive {{ $scrollable ? 'wms-scroll-locations ' : '' }}border rounded" data-wms-datagrid="false">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th class="text-center col-idx">#</th>
                  <th>Sê-ri</th>
                  @if ($showStatus)
                    <th class="text-center col-status">Trạng thái</th>
                  @endif
                </tr>
              </thead>
              <tbody data-serial-role="tbody"></tbody>
            </table>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-coreui-dismiss="modal">Đóng</button>
      </div>
    </div>
  </div>
</div>
