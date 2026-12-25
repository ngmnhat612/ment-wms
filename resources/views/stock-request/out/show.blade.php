@extends('layouts.app')

@section('title', 'Phiếu yêu cầu xuất ' . $stockOutRequest->code)

@section('breadcrumb')
<li class="breadcrumb-item">Nghiệp vụ kho</li>
<li class="breadcrumb-item"><a href="{{ route('stock-requests.index') }}">Yêu cầu Nhập/Xuất</a></li>
<li class="breadcrumb-item active">{{ $stockOutRequest->code }}</li>
@endsection

@section('content')

{{-- HEADER --}}
<x-ui.page-header :title="$stockOutRequest->code">
    <x-slot:badge>
        <x-ui.status-badge :status="$stockOutRequest->status" />
    </x-slot:badge>
    <x-slot:actions>
        @if($stockOutRequest->status === \App\Enums\DocumentStatus::Draft)
            @can('complete', $stockOutRequest)
            <button type="button" class="btn btn-success" data-coreui-toggle="modal" data-coreui-target="#confirmModal">
                Hoàn thành
            </button>
            @endcan

            @can('update', $stockOutRequest)
            <a href="{{ route('stock-out-requests.edit', $stockOutRequest) }}" class="btn btn-primary">
                Chỉnh sửa
            </a>
            @endcan
        @endif

        @if($stockOutRequest->status === \App\Enums\DocumentStatus::Completed)
            @can('issue.create')
            <a href="{{ route('issues.create', ['stock_out_request_id' => $stockOutRequest->id]) }}" class="btn btn-primary">
                Xuất
            </a>
            @endcan
        @endif

        <a href="{{ route('stock-requests.index') }}" class="btn btn-outline-secondary">
            Quay lại
        </a>
    </x-slot:actions>
</x-ui.page-header>

{{-- THÔNG TIN PHIẾU --}}
<x-ui.section-card title="Thông tin phiếu" class="mb-3">
    <div class="row g-3">
        <div class="col-md-3">
            <span class="wms-meta-label">Mã phiếu</span>
            <div class="wms-meta-value"><x-ui.code :value="$stockOutRequest->code" /></div>
        </div>
        <div class="col-md-3">
            <span class="wms-meta-label">Ngày yêu cầu</span>
            <div class="wms-meta-value">{{ format_date($stockOutRequest->request_date) }}</div>
        </div>
        <div class="col-md-6">
            <span class="wms-meta-label">Ghi chú</span>
            <div class="wms-meta-value">{{ $stockOutRequest->note ?? '—' }}</div>
        </div>
    </div>
</x-ui.section-card>

{{-- CHI TIẾT PHIẾU --}}
<x-ui.section-card title="Chi tiết phiếu" flush>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light text-nowrap">
                <tr>
                    <th class="text-center col-idx">#</th>
                    <th>Ngày xuất</th>
                    <th>Mã vật tư</th>
                    <th>Vật tư</th>
                    <th>ĐVT</th>
                    <th class="text-end">SL</th>
                    <th class="text-end">Thực xuất</th>
                    <th>Người nhận</th>
                    <th>Mã dự án</th>
                    <th>Lô</th>
                    <th>Sê-ri</th>
                    <th>Ghi chú</th>
                </tr>
            </thead>
            <tbody>
            @forelse($stockOutRequest->details as $di => $detail)
                <tr>
                    <td class="text-center text-body-secondary">{{ $di + 1 }}</td>
                    <td class="small">{{ format_date($detail->issue_date) }}</td>
                    <td><x-ui.code :value="$detail->product_code" /></td>
                    <td class="small">{{ $detail->product_name ?? '—' }}</td>
                    <td class="small">{{ $detail->uom_name ?? '—' }}</td>
                    <td class="text-end">{{ format_qty($detail->quantity) }}</td>
                    <td class="text-end">
                        @if($detail->actual_qty !== null)
                            <span class="{{ (float) $detail->actual_qty < (float) $detail->quantity ? 'text-warning' : 'text-success' }}">
                                {{ format_qty($detail->actual_qty) }}
                            </span>
                        @else
                            <span class="text-body-secondary">—</span>
                        @endif
                    </td>
                    <td>
                        @if ($detail->receiver)
                            <div class="fw-medium">{{ $detail->receiver->name }}</div>
                            <div class="small text-body-secondary font-monospace">{{ $detail->receiver->code }}</div>
                        @else
                            <span class="text-body-secondary small">—</span>
                        @endif
                    </td>
                    <td class="small">{{ $detail->sn_code ?? '—' }}</td>
                    <td>{{ $detail->lot_number ?? '—' }}</td>
                    <td class="small">
                        @if($detail->serial_number)
                            <span class="font-monospace">{{ $detail->serial_number }}</span>
                        @else
                            —
                        @endif
                    </td>
                    <td class="small">{{ $detail->note ?? '—' }}</td>
                </tr>
            @empty
                <x-ui.empty-state :colspan="12" icon="cil-description" text="Không có dòng chi tiết." />
            @endforelse
            </tbody>
        </table>
    </div>

    <x-slot:footer>
        <small class="text-body-secondary">
            Tổng dòng: <strong>{{ $stockOutRequest->details->count() }}</strong>
        </small>
    </x-slot:footer>
</x-ui.section-card>

{{-- NÚT HỦY --}}
@if($stockOutRequest->status === \App\Enums\DocumentStatus::Draft)
<div class="d-flex gap-2 justify-content-end mt-3">
    @can('cancel', $stockOutRequest)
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
    :action="route('stock-out-requests.complete', $stockOutRequest)">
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
    :action="route('stock-out-requests.cancel', $stockOutRequest)">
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
