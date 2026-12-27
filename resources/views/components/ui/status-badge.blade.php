{{--
    Badge trạng thái chuẩn duy nhất (kiểu subtle).
    - Ưu tiên truyền Enum có label() & badgeClass(): <x-ui.status-badge :status="$doc->status" />
    - Hoặc truyền màu ngữ nghĩa cho giá trị không phải Enum: <x-ui.status-badge label="Hợp lệ" color="success" />
--}}
@props(['status' => null, 'label' => null, 'color' => 'secondary'])

@php
    $badgeClass = $status !== null
        ? $status->badgeClass()
        : "badge bg-{$color}-subtle text-{$color} border border-{$color}-subtle";
    $badgeLabel = $status !== null
        ? $status->label()
        : ($label ?? $slot);
@endphp

<span {{ $attributes->merge(['class' => $badgeClass]) }}>{{ $badgeLabel }}</span>
