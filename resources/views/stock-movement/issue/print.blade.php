@php
    $receivers = $issue->lines->flatMap->details->pluck('receiver')->filter()->unique('id')->values();
@endphp
@include('stock-movement.partials.print-sheet', [
    'document'      => $issue,
    'title'         => 'Phiếu xuất kho',
    'warehouseText' => 'Kho xuất',
    'dateText'      => 'Ngày xuất',
    'date'          => $issue->issue_date,
    'request'       => $issue->stockOutRequest,
    'actualText'    => 'SL thực xuất',
    'receivers'     => $receivers,
    'signers'       => [
        ['Người lập phiếu', $issue->createdBy?->employee?->name],
        ['Thủ kho', null],
        ['Người nhận hàng', $receivers->count() === 1 ? $receivers->first()->name : null],
        ['Người duyệt', $issue->approvedBy?->employee?->name],
    ],
])
