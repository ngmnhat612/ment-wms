@extends('layouts.app')

@section('title', 'Phiếu nhập ' . $receipt->code)

@section('breadcrumb')
<li class="breadcrumb-item">Nghiệp vụ kho</li>
<li class="breadcrumb-item"><a href="{{ route('stock-movements.index') }}">Nhập/Xuất</a></li>
<li class="breadcrumb-item active">{{ $receipt->code }}</li>
@endsection

@section('content')

<x-ui.page-header :title="$receipt->code">
    <x-slot:badge>
        <x-ui.status-badge :status="$receipt->status" />
    </x-slot:badge>
    <x-slot:actions>
        @if($receipt->status === \App\Enums\DocumentStatus::Draft)
            @can('approve', $receipt)
                <x-ui.button variant="approve" data-coreui-toggle="modal" data-coreui-target="#confirmModal" />
            @endcan

            @can('update', $receipt)
                <x-ui.button variant="edit" :href="route('receipts.edit', $receipt)" />
            @endcan
        @endif

        @if($receipt->status !== \App\Enums\DocumentStatus::Cancelled)
            @can('print', $receipt)
                <x-ui.button variant="print" :href="route('receipts.print', $receipt)" target="_blank" rel="noopener" />
            @endcan
        @endif

        <x-ui.button variant="back" :href="route('stock-movements.index')" />
    </x-slot:actions>
</x-ui.page-header>

<x-ui.section-card title="Thông tin phiếu" class="mb-3">
    <div class="row g-3">
        <x-ui.meta-item label="Mã phiếu" class="col-md-3">
            <x-ui.code :value="$receipt->code" />
        </x-ui.meta-item>
        <x-ui.meta-item label="Phiếu liên kết" class="col-md-3">
            @php
                $linkedRequestUrl = ($receipt->stockInRequest && auth()->user()?->can('view', $receipt->stockInRequest))
                    ? route('stock-in-requests.show', $receipt->stockInRequest)
                    : null;
            @endphp
            <x-ui.code
                :value="$receipt->stockInRequest?->code"
                :href="$linkedRequestUrl" />
        </x-ui.meta-item>
        <x-ui.meta-item label="Ngày nhập" :value="format_date($receipt->receipt_date)" class="col-md-3" />
        <x-ui.meta-item label="Ghi chú" :value="$receipt->note" class="col-md-3" />
    </div>
</x-ui.section-card>

<x-ui.section-card title="Chi tiết phiếu" flush>
    <x-ui.data-table :wrapped="false">
        <x-slot:head>
            <tr>
                <th class="text-center col-idx">#</th>
                <th class="col-min-180">Vật tư</th>
                <th class="col-sm">TSKT</th>
                <th class="col-xs">ĐVT</th>
                <th class="col-sm text-end">Nhập</th>
                <th class="col-sm text-end">Thực nhập</th>
                <th class="col-md">Vị trí</th>
                <th class="col-md">Người nhận</th>
                <th class="col-sm">SN</th>
                <th class="text-center col-sm">Lô</th>
                <th class="col-min-200">Sê-ri</th>
                <th class="col-sm">Kho phụ</th>
                <th class="col-min-120">Ghi chú</th>
            </tr>
        </x-slot:head>

        @forelse($receipt->lines as $li => $line)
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
                    ?? null;
            @endphp
            <tr>
                <th scope="row" class="text-center">{{ $li + 1 }}</th>
                <td><x-ui.entity-cell :name="$line->product->name ?? null" :code="$line->product->code ?? null" /></td>
                <td class="small">{{ $line->product?->specification ?? '-' }}</td>
                <td class="small">{{ $line->uom?->name ?? '-' }}</td>
                <td class="text-end">{{ format_qty($line->expected_qty) }}</td>
                <td class="text-end"><x-ui.qty :value="$actualQty" type="in" /></td>
                <td><x-ui.entity-cell :name="$firstDetail?->location?->name" :code="$firstDetail?->location?->code" /></td>
                <td><x-ui.entity-cell :name="$firstDetail?->receiver?->name" :code="$firstDetail?->receiver?->code" /></td>
                <td><x-ui.code :value="$line->sn?->code" /></td>
                <td class="text-center"><x-ui.lot :value="$lotNumber" /></td>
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
    </x-ui.data-table>

    <x-slot:footer>
        <small class="text-body-secondary">
            Tổng dòng: <strong>{{ $receipt->lines->count() }}</strong>
        </small>
    </x-slot:footer>
</x-ui.section-card>

@if($receipt->status === \App\Enums\DocumentStatus::Draft)
<div class="d-flex gap-2 justify-content-end mt-3">
    @can('cancel', $receipt)
        <x-ui.button variant="cancel" data-coreui-toggle="modal" data-coreui-target="#cancelModal" />
    @endcan
</div>

<x-ui.confirm-modal
    id="confirmModal"
    title="Xác nhận duyệt"
    confirm-label="Duyệt"
    cancel-label="Đóng"
    variant="success"
    :action="route('receipts.approve', $receipt)"
    :lock-version="$receipt->lock_version">
    <div class="text-center">
        <p class="text-body-secondary mb-1">
            Xác nhận đã nhận đủ hàng theo phiếu<br>
            <strong class="text-body">{{ $receipt->code }}</strong>?
        </p>
        <p class="text-success mb-0">Tồn kho sẽ được cập nhật và không thể hoàn tác.</p>
    </div>
</x-ui.confirm-modal>

<x-ui.confirm-modal
    id="cancelModal"
    title="Xác nhận hủy"
    confirm-label="Hủy"
    cancel-label="Đóng"
    variant="danger"
    :action="route('receipts.cancel', $receipt)"
    :lock-version="$receipt->lock_version">
    <div class="text-center">
        <p class="text-body-secondary mb-1">
            Bạn có chắc muốn hủy phiếu<br>
            <strong class="text-body">{{ $receipt->code }}</strong>?
        </p>
        <p class="text-danger mb-0">Thao tác này không thể hoàn tác.</p>
    </div>
</x-ui.confirm-modal>
@endif

@endsection
