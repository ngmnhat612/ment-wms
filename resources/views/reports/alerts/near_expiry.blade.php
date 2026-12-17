@extends('reports.alerts._layout', [
    'heading' => 'Hàng cận date',
    'exportRoute' => 'reports.alerts.near_expiry.export',
    'cells' => 'reports.alerts.cells.near_expiry',
])

@section('days-filter')
  <div class="col-md-4">
    <x-ui.form-field name="days" label="Hết hạn trong (ngày)" type="number" min="0" max="3650"
      :value="request('days')" placeholder="Theo từng vật tư" />
  </div>
@endsection

@section('columns')
  <th>Mã lô</th>
  <th class="text-end">Tồn</th>
  <th>Hạn dùng</th>
  <th>Tình trạng</th>
@endsection
