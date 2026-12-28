@extends('layouts.app')

@section('title', 'Phiếu xuất ' . $issue->code)

@section('breadcrumb')
<li class="breadcrumb-item">Nghiệp vụ kho</li>
<li class="breadcrumb-item"><a href="{{ route('stock-movements.index') }}">Nhập/Xuất</a></li>
<li class="breadcrumb-item active">{{ $issue->code }}</li>
@endsection

@section('content')

{{-- HEADER --}}
<x-ui.page-header :title="$issue->code">
    <x-slot:badge>
        <x-ui.status-badge :status="$issue->status" />
    </x-slot:badge>
    <x-slot:actions>
        @if($issue->status === \App\Enums\DocumentStatus::Draft)
            @can('complete', $issue)
            <button type="button" class="btn btn-success" data-coreui-toggle="modal" data-coreui-target="#confirmModal">
                Duyệt
            </button>
            @endcan

            @can('update', $issue)
            <a href="{{ route('issues.edit', $issue) }}" class="btn btn-primary">
                Chỉnh sửa
            </a>
            @endcan
        @endif

        @if($issue->status !== \App\Enums\DocumentStatus::Cancelled)
            @can('print', $issue)
            <a href="{{ route('issues.print', $issue) }}" target="_blank" rel="noopener" class="btn btn-secondary">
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
    </x-slot:actions>
</x-ui.page-header>

{{-- THÔNG TIN PHIẾU --}}
<x-ui.section-card title="Thông tin phiếu" class="mb-3">
    <div class="row g-3">
        <div class="col-md-3">
            <span class="wms-meta-label">Mã phiếu</span>
            <div class="wms-meta-value">{{ $issue->code }}</div>
        </div>
        <div class="col-md-3">
            <span class="wms-meta-label">Phiếu liên kết</span>
            <div class="wms-meta-value">
                <x-ui.code
                    :value="$issue->stockOutRequest?->code"
                    :href="$issue->stockOutRequest ? route('stock-out-requests.show', $issue->stockOutRequest) : null" />
            </div>
        </div>
        <div class="col-md-3">
            <span class="wms-meta-label">Ngày xuất</span>
            <div class="wms-meta-value">{{ format_date($issue->issue_date) }}</div>
        </div>
        <div class="col-md-3">
            <span class="wms-meta-label">Ghi chú</span>
            <div class="wms-meta-value">{{ $issue->note ?? '-' }}</div>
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
                    <th class="col-min-180">Vật tư</th>
                    <th class="col-sm">TSKT</th>
                    <th class="col-xs">ĐVT</th>
                    <th class="col-sm text-end">Xuất</th>
                    <th class="col-sm text-end">Thực xuất</th>
                    <th class="col-md">Vị trí</th>
                    <th class="col-md">Người nhận</th>
                    <th class="col-sm">SN</th>
                    <th class="col-sm">Lô</th>
                    <th class="col-min-200">Sê-ri</th>
                    <th class="col-sm">Kho phụ</th>
                    <th class="col-min-120">Ghi chú</th>
                </tr>
            </thead>
            <tbody>
                @forelse($issue->lines as $i => $line)
                    @php
                        $tracking = (int) ($line->product?->tracking_type?->value ?? 1);
                        $firstDetail = $line->details->first();
                        $actualQty = $tracking === 2
                            ? $line->details->count()
                            : ($firstDetail->actual_qty ?? 0);
                        $serialNumbers = $line->details
                            ->map(fn ($d) => $d->serial_number_snapshot ?: $d->serial?->serial_number)
                            ->filter()
                            ->implode(' ');
                        $lotNumber = $firstDetail->lot_number_snapshot
                            ?? $firstDetail->lot?->lot_number
                            ?? '-';
                    @endphp
                    <tr>
                        <th scope="row" class="text-center">{{ $i + 1 }}</th>
                        <td>
                            <div class="fw-medium">{{ $line->product->name ?? '-' }}</div>
                            <div><x-ui.code :value="$line->product->code ?? null" empty="" /></div>
                        </td>
                        <td class="small">{{ $line->product?->specification ?? '-' }}</td>
                        <td class="small">{{ $line->uom?->name ?? '-' }}</td>
                        <td class="text-end">{{ format_qty($line->expected_qty) }}</td>
                        <td class="text-end">
                            <span class="{{ $actualQty < $line->expected_qty ? 'text-warning' : 'text-success' }}">
                                {{ format_qty($actualQty) }}
                            </span>
                        </td>
                        <td>
                            @if ($firstDetail?->location)
                                <div class="fw-medium">{{ $firstDetail->location->name }}</div>
                                <div><x-ui.code :value="$firstDetail->location->code" empty="" /></div>
                            @else
                                <span class="text-body-secondary small">-</span>
                            @endif
                        </td>
                        <td>
                            @if ($firstDetail?->receiver)
                                <div class="fw-medium">{{ $firstDetail->receiver->name }}</div>
                                <div><x-ui.code :value="$firstDetail->receiver->code" empty="" /></div>
                            @else
                                <span class="text-body-secondary small">-</span>
                            @endif
                        </td>
                        <td><x-ui.code :value="$line->sn?->code" /></td>
                        <td>
                            @if($tracking === 2 && $lotNumber === '-')
                                <span class="text-danger small">Chưa có lot</span>
                            @else
                                <x-ui.code :value="$lotNumber !== '-' ? $lotNumber : null" />
                            @endif
                        </td>
                        <td class="small">
                            @if($tracking === 2 && $serialNumbers !== '')
                                <x-ui.code :value="$serialNumbers" />
                            @elseif($tracking === 2)
                                <span class="text-danger">Chưa có serial</span>
                            @else
                                -
                            @endif
                        </td>
                        <td class="small">{{ $firstDetail->sub_warehouse ?? '-' }}</td>
                        <td class="small">{{ $line->note ?? '-' }}</td>
                    </tr>
                @empty
                    <x-ui.empty-state :colspan="13" icon="cil-truck" text="Không có dòng chi tiết." />
                @endforelse
            </tbody>
        </table>
    </div>

    <x-slot:footer>
        <small class="text-body-secondary">
            Tổng dòng: <strong>{{ $issue->lines->count() }}</strong>
        </small>
    </x-slot:footer>
