
@php
    $completed     = $document->status === \App\Enums\DocumentStatus::Completed;
    $totalExpected = $document->lines->sum(fn ($l) => (float) $l->expected_qty);
    $totalActual   = $document->lines->sum(function ($l) {
        $details = $l->details;
        return $l->product?->isSerialTracked() ? $details->count() : (float) $details->sum('actual_qty');
    });
    $creatorEmp  = $document->createdBy?->employee;
    $approverEmp = $document->approvedBy?->employee;
    $printerName = current_printer_name();
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} - {{ $document->code }}</title>
    <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    @page {
        size: A4 landscape;
        margin: 10mm 10mm 14mm;
        @bottom-right { content: "Trang " counter(page) "/" counter(pages); font-size: 10px; color: #444; }
        @bottom-left { content: "{{ $document->code }}"; font-size: 10px; color: #444; }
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
    .summary-line { display: flex; justify-content: space-between; font-size: 11px; margin-bottom: 14px; color: #333; }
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
        <h1>{{ $title }}</h1>
        <div class="doc-code">{{ $document->code }}</div>
    </div>
</div>

<div class="meta">
    <div>
        <span class="meta-label">{{ $dateText }}:</span>
        <strong>{{ format_date($date) }}</strong>
    </div>
    <div>
        <span class="meta-label">Trạng thái:</span>
        <strong>{{ $document->status->label() }}</strong>
    </div>
    <div>
        <span class="meta-label">Phiếu liên kết:</span>
        <strong class="mono">{{ $request?->code ?? '-' }}</strong>
    </div>
    <div>
        <span class="meta-label">Người lập:</span>
        <strong>{{ $creatorEmp ? $creatorEmp->name . ($creatorEmp->code ? " ({$creatorEmp->code})" : '') : '-' }}</strong>
    </div>
    <div>
        <span class="meta-label">Ngày lập phiếu:</span>
        <strong>{{ format_date($document->created_at, 'd/m/Y H:i') }}</strong>
    </div>
    <div>
        <span class="meta-label">Người duyệt:</span>
        <strong>{{ $approverEmp ? $approverEmp->name . ($approverEmp->code ? " ({$approverEmp->code})" : '') : '-' }}</strong>
    </div>
    @if($receivers->isNotEmpty())
    <div class="meta-wide">
        <span class="meta-label">Người nhận:</span>
        <strong>{{ $receivers->map(fn ($r) => $r->name . ($r->code ? " ({$r->code})" : ''))->implode(', ') }}</strong>
    </div>
    @endif
    @if($document->note)
    <div class="meta-wide">
        <span class="meta-label">Ghi chú:</span>
        {{ $document->note }}
    </div>
    @endif
</div>

<table>
    <thead>
        <tr>
            <th style="width:3%">STT</th>
            <th style="width:9%">Mã MenT</th>
            <th style="width:18%">Tên vật tư &amp; TSKT</th>
            <th style="width:5%">ĐVT</th>
            <th style="width:7%">{{ $expectedText ?? 'SL dự kiến' }}</th>
            <th style="width:7%">{{ $actualText }}</th>
            <th style="width:10%">Vị trí</th>
            <th style="width:10%">Người nhận</th>
            <th style="width:8%">Dự án (SN)</th>
            <th style="width:6%">Lô</th>
            <th style="width:9%">Sê-ri</th>
            <th style="width:8%">Ghi chú</th>
        </tr>
    </thead>
    <tbody>
    @forelse($document->lines as $line)
        @php
            $details       = $line->details;
            $firstDetail   = $details->first();
            $lots          = $details->map(fn ($d) => $d->lot_number_snapshot ?? $d->lot?->lot_number)->filter(fn ($v) => filled($v))->unique()->implode(', ');
            $expiryDates   = $details->map(fn ($d) => $d->expiry_date ?? $d->lot?->expiry_date)->filter()->map(fn ($dt) => format_date($dt))->unique()->implode(', ');
            $serials       = $details->map(fn ($d) => $d->serial_number_snapshot ?: $d->serial?->serial_number)->filter()->implode(', ');
            $locations     = $details->map(fn ($d) => $d->location?->name ?: $d->location?->code)->filter()->unique()->implode(', ');
            $subWarehouses = $details->pluck('sub_warehouse')->filter()->unique()->implode(', ');
            $lineReceivers = $details->pluck('receiver')->filter()->unique('id');
            $actual        = $line->product?->isSerialTracked() ? $details->count() : $details->sum('actual_qty');
@endphp
        <tr>
            <td class="center bold">{{ $loop->iteration }}</td>
            <td class="mono bold">{{ $line->product?->code ?? '-' }}</td>
            <td>
                <div class="bold">{{ $line->product?->name ?? '-' }}</div>
                @if($line->product?->specification)
                    <div class="sub">TSKT: {{ $line->product->specification }}</div>
                @endif
            </td>
            <td class="center">{{ $line->uom?->name ?? '-' }}</td>
            <td class="num">{{ format_qty($line->expected_qty) }}</td>

            <td class="num bold">{{ $completed ? format_qty($actual) : '' }}</td>
            <td>
                {{ $locations ?: '-' }}
                @if($subWarehouses !== '')
                    <div class="sub">Kho phụ: {{ $subWarehouses }}</div>
                @endif
            </td>
            <td>
                @if($lineReceivers->isNotEmpty())
                    @foreach($lineReceivers as $rec)
                        <div>{{ $rec->name }}</div>
                        @if($rec->code)<div class="sub mono">{{ $rec->code }}</div>@endif
                    @endforeach
                @else
                    -
                @endif
            </td>
            <td>
                {{ $line->sn ? ($line->sn->name ?: $line->sn->code) : '-' }}
            </td>
            <td class="center">
                @if($lots !== '')
                    <div class="bold">{{ $lots }}</div>
                    @if($expiryDates !== '')<div class="sub">HSD: {{ $expiryDates }}</div>@endif
                @else
                    -
                @endif
            </td>
            <td class="mono">{{ $serials !== '' ? $serials : '-' }}</td>
            <td>{{ filled($line->note) ? $line->note : '-' }}</td>
        </tr>
    @empty
        <tr><td colspan="12" class="center">Không có dòng chi tiết.</td></tr>
    @endforelse
    </tbody>
    @if($document->lines->isNotEmpty())
    <tfoot>
        <tr>
            <td colspan="4" class="num">Tổng cộng ({{ $document->lines->count() }} dòng):</td>
            <td class="num">{{ format_qty($totalExpected) }}</td>
            <td class="num">{{ $completed ? format_qty($totalActual) : '' }}</td>
            <td colspan="6"></td>
        </tr>
    </tfoot>
    @endif
</table>

<div class="signatures">
    @foreach($signers as [$role, $name])
    <div>
        <div class="sig-title">{{ $role }}</div>
        <div class="sig-note">(Ký, ghi rõ họ tên)</div>
        <div class="sig-name">{{ $name }}</div>
    </div>
    @endforeach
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
