<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <title>Tổng hợp Nhập–Xuất–Tồn {{ format_date($filters['date_from']) }} – {{ format_date($filters['date_to']) }}</title>
    {{-- DejaVu Sans đi kèm dompdf và có đủ dấu tiếng Việt; Helvetica mặc định thì không. --}}
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9px;
            color: black;
            padding: 16px;
        }

        h1 {
            font-size: 15px;
            text-align: center;
            margin-bottom: 4px;
        }

        .meta {
            text-align: center;
            color: dimgray;
            margin-bottom: 12px;
            line-height: 1.5;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            border: 1px solid gray;
            padding: 4px 5px;
            vertical-align: top;
        }

        th {
            background: lightgray;
            text-align: center;
        }

        .num {
            text-align: right;
        }

        .center {
            text-align: center;
        }

        .empty {
            text-align: center;
            padding: 16px;
            color: dimgray;
        }

        thead {
            display: table-header-group;
        }

        tr {
            page-break-inside: avoid;
        }

        .footer {
            margin-top: 10px;
            color: dimgray;
        }
    </style>
</head>

<body>
    <h1>BÁO CÁO TỔNG HỢP NHẬP – XUẤT – TỒN</h1>
    <div class="meta">
        Kỳ báo cáo: {{ format_date($filters['date_from']) }} – {{ format_date($filters['date_to']) }}<br>
        Kho: {{ $labels['warehouse'] }} · Danh mục: {{ $labels['category'] }} · Vật tư: {{ $labels['product'] }}
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Mã vật tư</th>
                <th>Tên vật tư</th>
                <th>Danh mục</th>
                <th>Kho</th>
                <th>ĐVT</th>
                <th>Tồn đầu</th>
                <th>Nhập</th>
                <th>Xuất</th>
                <th>Tồn cuối</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td class="center">{{ $loop->iteration }}</td>
                    <td>{{ $row->product_code }}</td>
                    <td>{{ $row->product_name }}</td>
                    <td>{{ $row->category_name ?? '—' }}</td>
                    <td>{{ $row->warehouse_name }}</td>
                    <td class="center">{{ $row->uom_name ?? '—' }}</td>
                    <td class="num">{{ format_qty($row->opening_qty) }}</td>
                    <td class="num">{{ format_qty($row->in_qty) }}</td>
                    <td class="num">{{ format_qty($row->out_qty) }}</td>
                    <td class="num"><strong>{{ format_qty($row->closing_qty) }}</strong></td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="empty">Không có tồn hoặc phát sinh nào trong kỳ này</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        Chỉ tính vị trí nội bộ. Ngày xuất báo cáo: {{ format_date($generatedAt, 'd/m/Y H:i') }}
    </div>
</body>

</html>
