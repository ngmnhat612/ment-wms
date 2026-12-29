
@extends('layouts.app')

@section('title', 'Nhập - Xuất - Tồn')

@section('breadcrumb')
  <li class="breadcrumb-item">Báo cáo</li>
  <li class="breadcrumb-item active">Nhập - Xuất - Tồn</li>
@endsection

@section('content')
  <x-ui.page-header>
    <x-slot:actions>
      @can('report.export')
      <a href="{{ route('reports.export', $query) }}" class="btn btn-success">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-cloud-download') }}"></use></svg>
        Excel
      </a>
      <a href="{{ route('reports.pdf', $query) }}" class="btn btn-danger">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-cloud-download') }}"></use></svg>
        PDF
      </a>
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <x-ui.form-errors />

  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar>
        <div class="col-md-6 col-xl-2">
          <div class="input-group">
            <span class="input-group-text">Từ</span>
            <input type="date" class="form-control @error('date_from') is-invalid @enderror"
                   name="date_from" id="date_from" value="{{ old('date_from', $filters['date_from']) }}" aria-label="Từ ngày">
          </div>
        </div>
        <div class="col-md-6 col-xl-2">
          <div class="input-group">
            <span class="input-group-text">Đến</span>
            <input type="date" class="form-control @error('date_to') is-invalid @enderror"
                   name="date_to" id="date_to" value="{{ old('date_to', $filters['date_to']) }}" aria-label="Đến ngày">
          </div>
        </div>
        <div class="col-md-6 col-xl-4">
          <select class="form-select" name="category_id" id="category_id"
                  data-wms-autocomplete data-wms-cleaner="true" data-wms-placeholder="Danh mục"
                  aria-label="Danh mục">
            <option value="">Danh mục</option>
            @foreach ($categories as $category)
              <option value="{{ $category->id }}" @selected($filters['category_id'] == $category->id)>{{ $category->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-6 col-xl-4">
          <select class="form-select" name="product_id" id="product_id"
                  data-wms-autocomplete data-wms-cleaner="true" data-wms-placeholder="Vật tư" aria-label="Vật tư">
            <option value="">Vật tư</option>
            @foreach ($products as $product)
              <option value="{{ $product->id }}" @selected($filters['product_id'] == $product->id)>{{ $product->code }} - {{ $product->name }}</option>
            @endforeach
          </select>
        </div>
        <x-slot:extra>
          <div class="alert alert-info py-2 mb-0 d-flex align-items-center gap-2 small w-100">
            <svg class="icon flex-shrink-0"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-info') }}"></use></svg>
            <span>
              Kỳ báo cáo: <strong>{{ format_date($filters['date_from']) }}</strong> - <strong>{{ format_date($filters['date_to']) }}</strong>.
              Chỉ tính vị trí nội bộ; vật tư không có tồn và không phát sinh trong kỳ được ẩn.
            </span>
          </div>
        </x-slot:extra>
      </x-ui.filter-bar>
    </div>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light text-nowrap">
            <tr>
              <th class="text-center col-idx">#</th>
              <th class="col-md">Mã MenT</th>
              <th>Tên vật tư</th>
              <th class="col-sm">Danh mục</th>
              <x-ui.sort-th col="uom_name" label="ĐVT" class="col-sm" />
              <x-ui.sort-th col="opening_qty" label="Tồn đầu" align="end" class="col-sm" />
              <x-ui.sort-th col="in_qty" label="Nhập" align="end" class="col-sm" />
              <x-ui.sort-th col="out_qty" label="Xuất" align="end" class="col-sm" />
              <x-ui.sort-th col="closing_qty" label="Tồn cuối" align="end" class="col-sm" />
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
                <td class="text-end fw-semibold">{{ format_qty($row->opening_qty) }}</td>
                <td class="text-end fw-semibold text-success">{{ format_qty($row->in_qty) }}</td>
                <td class="text-end fw-semibold text-warning">{{ format_qty($row->out_qty) }}</td>
                <td class="text-end fw-semibold">{{ format_qty($row->closing_qty) }}</td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="9" icon="cil-inbox" text="Không có tồn hoặc phát sinh nào trong kỳ này" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$rows" label="dòng" />
  </div>
@endsection
