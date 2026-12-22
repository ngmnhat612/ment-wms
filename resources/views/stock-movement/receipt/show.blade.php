@extends('layouts.app')

@section('title', 'Phiếu nhập ' . $receipt->code)

@section('breadcrumb')
<li class="breadcrumb-item">Nghiệp vụ kho</li>
<li class="breadcrumb-item"><a href="{{ route('stock-movements.index') }}">Nhập/Xuất kho</a></li>
<li class="breadcrumb-item active">{{ $receipt->code }}</li>
@endsection

@section('content')

@php
$fmt = fn($n) => rtrim(rtrim(number_format((float)$n, 3, '.', ','), '0'), '.');
@endphp

{{-- HEADER --}}
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="mb-0 fw-semibold d-flex align-items-center gap-2">
            {{ $receipt->code }}
            <x-ui.status-badge :status="$receipt->status" style="font-size: 0.8rem;" />
        </h4>
    </div>

    <div class="d-flex gap-2 flex-wrap">
        {{-- DRAFT --}}
        @if($receipt->status === \App\Enums\DocumentStatus::Draft)
        @can('approve', $receipt)
        <button type="button" class="btn btn-success" data-coreui-toggle="modal" data-coreui-target="#confirmModal">
            Duyệt
        </button>
        @endcan

        @can('update', $receipt)
        <a href="{{ route('receipts.edit', $receipt) }}" class="btn btn-primary">
            Chỉnh sửa
        </a>
        @endcan
        @endif

        @if($receipt->status !== \App\Enums\DocumentStatus::Cancelled)
        @can('print', $receipt)
        <a href="{{ route('receipts.print', $receipt) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary">
            <svg class="icon me-1">
                <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-print') }}"></use>
            </svg>
            In phiếu
        </a>
        @endcan
        @endif

        <a href="{{ route('stock-movements.index') }}" class="btn btn-outline-secondary">
            Quay lại
        </a>
    </div>
</div>

{{-- ── THÔNG TIN PHIẾU ── --}}
<div class="card mb-3">
    <div class="card-header fw-semibold d-flex align-items-center" style="min-height:44px">
        Thông tin phiếu
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label mb-1 fw-semibold">Mã phiếu</label>
                <div class="fw-medium">
                    <code class="text-primary">{{ $receipt->code }}</code>
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label mb-1 fw-semibold">Phiếu liên kết</label>
                <div>
                    @if($receipt->stockInRequest)
                        <a href="{{ route('stock-in-requests.show', $receipt->stockInRequest) }}">
                            {{ $receipt->stockInRequest->code }}
                        </a>
                    @else
                        -
                    @endif
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label mb-1 fw-semibold">Ngày nhập</label>
                <div>{{ $receipt->receipt_date ? \Carbon\Carbon::parse($receipt->receipt_date)->format('d/m/Y') : '-' }}</div>
            </div>
            <div class="col-md-3">
                <label class="form-label mb-1 fw-semibold">Ghi chú</label>
                <div>{{ $receipt->note ?? '-' }}</div>
            </div>
        </div>
    </div>
</div>

