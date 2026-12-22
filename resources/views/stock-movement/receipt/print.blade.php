@php
    $receivers = $receipt->lines->flatMap->details->pluck('receiver')->filter()->unique('id')->values();
@endphp
@include('stock-movement.partials.print-sheet', [
    'document'      => $receipt,
    'title'         => 'Phiếu nhập kho',
    'warehouseText' => 'Kho nhập',
    'dateText'      => 'Ngày nhập',
    'date'          => $receipt->receipt_date,
    'request'       => $receipt->stockInRequest,
    'actualText'    => 'SL thực nhập',
    'receivers'     => $receivers,
    'signers'       => [
        ['Người lập phiếu', $receipt->createdBy?->employee?->name],
        ['Người giao hàng', null],
        ['Người nhận hàng', $receivers->count() === 1 ? $receivers->first()->name : null],
        ['Thủ kho', null],
        ['Người duyệt', $receipt->approvedBy?->employee?->name],
    ],
])
