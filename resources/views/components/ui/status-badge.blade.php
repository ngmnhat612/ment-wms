{{-- Badge trạng thái: chữ và màu lấy từ Enum (label(), badgeClass()). Dùng: <x-ui.status-badge :status="$doc->status" /> --}}
@props(['status'])

<span {{ $attributes->merge(['class' => $status->badgeClass()]) }}>{{ $status->label() }}</span>
