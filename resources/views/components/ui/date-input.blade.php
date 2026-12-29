@props([
    'name',
    'prefix' => 'Từ',
    'value' => null,
    'label' => null,
    'id' => null,
    'errorBag' => 'default',
    'inputClass' => '',
])

@php
    $currentValue = $value ?? request($name);
    if ($currentValue instanceof \DateTimeInterface) {
        $currentValue = $currentValue->format('Y-m-d');
    }
    $ariaLabel = $label ?? ($prefix === 'Đến' ? 'Đến ngày' : 'Từ ngày');
    $bag = isset($errors) ? $errors->getBag($errorBag) : null;
    $hasError = $bag ? $bag->has($name) : false;
@endphp

<div {{ $attributes->class('input-group') }}>
    <span class="input-group-text">{{ $prefix }}</span>
    <input type="date"
           class="form-control {{ $hasError ? 'is-invalid' : '' }} {{ $inputClass }}"
           name="{{ $name }}"
           @if ($id) id="{{ $id }}" @endif
           value="{{ $currentValue }}"
           title="{{ $ariaLabel }}"
           aria-label="{{ $ariaLabel }}">
</div>