{{-- ── CHI TIẾT PHIẾU ── --}}
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center" style="min-height:44px">
        <span class="fw-semibold">
            Chi tiết phiếu
        </span>
    </div>

    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width:2%">#</th>
                        <th style="min-width:180px">Vật tư</th>
                        <th style="width:8%">TSKT</th>
                        <th style="width:4%">ĐVT</th>
                        <th style="width:6%" class="text-end">Nhập</th>
                        <th style="width:6%" class="text-end">Thực nhập</th>
                        <th style="width:10%">Vị trí</th>
                        <th style="width:10%">Người nhận</th>
                        <th style="width:6%">SN</th>
                        <th style="width:6%">Lô</th>
                        <th style="min-width:200px">Sê-ri</th>
                        <th style="width:6%">Kho phụ</th>
                        <th style="min-width:120px">Ghi chú</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($receipt->lines as $li => $line)
                    @php
                        $tracking = (int)($line->product?->tracking_type?->value ?? 1);
                        $firstDetail = $line->details->first();
                        $actualQty = $tracking === 2
                            ? $line->details->count()
                            : ($firstDetail->actual_qty ?? 0);

                        // Ưu tiên đọc snapshot (serial_number_snapshot/lot_number_snapshot) —
                        // không phụ thuộc serial_id/lot_id còn tồn tại hay không, nên vẫn hiển
                        // thị đúng cho cả phiếu Đã hủy (Serial/Lot của phiếu Cancelled có thể
                        // đã bị dọn dẹp, cột serial_id/lot_id trên detail lúc đó tự động về
                        // NULL nhờ FK ON DELETE SET NULL). Fallback về join Serial/Lot cho các
                        // detail cũ được tạo TRƯỚC khi thêm 2 cột snapshot này.
                        $serialNumbers = $line->details
                            ->map(fn ($d) => $d->serial_number_snapshot ?: $d->serial?->serial_number)
                            ->filter()
                            ->implode(' ');

                        $lotNumber = $firstDetail->lot_number_snapshot
                            ?? $firstDetail->lot?->lot_number
                            ?? '-';
                    @endphp
                    <tr>
                        <td class="text-center text-body-secondary">{{ $li + 1 }}</td>
                        <td>
                            <div class="fw-medium">{{ $line->product->name ?? '-' }}</div>
                            <div class="small text-body-secondary font-monospace">{{ $line->product->code ?? '' }}</div>
                        </td>
                        <td class="small">{{ $line->product?->specification ?? '-' }}</td>
                        <td class="small">{{ $line->uom?->name ?? '-' }}</td>
                        <td class="text-end">{{ $fmt($line->expected_qty) }}</td>
                        <td class="text-end">
                            <span class="{{ $actualQty < $line->expected_qty ? 'text-warning' : 'text-success' }}">
                                {{ $fmt($actualQty) }}
                            </span>
                        </td>
                        <td>
                            @if ($firstDetail?->location)
                                <div class="fw-medium">{{ $firstDetail->location->name }}</div>
                                <div class="small text-body-secondary font-monospace">{{ $firstDetail->location->code }}</div>
                            @else
                                <span class="text-body-secondary small">-</span>
                            @endif
                        </td>
                        <td>
                            @if ($firstDetail?->receiver)
                                <div class="fw-medium">{{ $firstDetail->receiver->name }}</div>
                                <div class="small text-body-secondary font-monospace">{{ $firstDetail->receiver->code }}</div>
                            @else
                                <span class="text-body-secondary small">-</span>
                            @endif
                        </td>
                        <td class="small">{{ $line->sn?->code ?? '-' }}</td>
                        <td>{{ $lotNumber }}</td>
                        <td class="small">
                            @if($tracking === 2 && $serialNumbers !== '')
                                <span class="font-monospace">{{ $serialNumbers }}</span>
                            @elseif($tracking === 2)
                                <span class="text-danger">Chưa có serial</span>
                            @else -
                            @endif
                        </td>
                        <td class="small">{{ $firstDetail->sub_warehouse ?? '-' }}</td>
                        <td class="small">{{ $line->note ?? '-' }}</td>
                    </tr>
                @empty
                <tr><td colspan="13" class="text-center text-body-secondary py-5">Không có dòng chi tiết.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card-footer d-flex justify-content-between align-items-center py-2">
        <small class="text-body-secondary">
            Tổng dòng: <strong>{{ $receipt->lines->count() }}</strong>
        </small>
    </div>
</div>

{{-- ── NÚT HỦY ── --}}
@if($receipt->status === \App\Enums\DocumentStatus::Draft)
<div class="d-flex gap-2 justify-content-end mt-3">
    @can('cancel', $receipt)
    <button type="button" class="btn btn-outline-danger" data-coreui-toggle="modal"
        data-coreui-target="#cancelModal">
        Hủy
    </button>
    @endcan
</div>
@endif

{{-- MODAL XÁC NHẬN DUYỆT --}}
@if($receipt->status === \App\Enums\DocumentStatus::Draft)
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
                <h6 class="fw-semibold mb-1">Xác nhận duyệt</h6>
                <p class="text-body-secondary small mb-0">
                    Xác nhận đã nhận đủ hàng theo phiếu<br>
                    <strong class="text-body">{{ $receipt->code }}</strong>?
                </p>
                <p class="text-success small mt-1">Tồn kho sẽ được cập nhật và không thể hoàn tác.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-coreui-dismiss="modal">Đóng</button>
                <form method="POST" action="{{ route('receipts.approve', $receipt) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-success btn-sm">Duyệt</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endif

{{-- MODAL XÁC NHẬN HỦY PHIẾU --}}
@if($receipt->status === \App\Enums\DocumentStatus::Draft)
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
                    <strong class="text-body">{{ $receipt->code }}</strong>?
                </p>
                <p class="text-danger small mt-1">Thao tác này không thể hoàn tác.</p>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-coreui-dismiss="modal">Đóng</button>
                <form method="POST" action="{{ route('receipts.cancel', $receipt) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-danger btn-sm">Hủy</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endif

@endsection
