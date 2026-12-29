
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
        <x-ui.button variant="excel" :href="route('reports.export', $query)" />
        <x-ui.button variant="pdf" :href="route('reports.pdf', $query)" />
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <x-ui.form-errors />

  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar>
        <div class="col-md-6 col-xl-2">
          <x-ui.date-input prefix="Từ" name="date_from" id="date_from" :value="old('date_from', $filters['date_from'])" />
        </div>
        <div class="col-md-6 col-xl-2">
          <x-ui.date-input prefix="Đến" name="date_to" id="date_to" :value="old('date_to', $filters['date_to'])" />
        </div>
        <div class="col-md-6 col-xl-4">
          <x-ui.autocomplete name="category_id" id="category_id" :options="$categories" :value="$filters['category_id']" placeholder="Danh mục" />
        </div>
        <div class="col-md-6 col-xl-4">
          <x-ui.autocomplete name="product_id" id="product_id" :options="$products" :value="$filters['product_id']" option-code="code" placeholder="Vật tư" />
        </div>
        <x-slot:extra>
          <x-ui.alert type="info" class="mb-0 small w-100">
            Kỳ báo cáo: <strong>{{ format_date($filters['date_from']) }}</strong> - <strong>{{ format_date($filters['date_to']) }}</strong>.
            Chỉ tính vị trí nội bộ; vật tư không có tồn và không phát sinh trong kỳ được ẩn.
          </x-ui.alert>
        </x-slot:extra>
      </x-ui.filter-bar>
    </div>

    <x-ui.data-table :paginator="$rows" label="dòng">
      <x-slot:head>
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
      </x-slot:head>

      @forelse ($rows as $row)
        <tr>
          <th scope="row" class="text-center">{{ $rows->firstItem() + $loop->index }}</th>
          <td><x-ui.code :value="$row->product_code" /></td>
          <td class="fw-medium">{{ $row->product_name }}</td>
          <td class="small" title="{{ $row->category_name ?? '' }}">{{ $row->category_code ?? '-' }}</td>
          <td class="small text-body-secondary">{{ $row->uom_name ?? '-' }}</td>
          <td class="text-end"><x-ui.qty :value="$row->opening_qty" /></td>
          <td class="text-end"><x-ui.qty :value="$row->in_qty" type="in" /></td>
          <td class="text-end"><x-ui.qty :value="$row->out_qty" type="out" /></td>
          <td class="text-end"><x-ui.qty :value="$row->closing_qty" /></td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="9" icon="cil-inbox" text="Không có tồn hoặc phát sinh nào trong kỳ này" />
      @endforelse
    </x-ui.data-table>
  </div>
@endsection
