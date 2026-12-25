{{-- Hiển thị mã chứng từ / mã vật tư chuẩn, tùy chọn bọc link. --}}
@props(['value' => null, 'href' => null, 'empty' => '—'])

@php
    $text = $value ?? trim((string) $slot);
@endphp

@if (blank($text))
    <span class="text-body-secondary">{{ $empty }}</span>
@elseif (filled($href))
    <a href="{{ $href }}" class="text-decoration-none">
        <code {{ $attributes->class('text-primary fw-medium') }}>{{ $text }}</code>
    </a>
@else
    <code {{ $attributes->class('text-primary fw-medium') }}>{{ $text }}</code>
@endif
