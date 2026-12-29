<td class="text-center"><x-ui.lot :value="$row->lot_number" /></td>
<td class="text-end"><x-ui.qty :value="$row->qty" /></td>
<td>{{ format_date($row->expiry_date) }}</td>
<td class="text-center">
  @if ($row->days_left <= 0)
    <x-ui.status-badge label="Hết hạn" color="danger" />
  @else
    <x-ui.status-badge :label="'Còn ' . $row->days_left . ' ngày'" color="warning" />
  @endif
</td>
