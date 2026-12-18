{{-- Báo cáo Tổng hợp Nhập–Xuất–Tồn (B5). --}}
@extends('layouts.app')

@section('title', 'Tổng hợp Nhập–Xuất–Tồn')

@section('breadcrumb')
  <li class="breadcrumb-item">Báo cáo</li>
  <li class="breadcrumb-item active">Tổng hợp Nhập–Xuất–Tồn</li>
@endsection

@section('content')
  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar title="Tổng hợp NXT">
        <div class="col-md-2">
          <x-ui.form-field name="date_from" label="Từ ngày" type="date" :value="$filters['date_from']" />
        </div>
        <div class="col-md-2">
          <x-ui.form-field name="date_to" label="Đến ngày" type="date" :value="$filters['date_to']" />
        </div>
        <div class="col-md-2">
          <x-ui.form-field name="warehouse_id" label="Kho">
            <select class="form-select" name="warehouse_id" id="warehouse_id">
              <option value="">Tất cả kho</option>
              @foreach ($warehouses as $warehouse)
                <option value="{{ $warehouse->id }}" @selected($filters['warehouse_id'] == $warehouse->id)>{{ $warehouse->name }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-md-3">
          <x-ui.form-field name="category_id" label="Danh mục">
            <select class="form-select" name="category_id" id="category_id">
              <option value="">Tất cả danh mục</option>
              @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected($filters['category_id'] == $category->id)>{{ $category->name }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-md-3">
          <x-ui.form-field name="product_id" label="Vật tư">
            <select class="form-select" name="product_id" id="product_id">
              <option value="">Tất cả vật tư</option>
              @foreach ($products as $product)
                <option value="{{ $product->id }}" @selected($filters['product_id'] == $product->id)>{{ $product->code }} — {{ $product->name }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <x-slot:actions>
          <a href="{{ route('reports.export', $query) }}" class="btn btn-outline-secondary">Xuất Excel</a>
          <a href="{{ route('reports.pdf', $query) }}" class="btn btn-outline-secondary">Xuất PDF</a>
        </x-slot:actions>
      </x-ui.filter-bar>
    </div>

    <div class="px-3 py-2 border-bottom text-body-secondary small">
      Kỳ báo cáo: <strong>{{ format_date($filters['date_from']) }}</strong> – <strong>{{ format_date($filters['date_to']) }}</strong>.
      Chỉ tính vị trí nội bộ; vật tư không có tồn và không phát sinh trong kỳ được ẩn.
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
              <th class="text-end">Tồn đầu</th>
              <th class="text-end">Nhập</th>
              <th class="text-end">Xuất</th>
              <th class="text-end">Tồn cuối</th>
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
                <td class="text-end">{{ format_qty($row->opening_qty) }}</td>
                <td class="text-end">{{ format_qty($row->in_qty) }}</td>
                <td class="text-end">{{ format_qty($row->out_qty) }}</td>
                <td class="text-end fw-semibold">{{ format_qty($row->closing_qty) }}</td>
              </tr>
            @empty
              <tr>
                <td colspan="10" class="text-center text-body-secondary py-5">
                  <svg class="icon icon-3xl d-block mx-auto mb-2 opacity-25"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-inbox') }}"></use></svg>
                  Không có tồn hoặc phát sinh nào trong kỳ này
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <div class="card-footer d-flex justify-content-between align-items-center py-2">
      <small class="text-body-secondary">Hiển thị <strong>{{ $rows->firstItem() ?? 0 }}</strong>-<strong>{{ $rows->lastItem() ?? 0 }}</strong> trong tổng số <strong>{{ $rows->total() }}</strong> dòng</small>
      {{ $rows->links('pagination::bootstrap-5') }}
    </div>
  </div>
@endsection
