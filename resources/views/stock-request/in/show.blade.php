@extends('layouts.app')

@section('title', 'Phiếu yêu cầu nhập ' . $stockInRequest->code)

@section('breadcrumb')
<li class="breadcrumb-item">Nghiệp vụ kho</li>
<li class="breadcrumb-item"><a href="{{ route('stock-requests.index') }}">Yêu cầu Nhập/Xuất</a></li>
<li class="breadcrumb-item active">{{ $stockInRequest->code }}</li>
@endsection

@section('content')

{{-- HEADER --}}
<x-ui.page-header :title="$stockInRequest->code">
    <x-slot:badge>
        <x-ui.status-badge :status="$stockInRequest->status" />
    </x-slot:badge>
    <x-slot:actions>
        {{-- DRAFT --}}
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

        {{-- COMPLETED --}}
        @if($stockInRequest->status === \App\Enums\DocumentStatus::Completed)
        @can('receipt.create')
        <a href="{{ route('receipts.create', ['stock_in_request_id' => $stockInRequest->id]) }}" class="btn btn-primary">
            <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-arrow-thick-from-top') }}"></use></svg>
            Nhập
        </a>
        @endcan
        @endif

        <a href="{{ route('stock-requests.index') }}" class="btn btn-outline-secondary">
            Quay lại
        </a>
    </x-slot:actions>
</x-ui.page-header>

{{-- ── THÔNG TIN PHIẾU ── --}}
<div class="card mb-3">
    <div class="card-header fw-semibold d-flex align-items-center">
        Thông tin phiếu
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label mb-1 fw-semibold">Mã phiếu</label>
                <div class="fw-medium">
                    <code class="text-primary">{{ $stockInRequest->code }}</code>
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label mb-1 fw-semibold">Ngày yêu cầu</label>
                <div>{{ format_date($stockInRequest->request_date) }}</div>
            </div>
            <div class="col-md-6">
                <label class="form-label mb-1 fw-semibold">Ghi chú</label>
                <div>{{ $stockInRequest->note ?? '-' }}</div>
            </div>
        </div>
    </div>
</div>

{{-- ── CHI TIẾT PHIẾU ── --}}
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold">
            Chi tiết phiếu
        </span>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light text-nowrap">
                    <tr>
                        <th class="text-center">#</th>
                        <th>Số PO/CU</th>
                        <th>Ngày nhận</th>
                        <th>Mã MenT</th>
                        <th>Mã mới</th>
                        <th>Vật tư</th>
                        <th>TSKT</th>
                        <th>ĐVT</th>
                        <th>Hãng</th>
                        <th class="text-end">SL</th>
                        <th>Lô</th>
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
                        <td class="text-center text-body-secondary">{{ $di + 1 }}</td>
                        <td class="small">{{ $detail->reference_no ?? '-' }}</td>
                        <td class="small">{{ format_date($detail->received_date) }}</td>
                        <td><code class="text-primary fw-medium">{{ $detail->product_code ?? '-' }}</code></td>
                        <td><code class="text-primary fw-medium">{{ $detail->new_product_code ?? '-' }}</code></td>
                        <td class="small">{{ $detail->product_name ?? '-' }}</td>
                        <td class="small">{{ $detail->product_specification ?? '-' }}</td>
                        <td class="small">{{ $detail->uom_name ?? '-' }}</td>
                        <td class="small">{{ $detail->brand_name ?? '-' }}</td>
                        <td class="text-end">{{ format_qty($detail->quantity) }}</td>
                        <td>{{ $detail->lot_number ?? '-' }}</td>
                        <td class="small">{{ format_date($detail->qc_date) }}</td>
                        <td>
                            @if ($detail->qcEmployee)
                                <div class="fw-medium">{{ $detail->qcEmployee->name }}</div>
                                <div class="small text-body-secondary font-monospace">{{ $detail->qcEmployee->code }}</div>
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
                                <div class="small text-body-secondary font-monospace">{{ $detail->requester->code }}</div>
                            @else
                                <span class="text-body-secondary small">-</span>
                            @endif
                        </td>
                    </tr>
                @empty
                <tr><td colspan="17" class="text-center text-body-secondary py-5">Không có dòng chi tiết.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card-footer d-flex justify-content-between align-items-center py-2">
        <small class="text-body-secondary">
            Tổng dòng: <strong>{{ $stockInRequest->details->count() }}</strong>
        </small>
    </div>
</div>

{{-- ── NÚT HỦY ── --}}
@if($stockInRequest->status === \App\Enums\DocumentStatus::Draft)
<div class="d-flex gap-2 justify-content-end mt-3">
    @can('cancel', $stockInRequest)
    <button type="button" class="btn btn-outline-danger" data-coreui-toggle="modal"
        data-coreui-target="#cancelModal">
        Hủy
    </button>
    @endcan
</div>
@endif

{{-- MODAL XÁC NHẬN HOÀN THÀNH --}}
@if($stockInRequest->status === \App\Enums\DocumentStatus::Draft)
<div class="modal fade" id="confirmModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <button type="button" class="btn-close" data-coreui-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center px-4 pb-2">
                <svg class="icon icon-3xl text-success mb-3">
                    <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-check-circle') }}"></use>
                </svg>
                <h6 class="fw-semibold mb-1">Xác nhận hoàn thành</h6>
                <p class="text-body-secondary small mb-0">
                    Xác nhận hoàn thành phiếu yêu cầu nhập kho<br>
                    <strong class="text-body">{{ $stockInRequest->code }}</strong>?
                </p>
                <p class="text-success small mt-1">Thao tác này không thể hoàn tác.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-coreui-dismiss="modal">Đóng</button>
                <form method="POST" action="{{ route('stock-in-requests.complete', $stockInRequest) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-success btn-sm">Hoàn thành</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endif

{{-- MODAL XÁC NHẬN HỦY PHIẾU --}}
@if($stockInRequest->status === \App\Enums\DocumentStatus::Draft)
<div class="modal fade" id="cancelModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <button type="button" class="btn-close" data-coreui-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center px-4 pb-2">
                <svg class="icon icon-3xl text-danger mb-3">
                    <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-warning') }}"></use>
                </svg>
                <h6 class="fw-semibold mb-1">Xác nhận hủy</h6>
                <p class="text-body-secondary small mb-0">
                    Bạn có chắc muốn hủy phiếu<br>
                    <strong class="text-body">{{ $stockInRequest->code }}</strong>?
                </p>
                <p class="text-danger small mt-1">Thao tác này không thể hoàn tác.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-coreui-dismiss="modal">Đóng</button>
                <form method="POST" action="{{ route('stock-in-requests.cancel', $stockInRequest) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-danger btn-sm">Hủy</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endif

@endsection