</x-ui.section-card>

{{-- NÚT HỦY & MODAL XÁC NHẬN --}}
@if($issue->status === \App\Enums\DocumentStatus::Draft)
<div class="d-flex gap-2 justify-content-end mt-3">
    @can('cancel', $issue)
    <button type="button" class="btn btn-outline-danger" data-coreui-toggle="modal" data-coreui-target="#cancelModal">
        Hủy
    </button>
    @endcan
</div>

<x-ui.confirm-modal
    id="confirmModal"
    title="Xác nhận duyệt"
    confirm-label="Duyệt"
    cancel-label="Đóng"
    variant="success"
    :action="route('issues.complete', $issue)"
    :lock-version="$issue->lock_version">
    <div class="text-center">
        <p class="text-body-secondary mb-1">
            Xác nhận đã xuất đủ hàng theo phiếu<br>
            <strong class="text-body">{{ $issue->code }}</strong>?
        </p>
        <p class="text-danger mb-0">
            Tồn kho sẽ bị trừ thực tế và không thể hoàn tác.
            Nếu số lượng thực xuất khác dự kiến, vui lòng chỉnh sửa phiếu trước.
        </p>
    </div>
</x-ui.confirm-modal>

<x-ui.confirm-modal
    id="cancelModal"
    title="Xác nhận hủy"
    confirm-label="Hủy"
    cancel-label="Đóng"
    variant="danger"
    :action="route('issues.cancel', $issue)"
    :lock-version="$issue->lock_version">
    <div class="text-center">
        <p class="text-body-secondary mb-1">
            Bạn có chắc muốn hủy phiếu<br>
            <strong class="text-body">{{ $issue->code }}</strong>?
        </p>
        <p class="text-danger mb-0">Thao tác này không thể hoàn tác.</p>
    </div>
</x-ui.confirm-modal>
@endif

@endsection
