<td><code>{{ $row->lot_code }}</code></td>
<td class="text-end">{{ format_qty($row->qty) }}</td>
<td>{{ format_date($row->expiry_date) }}</td>
<td>
  @if ($row->days_left < 0)
    <x-ui.status-badge label="Hết hạn" color="danger" />
  @elseif ($row->days_left === 0)
    <x-ui.status-badge label="Hết hạn hôm nay" color="danger" />
  @else
    <x-ui.status-badge :label="'Còn ' . $row->days_left . ' ngày'" color="warning" />
  @endif
</td>
