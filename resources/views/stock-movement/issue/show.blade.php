@extends('layouts.app')

@section('title', 'Phiếu xuất ' . $issue->code)

@section('breadcrumb')
<li class="breadcrumb-item">Nghiệp vụ kho</li>
<li class="breadcrumb-item"><a href="{{ route('stock-movements.index') }}">Nhập/Xuất</a></li>
<li class="breadcrumb-item active">{{ $issue->code }}</li>
@endsection

@section('content')

<x-ui.page-header :title="$issue->code">
    <x-slot:badge>
        <x-ui.status-badge :status="$issue->status" />
    </x-slot:badge>
    <x-slot:actions>
        @if($issue->status === \App\Enums\DocumentStatus::Draft)
            @can('complete', $issue)
                <x-ui.button variant="approve" data-coreui-toggle="modal" data-coreui-target="#confirmModal" />
            @endcan

            @can('update', $issue)
                <x-ui.button variant="edit" :href="route('issues.edit', $issue)" />
            @endcan
        @endif

        @if($issue->status !== \App\Enums\DocumentStatus::Cancelled)
            @can('print', $issue)
                <x-ui.button variant="print" :href="route('issues.print', $issue)" target="_blank" rel="noopener" />
            @endcan
        @endif

        <x-ui.button variant="back" :href="route('stock-movements.index')" />
    </x-slot:actions>
</x-ui.page-header>

<x-ui.section-card title="Thông tin phiếu" class="mb-3">
    <div class="row g-3">
        <x-ui.meta-item label="Mã phiếu" class="col-md-3">
            <x-ui.code :value="$issue->code" />
        </x-ui.meta-item>
        <x-ui.meta-item label="Phiếu liên kết" class="col-md-3">
            @php
                $linkedRequestUrl = ($issue->stockOutRequest && auth()->user()?->can('view', $issue->stockOutRequest))
                    ? route('stock-out-requests.show', $issue->stockOutRequest)
                    : null;
            @endphp
            <x-ui.code
                :value="$issue->stockOutRequest?->code"
                :href="$linkedRequestUrl" />
        </x-ui.meta-item>
        <x-ui.meta-item label="Ngày xuất" :value="format_date($issue->issue_date)" class="col-md-3" />
        <x-ui.meta-item label="Ghi chú" :value="$issue->note" class="col-md-3" />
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
                <th class="col-sm text-end">Xuất</th>
                <th class="col-sm text-end">Thực xuất</th>
                <th class="col-md">Vị trí</th>
                <th class="col-md">Người nhận</th>
                <th class="col-sm">SN</th>
                <th class="text-center col-sm">Lô</th>
                <th class="col-min-200">Sê-ri</th>
                <th class="col-sm">Kho phụ</th>
                <th class="col-min-120">Ghi chú</th>
            </tr>
        </x-slot:head>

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
                    ?? null;
            @endphp
            <tr>
                <th scope="row" class="text-center">{{ $i + 1 }}</th>
                <td><x-ui.entity-cell :name="$line->product->name ?? null" :code="$line->product->code ?? null" /></td>
                <td class="small">{{ $line->product?->specification ?? '-' }}</td>
                <td class="small">{{ $line->uom?->name ?? '-' }}</td>
                <td class="text-end">{{ format_qty($line->expected_qty) }}</td>
                <td class="text-end"><x-ui.qty :value="$actualQty" type="out" /></td>
                <td><x-ui.entity-cell :name="$firstDetail?->location?->name" :code="$firstDetail?->location?->code" /></td>
                <td><x-ui.entity-cell :name="$firstDetail?->receiver?->name" :code="$firstDetail?->receiver?->code" /></td>
                <td><x-ui.code :value="$line->sn?->code" /></td>
                <td class="text-center">
                    @if($tracking === 2 && blank($lotNumber))
                        <span class="text-danger small">Chưa có lot</span>
                    @else
                        <x-ui.lot :value="$lotNumber" />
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
    </x-ui.data-table>

    <x-slot:footer>
        <small class="text-body-secondary">
            Tổng dòng: <strong>{{ $issue->lines->count() }}</strong>
        </small>
    </x-slot:footer>
</x-ui.section-card>

@if($issue->status === \App\Enums\DocumentStatus::Draft)
<div class="d-flex gap-2 justify-content-end mt-3">
    @can('cancel', $issue)
        <x-ui.button variant="cancel" data-coreui-toggle="modal" data-coreui-target="#cancelModal" />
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
