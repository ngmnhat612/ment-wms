@extends('reports.alerts._layout', [
    'heading' => 'Sắp hết hạn',
    'exportRoute' => 'reports.alerts.near_expiry.export',
    'pdfRoute' => 'reports.alerts.near_expiry.pdf',
    'cells' => 'reports.alerts.cells.near_expiry',
    'emptyColspan' => 9,
])

@section('days-filter')
  <div class="col-md-4">
    <div class="input-group">
      <span class="input-group-text">Hết hạn trong</span>
      <input type="number" class="form-control @error('days') is-invalid @enderror" name="days" id="days"
             min="0" max="3650" value="{{ old('days', request('days')) }}" placeholder="Theo vật tư" aria-label="Hết hạn trong (ngày)">
      <span class="input-group-text">ngày</span>
    </div>
  </div>
@endsection

@section('columns')
  <x-ui.sort-th col="lot_number" label="Lô" align="center" class="col-sm" />
  <x-ui.sort-th col="qty" label="Tồn" align="end" class="col-sm" />
  <x-ui.sort-th col="expiry_date" label="Hạn dùng" class="col-md" />
  <x-ui.sort-th col="days_left" label="Tình trạng" align="center" class="col-status" />
@endsection
