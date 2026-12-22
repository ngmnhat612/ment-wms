{{-- Khung in A4 dùng chung cho phiếu nhập và phiếu xuất. --}}
@php
    $completed = $document->status === \App\Enums\DocumentStatus::Completed;
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} — {{ $document->code }}</title>
    <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    @page {
        size: A4 portrait;
        margin: 12mm 10mm 16mm;
        @bottom-right { content: "Trang " counter(page) "/" counter(pages); font-size: 10px; }
        @bottom-left { content: "{{ $document->code }}"; font-size: 10px; }
    }
    body { font-family: 'Segoe UI', Arial, sans-serif; font-size: 12px; color: #111; background: #fff; padding: 16px; }
    .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #333; padding-bottom: 10px; margin-bottom: 12px; }
    .company { font-size: 16px; font-weight: 700; text-transform: uppercase; }
    h1 { font-size: 20px; text-transform: uppercase; text-align: right; }
    .code { text-align: right; font-weight: 600; }
    .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 5px 24px; margin-bottom: 12px; overflow-wrap: anywhere; }
    .wide { grid-column: 1 / -1; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    thead { display: table-header-group; }
    tr { break-inside: avoid; }
    th, td { border: 1px solid #666; padding: 5px; vertical-align: top; overflow-wrap: anywhere; }
    th { background: #f0f0f0; font-size: 11px; }
    .num { text-align: right; white-space: nowrap; overflow-wrap: normal; }
    .center { text-align: center; }
    .sub { font-size: 10px; color: #333; margin-top: 2px; }
    .signatures { display: grid; grid-auto-flow: column; grid-auto-columns: 1fr; gap: 8px; margin-top: 20px; text-align: center; break-inside: avoid; }
    .sig-title { font-weight: 700; }
    .sig-note { font-size: 10px; margin-bottom: 64px; }
    .printed { font-size: 10px; color: #555; margin-top: 16px; }
    .no-print { text-align: right; margin-bottom: 10px; }
    @media print { body { padding: 0; } .no-print { display: none; } }
    </style>
</head>
<body>
<div class="no-print"><button type="button" onclick="window.print()">In phiếu</button></div>

<div class="header">
    <div>
        <div class="company">Ment Automation</div>
        <div>MENT WMS — Hệ thống quản lý kho</div>
    </div>
    <div>
        <h1>{{ $title }}</h1>
        <div class="code">{{ $document->code }}</div>
    </div>
</div>

<div class="meta">
    <div>{{ $warehouseText }}: <strong>{{ $document->warehouse?->name ?? '—' }}</strong></div>
    <div>{{ $dateText }}: <strong>{{ format_date($date) }}</strong></div>
    <div>Người lập: <strong>{{ $document->createdBy?->employee?->name ?? '—' }}</strong></div>
    <div>Ngày lập phiếu: <strong>{{ format_date($document->created_at) }}</strong></div>
    <div>Phiếu yêu cầu: <strong>{{ $request?->code ?? '—' }}</strong></div>
    <div>Trạng thái: <strong>{{ $document->status->label() }}</strong></div>
    @if($receivers->isNotEmpty())
    <div class="wide">Người nhận: <strong>{{ $receivers->pluck('name')->implode(', ') }}</strong></div>
    @endif
    @if($document->note)
    <div class="wide">Ghi chú: {{ $document->note }}</div>
    @endif
</div>

<table>
    <thead>
        <tr>
            <th style="width:5%">STT</th>
            <th style="width:13%">Mã vật tư</th>
            <th style="width:25%">Tên vật tư</th>
            <th style="width:7%">ĐVT</th>
            <th style="width:10%">SL yêu cầu</th>
            <th style="width:11%">{{ $actualText }}</th>
            <th style="width:11%">Vị trí</th>
            <th style="width:18%">Ghi chú</th>
        </tr>
    </thead>
    <tbody>
    @forelse($document->lines as $line)
        @php
            $details = $line->details;
            $lots = $details->map(fn ($d) => $d->lot_number_snapshot ?? $d->lot?->lot_number)->filter()->unique()->implode(', ');
            $serials = $details->map(fn ($d) => $d->serial_number_snapshot ?: $d->serial?->serial_number)->filter()->implode(', ');
            $locations = $details->pluck('location.code')->filter()->unique()->implode(', ');
            $subWarehouses = $details->pluck('sub_warehouse')->filter()->unique()->implode(', ');
            $actual = $line->product?->isSerialTracked() ? $details->count() : $details->sum('actual_qty');
        @endphp
        <tr>
            <td class="center">{{ $loop->iteration }}</td>
            <td>{{ $line->product?->code ?? '—' }}</td>
            <td>
                {{ $line->product?->name ?? '—' }}
                @if($line->product?->specification)<div class="sub">TSKT: {{ $line->product->specification }}</div>@endif
                @if($lots !== '')<div class="sub">Lô: {{ $lots }}</div>@endif
                @if($serials !== '')<div class="sub">Sê-ri: {{ $serials }}</div>@endif
                @if($line->sn)<div class="sub">Dự án: {{ $line->sn->code }}</div>@endif
            </td>
            <td class="center">{{ $line->uom?->name ?? '—' }}</td>
            <td class="num">{{ format_qty($line->expected_qty) }}</td>
            {{-- Phiếu Nháp để trống cho kho ghi tay khi kiểm hàng. --}}
            <td class="num">{{ $completed ? format_qty($actual) : '' }}</td>
            <td>
                {{ $locations ?: '—' }}
                @if($subWarehouses !== '')<div class="sub">Kho phụ: {{ $subWarehouses }}</div>@endif
            </td>
            <td>{{ $line->note }}</td>
        </tr>
    @empty
        <tr><td colspan="8" class="center">Không có dòng chi tiết.</td></tr>
    @endforelse
    </tbody>
</table>
<div>Tổng số dòng: <strong>{{ $document->lines->count() }}</strong></div>

<div class="signatures">
    @foreach($signers as [$role, $name])
    <div>
        <div class="sig-title">{{ $role }}</div>
        <div class="sig-note">(Ký, ghi rõ họ tên)</div>
        <div>{{ $name }}</div>
    </div>
    @endforeach
</div>

<div class="printed">In lúc {{ now()->format('d/m/Y H:i') }}</div>

<script>
window.addEventListener('load', () => window.print());
</script>
</body>
</html>
