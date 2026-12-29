<td class="text-end"><x-ui.qty :value="$row->qty" /></td>
<td>{{ format_date($row->last_issue_at, empty: 'Chưa xuất') }}</td>
<td class="text-end fw-semibold wms-tabular">{{ $row->idle_days }}</td>
