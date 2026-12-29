@extends('reports.alerts._layout', [
    'heading' => 'Dưới định mức',
    'exportRoute' => 'reports.alerts.below_min.export',
    'pdfRoute' => 'reports.alerts.below_min.pdf',
    'cells' => 'reports.alerts.cells.below_min',
    'emptyColspan' => 9,
])

@section('columns')
  <x-ui.sort-th col="qty" label="Tồn khả dụng" align="end" class="col-sm" />
  <x-ui.sort-th col="min_qty" label="Min" align="end" class="col-sm" />
  <x-ui.sort-th col="max_qty" label="Max" align="end" class="col-sm" />
  <x-ui.sort-th col="shortage" label="Thiếu" align="end" class="col-sm" />
@endsection
