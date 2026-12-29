@props([
    'name' => 'search',
    'value' => null,
    'placeholder' => 'Tìm kiếm...',
    'maxlength' => 200,
    'label' => null,
    'id' => null,
    'inputClass' => '',
])

@php
    $currentValue = $value ?? request($name);
    $ariaLabel = $label ?? $placeholder;
@endphp

<div {{ $attributes->class('input-group') }}>
    <span class="input-group-text">
        <x-ui.icon name="cil-search" />
    </span>
    <input type="text"
           class="form-control {{ $inputClass }}"
           name="{{ $name }}"
           @if ($id) id="{{ $id }}" @endif
           @if ($maxlength) maxlength="{{ $maxlength }}" @endif
           value="{{ $currentValue }}"
           placeholder="{{ $placeholder }}"
           aria-label="{{ $ariaLabel }}">
</div>
