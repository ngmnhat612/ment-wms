@extends('reports.alerts._layout', [
    'heading' => 'Hàng đọng kho',
    'exportRoute' => 'reports.alerts.slow_moving.export',
    'cells' => 'reports.alerts.cells.slow_moving',
])

@section('days-filter')
  <div class="col-md-4">
    <x-ui.form-field name="days" label="Không xuất từ (ngày)" type="number" min="0" max="3650"
      :value="request('days', config('reports.slow_moving_days'))" />
  </div>
@endsection

@section('columns')
  <th class="text-end">Tồn</th>
  <th>Xuất gần nhất</th>
  <th class="text-end">Số ngày không xuất</th>
@endsection
