<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Phiếu kiểm kê — {{ $inventoryCheck->code }}</title>
    <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    @page { size: A4 landscape; margin: 10mm; }
    body { font-family: 'Segoe UI', Arial, sans-serif; font-size: 12px; color: #1a1a1a; background: #fff; padding: 16px; }
    .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #333; padding-bottom: 10px; margin-bottom: 12px; }
    .company-name { font-size: 16px; font-weight: 700; text-transform: uppercase; letter-spacing: 1px; }
    .doc-title { text-align: right; }
    .doc-title h2 { font-size: 18px; font-weight: 700; text-transform: uppercase; }
    .doc-title .code { font-size: 13px; color: #555; margin-top: 2px; }
    .meta { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px 16px; margin-bottom: 12px; }
    .meta-label { color: #555; }
    .meta-value { font-weight: 600; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
    thead { display: table-header-group; }
    tr { page-break-inside: avoid; }
    thead tr { background: #f0f0f0; }
    th, td { border: 1px solid #999; padding: 5px 7px; text-align: left; vertical-align: middle; }
    th { font-size: 11px; text-transform: uppercase; letter-spacing: 0.4px; color: #444; }
    td.num { text-align: right; }
    td.center { text-align: center; color: #666; font-size: 11px; }
    .write { height: 30px; }
    .signatures { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 24px; margin-top: 24px; page-break-inside: avoid; }
    .sig-block { text-align: center; }
    .sig-title { font-weight: 600; font-size: 11px; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 4px; }
    .sig-note { font-size: 10px; color: #888; margin-bottom: 48px; }
    .sig-line { border-top: 1px solid #999; padding-top: 4px; font-size: 11px; color: #555; }
    .footer-note { font-size: 10px; color: #aaa; text-align: center; border-top: 1px solid #eee; padding-top: 6px; }
    @media print { body { padding: 0; } .no-print { display: none !important; } }
    </style>
</head>
<body>
@php
    $hasQty = in_array($inventoryCheck->check_type, [\App\Enums\InventoryCheckType::Quantity, \App\Enums\InventoryCheckType::Both], true);
    $hasLoc = in_array($inventoryCheck->check_type, [\App\Enums\InventoryCheckType::Location, \App\Enums\InventoryCheckType::Both], true);
    $cols   = 8 + ($showSystem ? 1 : 0) + ($hasLoc ? 1 : 0);
@endphp

<div class="header">
    <div>
        <div class="company-name">Ment Automation</div>
        <div style="font-size:11px; color:#666; margin-top:3px;">Hệ thống quản lý kho</div>
    </div>
    <div class="doc-title">
        <h2>Phiếu kiểm kê</h2>
        <div class="code">{{ $inventoryCheck->code }}</div>
    </div>
</div>

<div class="meta">
    <div><span class="meta-label">Kho:</span> <span class="meta-value">{{ $inventoryCheck->warehouse?->name ?? '—' }}</span></div>
    <div><span class="meta-label">Phạm vi:</span> <span class="meta-value">{{ $inventoryCheck->check_scope?->label() ?? '—' }}</span></div>
    <div><span class="meta-label">Loại kiểm kê:</span> <span class="meta-value">{{ $inventoryCheck->check_type?->label() ?? '—' }}</span></div>
    <div><span class="meta-label">Ngày kiểm kê:</span> <span class="meta-value">{{ $inventoryCheck->check_date ? \Carbon\Carbon::parse($inventoryCheck->check_date)->format('d/m/Y') : '—' }}</span></div>
    <div><span class="meta-label">Người lập:</span> <span class="meta-value">{{ $inventoryCheck->createdBy?->employee?->name ?? '—' }}</span></div>
    <div><span class="meta-label">Ngày in:</span> <span class="meta-value">{{ now()->format('d/m/Y H:i') }}</span></div>
    @if($inventoryCheck->purpose)
    <div><span class="meta-label">Mục đích:</span> <span class="meta-value">{{ $inventoryCheck->purpose }}</span></div>
    @endif
    @if($assigneeLabel)
    <div><span class="meta-label">Người đếm:</span> <span class="meta-value">{{ $assigneeLabel }}</span></div>
    @endif
</div>

<table>
    <thead>
        <tr>
            <th style="width:32px">#</th>
            <th>Vị trí</th>
            <th>Mã vật tư</th>
            <th>Tên vật tư</th>
            <th>ĐVT</th>
            <th>Lô / Sê-ri</th>
            <th>Người đếm</th>
            @if($showSystem)<th class="num">Tồn hệ thống</th>@endif
            <th style="width:110px">SL đếm được</th>
            @if($hasLoc)<th style="width:110px">Vị trí thực tế</th>@endif
            <th style="width:120px">Ghi chú</th>
        </tr>
    </thead>
    <tbody>
        @forelse($details as $detail)
        <tr>
            <td class="center">{{ $loop->iteration }}</td>
            <td>{{ $detail->systemLocation?->code ?? '—' }}</td>
            <td style="font-weight:600;">{{ $detail->product?->code ?? '—' }}</td>
            <td>{{ $detail->product?->name ?? '—' }}</td>
            <td>{{ $detail->uom?->name ?? '—' }}</td>
            <td>{{ $detail->lot?->lot_code ?? '—' }}@if($detail->serial) / {{ $detail->serial->serial_number }}@endif</td>
            <td>{{ $detail->assignment?->name ?? '—' }}</td>
            @if($showSystem)<td class="num">{{ number_format((float) $detail->system_qty, 0) }}</td>@endif
            <td class="write"></td>
            @if($hasLoc)<td class="write"></td>@endif
            <td class="write"></td>
        </tr>
        @empty
        <tr>
            <td colspan="{{ $cols }}" class="center" style="padding:16px;">Không có dòng kiểm kê.</td>
        </tr>
        @endforelse
    </tbody>
</table>

<div style="font-size:11px; color:#555; margin-bottom:8px;">Tổng cộng: {{ $details->count() }} dòng</div>

<div class="signatures">
    <div class="sig-block">
        <div class="sig-title">Người lập phiếu</div>
        <div class="sig-note">(Ký, ghi rõ họ tên)</div>
        <div class="sig-line">{{ $inventoryCheck->createdBy?->employee?->name ?? '' }}</div>
    </div>
    <div class="sig-block">
        <div class="sig-title">Người đếm</div>
        <div class="sig-note">(Ký, ghi rõ họ tên)</div>
        <div class="sig-line">{{ $assigneeLabel && $assigneeLabel !== 'Chưa giao người đếm' ? $assigneeLabel : '' }}</div>
    </div>
    <div class="sig-block">
        <div class="sig-title">Thủ kho</div>
        <div class="sig-note">(Ký, ghi rõ họ tên)</div>
        <div class="sig-line">&nbsp;</div>
    </div>
</div>

<div class="footer-note">
    In lúc {{ now()->format('d/m/Y H:i:s') }} — Ment Automation Warehouse System
</div>

<script>
window.addEventListener('load', function () {
    window.print();
});
</script>
</body>
</html>
