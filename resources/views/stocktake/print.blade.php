@php
    $hasQty      = in_array($inventoryCheck->check_type, [\App\Enums\InventoryCheckType::Quantity, \App\Enums\InventoryCheckType::Both], true);
    $hasLoc      = in_array($inventoryCheck->check_type, [\App\Enums\InventoryCheckType::Location, \App\Enums\InventoryCheckType::Both], true);
    $showActual  = in_array($inventoryCheck->status, [\App\Enums\InventoryCheckStatus::Adjusting, \App\Enums\InventoryCheckStatus::Completed], true);
    $creatorEmp  = $inventoryCheck->createdBy?->employee;
    $printerName = current_printer_name();
    $totalSystem = (float) $details->sum('system_qty');
    $totalActual = (float) $details->whereNotNull('actual_qty')->sum('actual_qty');
    $cols        = 9 + ($showSystem ? 1 : 0) + ($hasQty ? 1 : 0) + ($hasLoc ? 1 : 0);
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Phiếu kiểm kê - {{ $inventoryCheck->code }}</title>
    <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    @page {
        size: A4 landscape;
        margin: 10mm 10mm 14mm;
        @bottom-right { content: "Trang " counter(page) "/" counter(pages); font-size: 10px; color: #444; }
        @bottom-left { content: "{{ $inventoryCheck->code }}"; font-size: 10px; color: #444; }
    }
    body { font-family: 'Segoe UI', Arial, sans-serif; font-size: 11.5px; line-height: 1.4; color: #111; background: #fff; padding: 14px; }
    .no-print { display: flex; justify-content: flex-end; gap: 8px; margin-bottom: 12px; }
    .no-print button { padding: 6px 14px; font-size: 12.5px; font-weight: 600; border-radius: 5px; cursor: pointer; border: 1px solid #285658; background: #285658; color: #fff; }
    .no-print button.btn-close-win { background: #fff; color: #333; border-color: #bbb; }
    .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #285658; padding-bottom: 10px; margin-bottom: 12px; }
    .brand { display: flex; align-items: center; gap: 10px; }
    .brand img { height: 34px; width: auto; }
    .company { font-size: 15px; font-weight: 700; text-transform: uppercase; color: #285658; }
    .company-sub { font-size: 11px; color: #555; }
    .doc-heading { text-align: right; }
    h1 { font-size: 19px; text-transform: uppercase; letter-spacing: 0.4px; }
    .doc-code { font-size: 13px; font-weight: 700; color: #285658; font-family: Consolas, monospace; margin-top: 2px; }
    .meta { display: grid; grid-template-columns: repeat(3, 1fr); gap: 5px 18px; margin-bottom: 12px; padding: 8px 10px; background: #f8f9fa; border: 1px solid #d5d9df; border-radius: 4px; overflow-wrap: anywhere; }
    .meta-wide { grid-column: 1 / -1; }
    .meta-label { color: #555; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    thead { display: table-header-group; }
    tfoot { display: table-row-group; }
    tr { break-inside: avoid; }
    th, td { border: 1px solid #666; padding: 4px 5px; vertical-align: top; overflow-wrap: anywhere; }
    th { background: #eef1f4; font-size: 10.5px; font-weight: 700; text-align: center; }
    tfoot td { background: #f8f9fa; font-weight: 700; }
    .num { text-align: right; white-space: nowrap; overflow-wrap: normal; font-variant-numeric: tabular-nums; }
    .center { text-align: center; }
    .mono { font-family: Consolas, monospace; font-size: 10.5px; }
    .bold { font-weight: 600; }
    .sub { font-size: 10px; color: #444; margin-top: 2px; }
    .write { min-height: 26px; }
    .signatures { display: grid; grid-auto-flow: column; grid-auto-columns: 1fr; gap: 10px; margin-top: 18px; text-align: center; break-inside: avoid; }
    .sig-title { font-weight: 700; font-size: 11.5px; }
    .sig-note { font-size: 10px; font-style: italic; color: #555; margin-bottom: 56px; }
    .sig-name { font-weight: 600; }
    .printed { display: flex; justify-content: space-between; font-size: 10px; color: #555; margin-top: 14px; border-top: 1px dashed #ccc; padding-top: 6px; }
    @media print { body { padding: 0; } .no-print { display: none; } }
    </style>
</head>
<body>
<div class="no-print">
    <button type="button" class="btn-close-win" onclick="window.close()">Đóng</button>
    <button type="button" onclick="window.print()">In phiếu</button>
</div>

<div class="header">
    <div class="brand">
        <img src="{{ asset('images/MENT.ico') }}" alt="MenT WMS">
        <div>
            <div class="company">MenT Automation</div>
            <div class="company-sub">MenT WMS - Hệ thống quản lý kho</div>
        </div>
    </div>
    <div class="doc-heading">
        <h1>Phiếu kiểm kê</h1>
        <div class="doc-code">{{ $inventoryCheck->code }}</div>
    </div>
</div>

<div class="meta">
    <div>
        <span class="meta-label">Ngày kiểm kê:</span>
        <strong>{{ format_date($inventoryCheck->check_date) }}</strong>
    </div>
    <div>
        <span class="meta-label">Trạng thái:</span>
        <strong>{{ $inventoryCheck->status->label() }}</strong>
    </div>
    <div>
        <span class="meta-label">Phạm vi:</span>
        <strong>{{ $inventoryCheck->check_scope?->label() ?? '-' }}</strong>
    </div>
    <div>
        <span class="meta-label">Loại kiểm kê:</span>
        <strong>{{ $inventoryCheck->check_type?->label() ?? '-' }}</strong>
    </div>
    <div>
        <span class="meta-label">Người lập:</span>
        <strong>{{ $creatorEmp ? $creatorEmp->name . ($creatorEmp->code ? " ({$creatorEmp->code})" : '') : '-' }}</strong>
    </div>
    <div>
        <span class="meta-label">Ngày lập phiếu:</span>
        <strong>{{ format_date($inventoryCheck->created_at, 'd/m/Y H:i') }}</strong>
    </div>
    @if($inventoryCheck->purpose)
    <div class="meta-wide">
        <span class="meta-label">Mục đích:</span>
        <strong>{{ $inventoryCheck->purpose }}</strong>
    </div>
    @endif
    @if($assigneeLabel)
    <div class="meta-wide">
        <span class="meta-label">Người đếm:</span>
        <strong>{{ $assigneeLabel }}</strong>
    </div>
    @endif
    @if($inventoryCheck->note)
    <div class="meta-wide">
        <span class="meta-label">Ghi chú:</span>
        {{ $inventoryCheck->note }}
    </div>
    @endif
</div>

<table>
    <thead>
        <tr>
            <th style="width:3%">STT</th>
            <th style="width:10%">Vị trí</th>
            <th style="width:10%">Mã MenT</th>
            <th style="width:18%">Tên vật tư &amp; TSKT</th>
            <th style="width:5%">ĐVT</th>
            <th style="width:5%">Lô</th>
            <th style="width:9%">Sê-ri</th>
            <th style="width:10%">Người đếm</th>
            @if($showSystem)<th style="width:7%">Tồn hệ thống</th>@endif
            @if($hasQty)<th style="width:7%">SL thực tế</th>@endif
            @if($hasLoc)<th style="width:9%">Vị trí thực tế</th>@endif
            <th style="width:7%">Ghi chú</th>
        </tr>
    </thead>
    <tbody>
        @forelse($details as $detail)
        <tr>
            <td class="center bold">{{ $loop->iteration }}</td>
            <td>{{ $detail->systemLocation ? ($detail->systemLocation->name ?: $detail->systemLocation->code) : '-' }}</td>
            <td class="mono bold">{{ $detail->product?->code ?? '-' }}</td>
            <td>
                <div class="bold">{{ $detail->product?->name ?? '-' }}</div>
                @if($detail->product?->specification)
                    <div class="sub">TSKT: {{ $detail->product->specification }}</div>
                @endif
            </td>
            <td class="center">{{ $detail->uom?->name ?? '-' }}</td>
            <td class="center bold">{{ $detail->lot?->lot_number ?? $detail->lot?->lot_code ?? '-' }}</td>
            <td class="mono">{{ $detail->serial?->serial_number ?? '-' }}</td>
            <td>
                @if($detail->assignment)
                    <div>{{ $detail->assignment->name }}</div>
                    @if($detail->assignment->code)<div class="sub mono">{{ $detail->assignment->code }}</div>@endif
                @else
                    -
                @endif
            </td>
            @if($showSystem)
                <td class="num bold">{{ format_qty($detail->system_qty, 3, '0') }}</td>
            @endif
            @if($hasQty)
                <td class="num bold write">{{ $showActual && $detail->actual_qty !== null ? format_qty($detail->actual_qty, 3, '0') : '' }}</td>
            @endif
            @if($hasLoc)
                <td class="write">{{ $showActual && $detail->actualLocation ? ($detail->actualLocation->name ?: $detail->actualLocation->code) : '' }}</td>
            @endif
            <td class="write">{{ filled($detail->note) ? $detail->note : '' }}</td>
        </tr>
        @empty
        <tr>
            <td colspan="{{ $cols }}" class="center">Không có dòng kiểm kê.</td>
        </tr>
        @endforelse
    </tbody>
    @if($details->isNotEmpty())
    <tfoot>
        <tr>
            <td colspan="8" class="num">Tổng cộng ({{ $details->count() }} dòng):</td>
            @if($showSystem)<td class="num">{{ format_qty($totalSystem, 3, '0') }}</td>@endif
            @if($hasQty)<td class="num">{{ $showActual ? format_qty($totalActual, 3, '0') : '' }}</td>@endif
            @if($hasLoc)<td></td>@endif
            <td></td>
        </tr>
    </tfoot>
    @endif
</table>

<div class="signatures">
    <div>
        <div class="sig-title">Người lập phiếu</div>
        <div class="sig-note">(Ký, ghi rõ họ tên)</div>
        <div class="sig-name">{{ $creatorEmp?->name }}</div>
    </div>
    <div>
        <div class="sig-title">Người đếm</div>
        <div class="sig-note">(Ký, ghi rõ họ tên)</div>
        <div class="sig-name">{{ $assigneeLabel && $assigneeLabel !== 'Chưa giao người đếm' ? $assigneeLabel : '' }}</div>
    </div>
    <div>
        <div class="sig-title">Thủ kho</div>
        <div class="sig-note">(Ký, ghi rõ họ tên)</div>
        <div class="sig-name"></div>
    </div>
    <div>
        <div class="sig-title">Người duyệt</div>
        <div class="sig-note">(Ký, ghi rõ họ tên)</div>
        <div class="sig-name"></div>
    </div>
</div>

<div class="printed">
    <span>Người in: {{ $printerName }}</span>
    <span>In lúc {{ now()->format('d/m/Y H:i') }}</span>
</div>

<script>
window.addEventListener('load', () => window.print());
</script>
</body>
</html>
