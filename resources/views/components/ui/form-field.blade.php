{{--
    Nhãn + ô nhập + lỗi validate. Thuộc tính khác (step, maxlength, placeholder, readonly...) gắn vào input.
    Select / textarea: truyền control vào slot (tự thêm is-invalid, old()).
    Hỗ trợ error-bag cho form dùng named error bag (vd. error-bag="updatePassword").
--}}
@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'required' => false,
    'help' => null,
    'errorBag' => 'default',
])

@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = $attributes->get('id', str_replace('.', '_', $key));
    $bag = isset($errors) ? $errors->getBag($errorBag) : null;
    $error = $bag ? $bag->first($key) : '';

    if ($type === 'date' && $value instanceof \DateTimeInterface) {
        $value = $value->format('Y-m-d');
    }

    $current = $type === 'password' ? null : old($key, $value);
    $current = is_array($current) ? $value : $current;
    $isReadonly = (bool) $attributes->get('readonly', false);
@endphp

<label for="{{ $id }}" class="form-label fw-medium">
    {{ $label }}
    @if ($required)<span class="text-danger">*</span>@endif
</label>

@if ($slot->isNotEmpty())
    {{ $slot }}
@else
    <input type="{{ $type }}" name="{{ $name }}" id="{{ $id }}" value="{{ $current }}" @required($required)
        {{ $attributes->except('id')->class([
            'form-control',
            'is-invalid' => $error,
            'bg-body-secondary' => $isReadonly,
        ]) }}>
@endif

@if ($error)
    <div class="invalid-feedback d-block">{{ $error }}</div>
@endif

@if ($help)
    <div class="form-text">{{ $help }}</div>
@endif
