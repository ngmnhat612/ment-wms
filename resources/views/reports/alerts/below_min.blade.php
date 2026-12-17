@extends('reports.alerts._layout', [
    'heading' => 'Dưới định mức',
    'exportRoute' => 'reports.alerts.below_min.export',
    'cells' => 'reports.alerts.cells.below_min',
])

@section('columns')
  <th class="text-end">Tồn khả dụng</th>
  <th class="text-end">Min</th>
  <th class="text-end">Max</th>
  <th class="text-end">Thiếu</th>
@endsection
