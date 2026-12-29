@extends('layouts.app')

@section('title', 'Phiếu yêu cầu nhập ' . $stockInRequest->code)

@section('breadcrumb')
<li class="breadcrumb-item">Nghiệp vụ kho</li>
<li class="breadcrumb-item"><a href="{{ route('stock-requests.index') }}">Yêu cầu Nhập/Xuất</a></li>
<li class="breadcrumb-item active">{{ $stockInRequest->code }}</li>
@endsection

@section('content')

<x-ui.page-header :title="$stockInRequest->code">
    <x-slot:badge>
        <x-ui.status-badge :status="$stockInRequest->status" />
    </x-slot:badge>
    <x-slot:actions>
        @if($stockInRequest->status === \App\Enums\DocumentStatus::Draft)
            @can('complete', $stockInRequest)
                <x-ui.button variant="complete" data-coreui-toggle="modal" data-coreui-target="#confirmModal" />
            @endcan

            @can('update', $stockInRequest)
                <x-ui.button variant="edit" :href="route('stock-in-requests.edit', $stockInRequest)" />
            @endcan
        @endif

        @if($stockInRequest->status === \App\Enums\DocumentStatus::Completed)
            @can('receipt.create')
                <x-ui.button variant="add" label="Nhập" :href="route('receipts.create', ['stock_in_request_id' => $stockInRequest->id])" />
            @endcan
        @endif

        <x-ui.button variant="back" :href="route('stock-requests.index')" />
    </x-slot:actions>
</x-ui.page-header>

<x-ui.section-card title="Thông tin phiếu" class="mb-3">
    <div class="row g-3">
        <x-ui.meta-item label="Mã phiếu" class="col-md-3">
            <x-ui.code :value="$stockInRequest->code" />
        </x-ui.meta-item>
        <x-ui.meta-item label="Ngày yêu cầu" :value="format_date($stockInRequest->request_date)" class="col-md-3" />
        <x-ui.meta-item label="Ghi chú" :value="$stockInRequest->note" class="col-md-6" />
    </div>
</x-ui.section-card>

<x-ui.section-card title="Chi tiết phiếu" flush>
    <x-ui.data-table :wrapped="false">
        <x-slot:head>
            <tr>
                <th class="text-center col-idx">#</th>
                <th>Số PO/CU</th>
                <th>Ngày nhận</th>
                <th>Mã MenT</th>
                <th>Mã mới</th>
                <th>Vật tư</th>
                <th>TSKT</th>
                <th>ĐVT</th>
                <th>Hãng</th>
                <th class="text-end">SL</th>
                <th class="text-center col-sm">Lô</th>
                <th>Ngày QC</th>
                <th>Người QC</th>
                <th>Kết quả QC</th>
                <th>Hướng khắc phục</th>
                <th>Ghi chú</th>
                <th>Người yêu cầu</th>
            </tr>
        </x-slot:head>

        @forelse($stockInRequest->details as $di => $detail)
            <tr>
                <th scope="row" class="text-center">{{ $di + 1 }}</th>
                <td class="small">{{ $detail->reference_no ?? '-' }}</td>
                <td class="small">{{ format_date($detail->received_date) }}</td>
                <td><x-ui.code :value="$detail->product_code" /></td>
                <td><x-ui.code :value="$detail->new_product_code" /></td>
                <td class="fw-medium">{{ $detail->product_name ?? '-' }}</td>
                <td class="small">{{ $detail->product_specification ?? '-' }}</td>
                <td class="small">{{ $detail->uom_name ?? '-' }}</td>
                <td class="small">{{ $detail->brand_name ?? '-' }}</td>
                <td class="text-end">{{ format_qty($detail->quantity) }}</td>
                <td class="text-center"><x-ui.lot :value="$detail->lot_number" /></td>
                <td class="small">{{ format_date($detail->qc_date) }}</td>
                <td><x-ui.entity-cell :name="$detail->qcEmployee?->name" :code="$detail->qcEmployee?->code" /></td>
                <td class="small">{{ $detail->qc_result ?? '-' }}</td>
                <td class="small">{{ $detail->solution ?? '-' }}</td>
                <td class="small">{{ $detail->note ?? '-' }}</td>
                <td><x-ui.entity-cell :name="$detail->requester?->name" :code="$detail->requester?->code" /></td>
            </tr>
        @empty
            <x-ui.empty-state :colspan="17" icon="cil-description" text="Không có dòng chi tiết." />
        @endforelse
    </x-ui.data-table>

    <x-slot:footer>
        <small class="text-body-secondary">
            Tổng dòng: <strong>{{ $stockInRequest->details->count() }}</strong>
        </small>
    </x-slot:footer>
</x-ui.section-card>

@if($stockInRequest->status === \App\Enums\DocumentStatus::Draft)
<div class="d-flex gap-2 justify-content-end mt-3">
    @can('cancel', $stockInRequest)
        <x-ui.button variant="cancel" data-coreui-toggle="modal" data-coreui-target="#cancelModal" />
    @endcan
</div>

<x-ui.confirm-modal
    id="confirmModal"
    title="Xác nhận hoàn thành"
    confirm-label="Hoàn thành"
    cancel-label="Đóng"
    variant="success"
    :action="route('stock-in-requests.complete', $stockInRequest)"
    :lock-version="$stockInRequest->lock_version">
    <div class="text-center">
        <p class="text-body-secondary mb-1">
            Xác nhận hoàn thành phiếu yêu cầu nhập kho<br>
            <strong class="text-body">{{ $stockInRequest->code }}</strong>?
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
    :action="route('stock-in-requests.cancel', $stockInRequest)"
    :lock-version="$stockInRequest->lock_version">
    <div class="text-center">
        <p class="text-body-secondary mb-1">
            Bạn có chắc muốn hủy phiếu<br>
            <strong class="text-body">{{ $stockInRequest->code }}</strong>?
        </p>
        <p class="text-danger mb-0">Thao tác này không thể hoàn tác.</p>
    </div>
</x-ui.confirm-modal>
@endif

@endsection
