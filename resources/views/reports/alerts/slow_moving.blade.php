@extends('reports.alerts._layout', [
    'heading' => 'Tồn đọng',
    'exportRoute' => 'reports.alerts.slow_moving.export',
    'pdfRoute' => 'reports.alerts.slow_moving.pdf',
    'cells' => 'reports.alerts.cells.slow_moving',
    'emptyColspan' => 8,
])

@section('days-filter')
  <div class="col-md-4">
    <div class="input-group">
      <span class="input-group-text">Không xuất từ</span>
      <input type="number" class="form-control @error('days') is-invalid @enderror" name="days" id="days"
             min="0" max="3650" value="{{ old('days', request('days', config('reports.slow_moving_days'))) }}" aria-label="Không xuất từ (ngày)">
      <span class="input-group-text">ngày</span>
    </div>
  </div>
@endsection

@section('columns')
  <x-ui.sort-th col="qty" label="Tồn" align="end" class="col-sm" />
  <x-ui.sort-th col="last_issue_at" label="Xuất gần nhất" class="col-md" />
  <x-ui.sort-th col="idle_days" label="Số ngày không xuất" align="end" class="col-md" />
@endsection
