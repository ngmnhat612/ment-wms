@php
    $printerName = current_printer_name();
@endphp
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; line-height: 1.4; color: #111; padding: 14px 16px; }
        .header { width: 100%; border-bottom: 2px solid #285658; padding-bottom: 8px; margin-bottom: 10px; }
        .header-table { width: 100%; border-collapse: collapse; }
        .header-table td { border: none; padding: 0; vertical-align: middle; }
        .company { font-size: 12px; font-weight: 700; color: #285658; text-transform: uppercase; }
        .company-sub { font-size: 8.5px; color: #555; }
        .title-cell { text-align: right; }
        h1 { font-size: 14px; font-weight: 700; color: #285658; text-transform: uppercase; }
        .meta { background: #f8f9fa; border: 1px solid #d5d9df; padding: 6px 10px; margin-bottom: 10px; font-size: 8.5px; color: #333; line-height: 1.5; }
        .meta-summary { font-weight: 700; color: #111; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data thead { display: table-header-group; }
        table.data tr { page-break-inside: avoid; }
        table.data th, table.data td { border: 1px solid #c4cbd4; padding: 4px 5px; vertical-align: middle; }
        table.data th { background: #285658; color: #fff; font-weight: 700; text-align: center; font-size: 8.5px; }
        table.data tbody tr:nth-child(even) { background: #fafbfc; }
        .left { text-align: left; }
        .center { text-align: center; }
        .right { text-align: right; white-space: nowrap; font-weight: 700; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; font-size: 8.5px; font-weight: 700; }
        .empty { text-align: center; padding: 16px; color: #666; }
        .footer { width: 100%; margin-top: 10px; padding-top: 6px; border-top: 1px dashed #ccc; font-size: 8px; color: #555; }
        .footer table { width: 100%; border-collapse: collapse; }
        .footer td { border: none; padding: 0; }
</style>
</head>

<body>
    <div class="header">
        <table class="header-table">
            <tr>
                <td>
                    <div class="company">MenT Automation</div>
                    <div class="company-sub">MenT WMS - Hệ thống quản lý kho</div>
                </td>
                <td class="title-cell">
                    <h1>{{ $title }}</h1>
                </td>
            </tr>
        </table>
    </div>

    <div class="meta">
        <div>{{ $metaLine }}</div>
        <div class="meta-summary">{{ $summaryLine }}</div>
    </div>

    <table class="data">
        <thead>
            <tr>
                @foreach($headings as $heading)
                    <th>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach($row as $idx => $cell)
                        @php
                            $align = $aligns[$idx] ?? 'left';
                            $formatted = in_array($idx, $numIndexes, true)
                                ? format_qty((float) $cell, 3, '0')
                                : ($cell !== null && $cell !== '' ? $cell : '-');
@endphp
                        <td class="{{ $align }} {{ $idx === 1 ? 'mono' : '' }}">{{ $formatted }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($headings) }}" class="empty">Không có vật tư nào cần cảnh báo</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        <table>
            <tr>
                <td>Người xuất: {{ $printerName }}</td>
                <td style="text-align: right;">Ngày xuất báo cáo: {{ format_date($generatedAt, 'd/m/Y H:i') }}</td>
            </tr>
        </table>
    </div>
</body>

</html>
