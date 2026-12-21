@extends('layouts.app')

@section('title', 'Chi tiết giao dịch — Warehouse System')

@section('breadcrumb')
  <li class="breadcrumb-item">Tồn kho</li>
  <li class="breadcrumb-item"><a href="{{ route('inventory.ledger') }}">Nhật ký giao dịch</a></li>
  <li class="breadcrumb-item active">Giao dịch #{{ $ledger->id }}</li>
@endsection

@section('content')
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0 fw-semibold">Giao dịch #{{ $ledger->id }}</h4>
    <a href="{{ route('inventory.ledger') }}" class="btn btn-outline-secondary">Quay lại</a>
  </div>

  <div class="card">
    <div class="card-body">
      <dl class="row mb-0">
        @foreach ([
          'Loại giao dịch' => $ledger->transaction_type->label(),
          'Thời điểm' => $ledger->transaction_date->format('d/m/Y H:i'),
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
            <dt class="col-sm-3">{{ $label }}</dt>
            <dd class="col-sm-9">{{ $value }}</dd>
          @endif
        @endforeach
        <dt class="col-sm-3">Chứng từ</dt>
        <dd class="col-sm-9 mb-0">
          @if ($documentUrl)
            <a href="{{ $documentUrl }}">{{ $ledger->reference_code }}</a>
          @else
            {{ $ledger->reference_code }}
          @endif
        </dd>
      </dl>
    </div>
  </div>
@endsection
