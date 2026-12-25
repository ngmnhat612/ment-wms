@extends('layouts.app')

@section('title', 'Chi tiết giao dịch #' . $ledger->id)

@section('breadcrumb')
  <li class="breadcrumb-item">Tồn kho</li>
  <li class="breadcrumb-item"><a href="{{ route('inventory.ledger') }}">Nhật ký giao dịch</a></li>
  <li class="breadcrumb-item active">Giao dịch #{{ $ledger->id }}</li>
@endsection

@section('content')
  <x-ui.page-header :title="'Giao dịch #' . $ledger->id">
    <x-slot:badge>
      <x-ui.status-badge :status="$ledger->transaction_type" />
    </x-slot:badge>
    <x-slot:actions>
      <a href="{{ route('inventory.ledger') }}" class="btn btn-outline-secondary">Quay lại</a>
    </x-slot:actions>
  </x-ui.page-header>

  <x-ui.section-card title="Thông tin giao dịch">
    <dl class="row mb-0">
      @foreach ([
        'Loại giao dịch' => $ledger->transaction_type->label(),
        'Thời điểm' => format_date($ledger->transaction_date, 'd/m/Y H:i'),
        'Vật tư' => $ledger->product->code . ' — ' . $ledger->product->name,
        'Đơn vị tính' => $ledger->product->uom?->name,
        'Kho' => $ledger->warehouse->name,
        'Vị trí' => $ledger->location->code,
        'Lô' => $ledger->lot?->lot_number,
        'Sê-ri' => $ledger->serial?->serial_number,
        'Số lượng biến động' => ($ledger->direction === \App\Enums\LedgerDirection::In ? '+' : '−') . format_qty($ledger->quantity),
        'Tồn trước' => format_qty($balanceBefore, 3, '0'),
        'Tồn sau' => format_qty($ledger->balance_after, 3, '0'),
        'Vị trí nguồn' => $fromLeg?->location->code,
        'Vị trí đích' => $toLeg?->location->code,
        'Người thực hiện' => $ledger->createdBy?->employee?->unique_name ?? $ledger->createdBy?->username,
        'Lý do / ghi chú' => $ledger->note,
      ] as $label => $value)
        @if (filled($value))
          <dt class="col-sm-3 text-body-secondary fw-medium">{{ $label }}</dt>
          <dd class="col-sm-9">{{ $value }}</dd>
        @endif
      @endforeach
      <dt class="col-sm-3 text-body-secondary fw-medium">Chứng từ</dt>
      <dd class="col-sm-9 mb-0">
        <x-ui.code :value="$ledger->reference_code" :href="$documentUrl" />
      </dd>
    </dl>
  </x-ui.section-card>
@endsection
