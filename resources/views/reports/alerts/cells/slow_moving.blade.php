<td class="text-end fw-semibold">{{ format_qty($row->qty) }}</td>
<td>{{ format_date($row->last_issue_at, empty: 'Chưa xuất') }}</td>
<td class="text-end fw-semibold">{{ $row->idle_days }}</td>
