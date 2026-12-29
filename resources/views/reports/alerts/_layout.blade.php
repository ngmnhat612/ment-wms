
@extends('layouts.app')

@section('title', $heading)

@section('breadcrumb')
  <li class="breadcrumb-item">Báo cáo</li>
  <li class="breadcrumb-item active">{{ $heading }}</li>
@endsection

@section('content')
  <x-ui.page-header>
    <x-slot:actions>
      @can('report.export')
      <a href="{{ route($exportRoute, request()->except('page')) }}" class="btn btn-success">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-cloud-download') }}"></use></svg>
        Excel
      </a>
      @if(! empty($pdfRoute))
      <a href="{{ route($pdfRoute, request()->except('page')) }}" class="btn btn-danger">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-cloud-download') }}"></use></svg>
        PDF
      </a>
      @endif
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <x-ui.form-errors />
  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar>
        <div class="col-md-4">
          <select class="form-select" name="category_id" id="category_id"
                  data-wms-autocomplete data-wms-cleaner="true" data-wms-placeholder="Danh mục"
                  aria-label="Danh mục">
            <option value="">Danh mục</option>
            @foreach ($categories as $category)
              <option value="{{ $category->id }}" @selected(request('category_id') == $category->id)>{{ $category->name }}</option>
            @endforeach
          </select>
        </div>
        @yield('days-filter')
      </x-ui.filter-bar>
    </div>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light text-nowrap">
            <tr>
              <th class="text-center col-idx">#</th>
              <x-ui.sort-th col="product_code" label="Mã MenT" class="col-md" />
              <x-ui.sort-th col="product_name" label="Tên vật tư" />
              <th class="col-sm">Danh mục</th>
              <x-ui.sort-th col="uom_name" label="ĐVT" class="col-sm" />
              @yield('columns')
            </tr>
          </thead>
          <tbody>
            @forelse ($rows as $row)
              <tr>
                <th scope="row" class="text-center">{{ $rows->firstItem() + $loop->index }}</th>
                <td><x-ui.code :value="$row->product_code" /></td>
                <td class="fw-medium">{{ $row->product_name }}</td>
                <td class="small" title="{{ $row->category_name ?? '' }}">{{ $row->category_code ?? '-' }}</td>
                <td class="small text-body-secondary">{{ $row->uom_name ?? '-' }}</td>
                @include($cells, ['row' => $row])
              </tr>
            @empty
              <x-ui.empty-state :colspan="$emptyColspan ?? 10" icon="cil-check-circle" text="Không có vật tư nào cần cảnh báo" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$rows" label="dòng" />
  </div>
@endsection
