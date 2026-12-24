<a href="{{ $templateUrl }}" class="btn btn-sm btn-outline-secondary">Tải mẫu</a>
<button type="button" class="btn btn-sm btn-outline-success" id="excelImportBtn" onclick="document.getElementById('excelImportFile').click()">Nhập Excel</button>
{{-- Không đặt name để file không bị gửi kèm khi lưu phiếu --}}
<input type="file" id="excelImportFile" class="d-none" accept=".xlsx,.xls">
