@props([
    'name' => null,
    'options' => [],
    'values' => [],
    'placeholder' => null,
    'allowCreate' => false,
    'cleaner' => true,
    'separator' => ' ',
    'arrayInput' => false,
    'sm' => false,
    'id' => null,
    'optionValue' => 'id',
    'optionLabel' => 'name',
])

@php
    $selectedValues = collect($values)->map(fn ($v) => (string) $v)->all();
    $placeholderText = $placeholder ?? ($allowCreate ? 'Nhập mã, nhấn Enter/Space' : 'Chọn...');
@endphp

@if ($allowCreate)
    <div @if ($id) id="{{ $id }}" @endif
         data-wms-multi-select
         data-wms-allow-create="true"
         data-wms-cleaner="{{ $cleaner ? 'true' : 'false' }}"
         data-wms-placeholder="{{ $placeholderText }}"
         @if ($name) data-wms-name="{{ $name }}" @endif
         data-wms-separator="{{ $separator }}"
         @if ($arrayInput) data-wms-array-input="true" @endif
         @if ($sm) data-wms-sm="true" @endif
         data-wms-values='@json(array_values($selectedValues))'
         {{ $attributes }}></div>
@else
    <select @if ($name) name="{{ $name }}" @endif
            @if ($id) id="{{ $id }}" @endif
            multiple
            data-wms-multi-select
            data-wms-cleaner="{{ $cleaner ? 'true' : 'false' }}"
            data-wms-placeholder="{{ $placeholderText }}"
            {{ $attributes->class(['form-select', 'form-select-sm' => $sm]) }}>
        @if ($slot->isNotEmpty())
            {{ $slot }}
        @else
            @foreach ($options as $optKey => $opt)
                @php
                    if (is_object($opt)) {
                        $val = (string) data_get($opt, $optionValue);
                        $text = (string) data_get($opt, $optionLabel);
                    } elseif (is_array($opt)) {
                        $val = (string) ($opt[$optionValue] ?? $optKey);
                        $text = (string) ($opt[$optionLabel] ?? $val);
                    } else {
                        $val = is_int($optKey) ? (string) $opt : (string) $optKey;
                        $text = (string) $opt;
                    }
                @endphp
                <option value="{{ $val }}" @selected(in_array($val, $selectedValues, true))>{{ $text }}</option>
            @endforeach
        @endif
    </select>
@endif
