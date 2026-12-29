<td class="text-center">
  @if($row->lot_number)
    <span class="fw-medium">{{ $row->lot_number }}</span>
  @else
    <span class="text-body-secondary">-</span>
  @endif
</td>
<td class="text-end fw-semibold">{{ format_qty($row->qty) }}</td>
<td>{{ format_date($row->expiry_date) }}</td>
<td class="text-center">
  @if ($row->days_left <= 0)
    <x-ui.status-badge label="Hết hạn" color="danger" />
  @else
    <x-ui.status-badge :label="'Còn ' . $row->days_left . ' ngày'" color="warning" />
  @endif
</td>
