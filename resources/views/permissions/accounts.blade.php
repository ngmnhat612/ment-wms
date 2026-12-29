@extends('layouts.app')

@section('title', 'Quyền theo người dùng')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item">Phân quyền</li>
  <li class="breadcrumb-item active">Quyền theo người dùng</li>
@endsection

@section('content')
  <div class="card">
    <x-ui.inline-filter :action="route('permissions.accounts')" :fields="['search']">
      <x-ui.search-input name="search" class="wms-filter-search" placeholder="Tìm kiếm theo tên đăng nhập hoặc tên nhân viên" />
    </x-ui.inline-filter>

    <x-ui.data-table :paginator="$accounts" label="tài khoản" :nowrap-head="false">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <x-ui.sort-th col="username" label="Tên đăng nhập" class="col-lg" />
          <x-ui.sort-th col="employee" label="Nhân viên" />
          <x-ui.sort-th col="role" label="Chức vụ" class="col-md" />
          <x-ui.sort-th col="department" label="Bộ phận" class="col-lg" />
          <th class="text-center col-actions">Thao tác</th>
        </tr>
      </x-slot:head>

      @forelse ($accounts as $index => $item)
        <tr>
          <th scope="row" class="text-center">
            {{ ($accounts->currentPage() - 1) * $accounts->perPage() + $index + 1 }}
          </th>
          <td><x-ui.code :value="$item->username" /></td>
          <td><x-ui.entity-cell :name="$item->employee?->name" :code="$item->employee?->code" /></td>
          <td class="small">{{ $item->roles->pluck('name')->join(', ') ?: '-' }}</td>
          <td class="small">{{ $item->employee?->department?->name ?? '-' }}</td>
          <td class="text-center">
            <x-ui.row-actions>
              <x-ui.row-action type="custom" icon="cil-lock-locked" title="Xem quyền" :href="route('permissions.account', $item)" />
            </x-ui.row-actions>
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="6" icon="cil-people" text="Không tìm thấy tài khoản" />
      @endforelse
    </x-ui.data-table>
  </div>
@endsection
