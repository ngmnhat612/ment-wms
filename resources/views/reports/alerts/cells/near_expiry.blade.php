<td><code>{{ $row->lot_code }}</code></td>
<td class="text-end">{{ format_qty($row->qty) }}</td>
<td>{{ format_date($row->expiry_date) }}</td>
<td>
  @if ($row->days_left < 0)
    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Hết hạn</span>
  @elseif ($row->days_left === 0)
    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Hết hạn hôm nay</span>
  @else
    <span class="badge bg-warning-subtle text-warning border border-warning-subtle">Còn {{ $row->days_left }} ngày</span>
  @endif
</td>
