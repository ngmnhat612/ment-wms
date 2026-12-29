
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
        <x-ui.button variant="excel" :href="route($exportRoute, request()->except('page'))" />
        @if(! empty($pdfRoute))
          <x-ui.button variant="pdf" :href="route($pdfRoute, request()->except('page'))" />
        @endif
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <x-ui.form-errors />
  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar>
        <div class="col-md-4">
          <x-ui.autocomplete name="category_id" id="category_id" :options="$categories" :value="request('category_id')" placeholder="Danh mục" />
        </div>
        @yield('days-filter')
      </x-ui.filter-bar>
    </div>

    <x-ui.data-table :paginator="$rows" label="dòng">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <x-ui.sort-th col="product_code" label="Mã MenT" class="col-md" />
          <x-ui.sort-th col="product_name" label="Tên vật tư" />
          <th class="col-sm">Danh mục</th>
          <x-ui.sort-th col="uom_name" label="ĐVT" class="col-sm" />
          @yield('columns')
        </tr>
      </x-slot:head>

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
    </x-ui.data-table>
  </div>
@endsection
