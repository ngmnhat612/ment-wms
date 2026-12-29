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
            <button type="button" class="btn btn-success" data-coreui-toggle="modal" data-coreui-target="#confirmModal">
                Hoàn thành
            </button>
            @endcan

            @can('update', $stockInRequest)
            <a href="{{ route('stock-in-requests.edit', $stockInRequest) }}" class="btn btn-primary">
                Chỉnh sửa
            </a>
            @endcan
        @endif

        @if($stockInRequest->status === \App\Enums\DocumentStatus::Completed)
            @can('receipt.create')
            <a href="{{ route('receipts.create', ['stock_in_request_id' => $stockInRequest->id]) }}" class="btn btn-primary">
                <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
                Nhập
            </a>
            @endcan
        @endif

        <a href="{{ route('stock-requests.index') }}" class="btn btn-outline-secondary">
            Quay lại
        </a>
    </x-slot:actions>
</x-ui.page-header>

<x-ui.section-card title="Thông tin phiếu" class="mb-3">
    <div class="row g-3">
        <div class="col-md-3">
            <span class="wms-meta-label">Mã phiếu</span>
            <div class="wms-meta-value"><x-ui.code :value="$stockInRequest->code" /></div>
        </div>
        <div class="col-md-3">
            <span class="wms-meta-label">Ngày yêu cầu</span>
            <div class="wms-meta-value">{{ format_date($stockInRequest->request_date) }}</div>
        </div>
        <div class="col-md-6">
            <span class="wms-meta-label">Ghi chú</span>
            <div class="wms-meta-value">{{ $stockInRequest->note ?? '-' }}</div>
        </div>
    </div>
</x-ui.section-card>

<x-ui.section-card title="Chi tiết phiếu" flush>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light text-nowrap">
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
            </thead>
            <tbody>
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
                    <td class="text-center">
                        @if(filled($detail->lot_number))
                            <span class="fw-medium">{{ $detail->lot_number }}</span>
                        @else
                            <span class="text-body-secondary">-</span>
                        @endif
                    </td>
                    <td class="small">{{ format_date($detail->qc_date) }}</td>
                    <td>
                        @if ($detail->qcEmployee)
                            <div class="fw-medium">{{ $detail->qcEmployee->name }}</div>
                            <div><x-ui.code :value="$detail->qcEmployee->code" empty="" /></div>
                        @else
                            <span class="text-body-secondary small">-</span>
                        @endif
                    </td>
                    <td class="small">{{ $detail->qc_result ?? '-' }}</td>
                    <td class="small">{{ $detail->solution ?? '-' }}</td>
                    <td class="small">{{ $detail->note ?? '-' }}</td>
                    <td>
                        @if ($detail->requester)
                            <div class="fw-medium">{{ $detail->requester->name }}</div>
                            <div><x-ui.code :value="$detail->requester->code" empty="" /></div>
                        @else
                            <span class="text-body-secondary small">-</span>
                        @endif
                    </td>
                </tr>
            @empty
                <x-ui.empty-state :colspan="17" icon="cil-description" text="Không có dòng chi tiết." />
            @endforelse
            </tbody>
        </table>
    </div>

    <x-slot:footer>
        <small class="text-body-secondary">
            Tổng dòng: <strong>{{ $stockInRequest->details->count() }}</strong>
        </small>
    </x-slot:footer>
</x-ui.section-card>

@if($stockInRequest->status === \App\Enums\DocumentStatus::Draft)
<div class="d-flex gap-2 justify-content-end mt-3">
    @can('cancel', $stockInRequest)
    <button type="button" class="btn btn-outline-danger" data-coreui-toggle="modal" data-coreui-target="#cancelModal">
        Hủy
    </button>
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
