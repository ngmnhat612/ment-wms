@props([
    'name' => 'status',
    'idPrefix' => 'status',
    'value' => 1,
    'label' => 'Trạng thái',
    'showLabel' => true,
])

@php
    $selected = (string) old($name, $value);
@endphp

<div {{ $attributes }}>
    @if ($showLabel)
        <label class="form-label fw-medium">{{ $label }}</label>
    @endif
    <div class="d-flex gap-3">
        <div class="form-check">
            <input class="form-check-input" type="radio" name="{{ $name }}"
                   id="{{ $idPrefix }}Active" value="1" @checked($selected === '1')>
            <label class="form-check-label text-success" for="{{ $idPrefix }}Active">Hoạt động</label>
        </div>
        <div class="form-check">
            <input class="form-check-input" type="radio" name="{{ $name }}"
                   id="{{ $idPrefix }}Inactive" value="0" @checked($selected === '0')>
            <label class="form-check-label text-secondary" for="{{ $idPrefix }}Inactive">Ngưng hoạt động</label>
        </div>
    </div>
</div>
