<a href="{{ $templateUrl }}" class="btn btn-sm btn-secondary">
  <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-cloud-download') }}"></use></svg>
  Mẫu
</a>
<button type="button" class="btn btn-sm btn-success" id="excelImportBtn" onclick="document.getElementById('excelImportFile').click()">
  <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-cloud-upload') }}"></use></svg>
  Excel
</button>
{{-- Không đặt name để file không bị gửi kèm khi lưu phiếu --}}
<input type="file" id="excelImportFile" class="d-none" accept=".xlsx,.xls">
