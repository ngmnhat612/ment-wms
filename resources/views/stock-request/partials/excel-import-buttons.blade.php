<x-ui.button variant="template" size="sm" :href="$templateUrl" />
<x-ui.button variant="excel-import" size="sm" id="excelImportBtn" onclick="document.getElementById('excelImportFile').click()" />

<input type="file" id="excelImportFile" class="d-none" accept=".xlsx,.xls">
