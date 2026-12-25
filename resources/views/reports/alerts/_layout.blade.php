{{-- Khung chung của 3 báo cáo cảnh báo. --}}
@extends('layouts.app')

@section('title', $heading)

@section('breadcrumb')
  <li class="breadcrumb-item">Báo cáo</li>
  <li class="breadcrumb-item active">{{ $heading }}</li>
@endsection

@section('content')
  <x-ui.form-errors />
  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar :title="$heading">
        <div class="col-md-4">
          <x-ui.form-field name="warehouse_id" label="Kho">
            <select class="form-select" name="warehouse_id" id="warehouse_id">
              <option value="">Tất cả kho</option>
              @foreach ($warehouses as $warehouse)
                <option value="{{ $warehouse->id }}" @selected(request('warehouse_id') == $warehouse->id)>{{ $warehouse->name }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-md-4">
          <x-ui.form-field name="category_id" label="Danh mục">
            <select class="form-select" name="category_id" id="category_id">
              <option value="">Tất cả danh mục</option>
              @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected(request('category_id') == $category->id)>{{ $category->name }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        @yield('days-filter')
        <x-slot:actions>
          @can('report.export')
          <a href="{{ route($exportRoute, request()->except('page')) }}" class="btn btn-outline-secondary">
            <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-cloud-download') }}"></use></svg>
            Xuất Excel
          </a>
          @endcan
        </x-slot:actions>
      </x-ui.filter-bar>
    </div>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-center">#</th>
              <th>Mã vật tư</th>
              <th>Tên vật tư</th>
              <th>Danh mục</th>
              <th>Kho</th>
              <th>ĐVT</th>
              @yield('columns')
            </tr>
          </thead>
          <tbody>
            @forelse ($rows as $row)
              <tr>
                <td class="text-center text-body-secondary">{{ $rows->firstItem() + $loop->index }}</td>
                <td><code class="text-primary fw-medium">{{ $row->product_code }}</code></td>
                <td class="fw-medium">{{ $row->product_name }}</td>
                <td>{{ $row->category_name ?? '—' }}</td>
                <td>{{ $row->warehouse_name }}</td>
                <td>{{ $row->uom_name ?? '—' }}</td>
                @include($cells, ['row' => $row])
              </tr>
            @empty
              <x-ui.empty-state :colspan="10" icon="cil-check-circle" text="Không có vật tư nào cần cảnh báo" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$rows" label="dòng" />
  </div>
@endsection
