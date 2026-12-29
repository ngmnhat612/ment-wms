@extends('layouts.app')

@section('title', 'Phiếu yêu cầu xuất ' . $stockOutRequest->code)

@section('breadcrumb')
<li class="breadcrumb-item">Nghiệp vụ kho</li>
<li class="breadcrumb-item"><a href="{{ route('stock-requests.index') }}">Yêu cầu Nhập/Xuất</a></li>
<li class="breadcrumb-item active">{{ $stockOutRequest->code }}</li>
@endsection

@section('content')

<x-ui.page-header :title="$stockOutRequest->code">
    <x-slot:badge>
        <x-ui.status-badge :status="$stockOutRequest->status" />
    </x-slot:badge>
    <x-slot:actions>
        @if($stockOutRequest->status === \App\Enums\DocumentStatus::Draft)
            @can('complete', $stockOutRequest)
                <x-ui.button variant="complete" data-coreui-toggle="modal" data-coreui-target="#confirmModal" />
            @endcan

            @can('update', $stockOutRequest)
                <x-ui.button variant="edit" :href="route('stock-out-requests.edit', $stockOutRequest)" />
            @endcan
        @endif

        @if($stockOutRequest->status === \App\Enums\DocumentStatus::Completed)
            @can('issue.create')
                <x-ui.button variant="add" label="Xuất" :href="route('issues.create', ['stock_out_request_id' => $stockOutRequest->id])" />
            @endcan
        @endif

        <x-ui.button variant="back" :href="route('stock-requests.index')" />
    </x-slot:actions>
</x-ui.page-header>

<x-ui.section-card title="Thông tin phiếu" class="mb-3">
    <div class="row g-3">
        <x-ui.meta-item label="Mã phiếu" class="col-md-3">
            <x-ui.code :value="$stockOutRequest->code" />
        </x-ui.meta-item>
        <x-ui.meta-item label="Ngày yêu cầu" :value="format_date($stockOutRequest->request_date)" class="col-md-3" />
        <x-ui.meta-item label="Ghi chú" :value="$stockOutRequest->note" class="col-md-6" />
    </div>
</x-ui.section-card>

<x-ui.section-card title="Chi tiết phiếu" flush>
    <x-ui.data-table :wrapped="false">
        <x-slot:head>
            <tr>
                <th class="text-center col-idx">#</th>
                <th>Ngày xuất</th>
                <th>Mã MenT</th>
                <th>Vật tư</th>
                <th>ĐVT</th>
                <th class="text-end">SL</th>
                <th class="text-end">Thực xuất</th>
                <th>Người nhận</th>
                <th>Mã dự án</th>
                <th class="text-center col-sm">Lô</th>
                <th>Sê-ri</th>
                <th>Ghi chú</th>
            </tr>
        </x-slot:head>

        @forelse($stockOutRequest->details as $di => $detail)
            <tr>
                <th scope="row" class="text-center">{{ $di + 1 }}</th>
                <td class="small">{{ format_date($detail->issue_date) }}</td>
                <td><x-ui.code :value="$detail->product_code" /></td>
                <td class="fw-medium">{{ $detail->product_name ?? '-' }}</td>
                <td class="small">{{ $detail->uom_name ?? '-' }}</td>
                <td class="text-end">{{ format_qty($detail->quantity) }}</td>
                <td class="text-end">
                    @if($detail->actual_qty !== null)
                        <x-ui.qty :value="$detail->actual_qty" type="out" />
                    @else
                        <span class="text-body-secondary">-</span>
                    @endif
                </td>
                <td><x-ui.entity-cell :name="$detail->receiver?->name" :code="$detail->receiver?->code" /></td>
                <td><x-ui.code :value="$detail->sn_code" /></td>
                <td class="text-center"><x-ui.lot :value="$detail->lot_number" /></td>
                <td><x-ui.code :value="$detail->serial_number" /></td>
                <td class="small">{{ $detail->note ?? '-' }}</td>
            </tr>
        @empty
            <x-ui.empty-state :colspan="12" icon="cil-description" text="Không có dòng chi tiết." />
        @endforelse
    </x-ui.data-table>

    <x-slot:footer>
        <small class="text-body-secondary">
            Tổng dòng: <strong>{{ $stockOutRequest->details->count() }}</strong>
        </small>
    </x-slot:footer>
</x-ui.section-card>

@if($stockOutRequest->status === \App\Enums\DocumentStatus::Draft)
<div class="d-flex gap-2 justify-content-end mt-3">
    @can('cancel', $stockOutRequest)
        <x-ui.button variant="cancel" data-coreui-toggle="modal" data-coreui-target="#cancelModal" />
    @endcan
</div>

<x-ui.confirm-modal
    id="confirmModal"
    title="Xác nhận hoàn thành"
    confirm-label="Hoàn thành"
    cancel-label="Đóng"
    variant="success"
    :action="route('stock-out-requests.complete', $stockOutRequest)"
    :lock-version="$stockOutRequest->lock_version">
    <div class="text-center">
        <p class="text-body-secondary mb-1">
            Xác nhận hoàn thành phiếu yêu cầu xuất kho<br>
            <strong class="text-body">{{ $stockOutRequest->code }}</strong>?
        </p>
        <p class="text-success mb-0">Thao tác này không thể hoàn tác.</p>
    </div>
</x-ui.confirm-modal>

<x-ui.confirm-modal
    id="cancelModal"
    title="Xác nhận hủy"
    confirm-label="Hủy"
    cancel-label="Đóng"
    variant="danger"
    :action="route('stock-out-requests.cancel', $stockOutRequest)"
    :lock-version="$stockOutRequest->lock_version">
    <div class="text-center">
        <p class="text-body-secondary mb-1">
            Bạn có chắc muốn hủy phiếu<br>
            <strong class="text-body">{{ $stockOutRequest->code }}</strong>?
        </p>
        <p class="text-danger mb-0">Thao tác này không thể hoàn tác.</p>
    </div>
</x-ui.confirm-modal>
@endif

@endsection
