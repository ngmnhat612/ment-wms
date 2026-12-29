@php
    $showWarehouse = $showWarehouse ?? false;
    $totals = $totals ?? [
        'opening' => round((float) $rows->sum('opening_qty'), 3),
        'in'      => round((float) $rows->sum('in_qty'), 3),
        'out'     => round((float) $rows->sum('out_qty'), 3),
        'closing' => round((float) $rows->sum('closing_qty'), 3),
    ];
    $printerName = current_printer_name();
@endphp
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <title>Nhập - Xuất - Tồn {{ format_date($filters['date_from']) }} - {{ format_date($filters['date_to']) }}</title>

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
        .period { font-size: 9px; color: #444; margin-top: 2px; }
        .meta { background: #f8f9fa; border: 1px solid #d5d9df; padding: 6px 10px; margin-bottom: 10px; font-size: 8.5px; color: #333; line-height: 1.5; }
        .meta strong { color: #111; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data thead { display: table-header-group; }
        table.data tfoot { display: table-row-group; }
        table.data tr { page-break-inside: avoid; }
        table.data th, table.data td { border: 1px solid #c4cbd4; padding: 4px 5px; vertical-align: middle; }
        table.data th { background: #285658; color: #fff; font-weight: 700; text-align: center; font-size: 8.5px; }
        table.data tbody tr:nth-child(even) { background: #fafbfc; }
        table.data tfoot td { background: #eef1f4; font-weight: 700; }
        .num { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; font-size: 8.5px; }
        .bold { font-weight: 700; }
        .text-in { color: #198754; }
        .text-out { color: #b45309; }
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
                    <h1>BÁO CÁO NHẬP - XUẤT - TỒN</h1>
                    <div class="period">Kỳ báo cáo: {{ format_date($filters['date_from']) }} - {{ format_date($filters['date_to']) }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="meta">
        @if($showWarehouse)
            Kho: <strong>{{ $labels['warehouse'] }}</strong> &nbsp;·&nbsp;
        @endif
        Danh mục: <strong>{{ $labels['category'] }}</strong> &nbsp;·&nbsp;
        Vật tư: <strong>{{ $labels['product'] }}</strong>
        <br>
        Tổng tồn đầu: <strong>{{ format_qty($totals['opening'], 3, '0') }}</strong> &nbsp;·&nbsp;
        Tổng nhập: <strong>{{ format_qty($totals['in'], 3, '0') }}</strong> &nbsp;·&nbsp;
        Tổng xuất: <strong>{{ format_qty($totals['out'], 3, '0') }}</strong> &nbsp;·&nbsp;
        Tổng tồn cuối: <strong>{{ format_qty($totals['closing'], 3, '0') }}</strong>
    </div>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 4%">STT</th>
                <th style="width: 12%">Mã MenT</th>
                <th>Tên vật tư</th>
                <th style="width: 14%">Danh mục</th>
                @if($showWarehouse)
                    <th style="width: 11%">Kho</th>
                @endif
                <th style="width: 6%">ĐVT</th>
                <th style="width: 9%">Tồn đầu</th>
                <th style="width: 9%">Nhập</th>
                <th style="width: 9%">Xuất</th>
                <th style="width: 9%">Tồn cuối</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="center">{{ $loop->iteration }}</td>
                    <td class="mono bold">{{ $row->product_code }}</td>
                    <td>{{ $row->product_name }}</td>
                    <td>{{ $row->category_name ?? '-' }}</td>
                    @if($showWarehouse)
                        <td>{{ $row->warehouse_name }}</td>
                    @endif
                    <td class="center">{{ $row->uom_name ?? '-' }}</td>
                    <td class="num bold">{{ format_qty($row->opening_qty) }}</td>
                    <td class="num bold text-in">{{ format_qty($row->in_qty) }}</td>
                    <td class="num bold text-out">{{ format_qty($row->out_qty) }}</td>
                    <td class="num bold">{{ format_qty($row->closing_qty) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $showWarehouse ? 10 : 9 }}" class="empty">Không có tồn hoặc phát sinh nào trong kỳ này</td>
                </tr>
            @endforelse
        </tbody>
        @if($rows->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="{{ $showWarehouse ? 6 : 5 }}" class="num">Tổng cộng ({{ $rows->count() }} dòng):</td>
                    <td class="num">{{ format_qty($totals['opening'], 3, '0') }}</td>
                    <td class="num text-in">{{ format_qty($totals['in'], 3, '0') }}</td>
                    <td class="num text-out">{{ format_qty($totals['out'], 3, '0') }}</td>
                    <td class="num">{{ format_qty($totals['closing'], 3, '0') }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="footer">
        <table>
            <tr>
                <td>Chỉ tính vị trí nội bộ. Người xuất: {{ $printerName }}</td>
                <td style="text-align: right;">Ngày xuất báo cáo: {{ format_date($generatedAt, 'd/m/Y H:i') }}</td>
            </tr>
        </table>
    </div>
</body>

</html>
