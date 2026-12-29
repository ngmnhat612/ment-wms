@props([
    'name',
    'options' => [],
    'value' => null,
    'placeholder' => 'Chọn...',
    'emptyLabel' => null,
    'cleaner' => true,
    'autosubmit' => false,
    'required' => false,
    'disabled' => false,
    'id' => null,
    'label' => null,
    'optionValue' => 'id',
    'optionLabel' => 'name',
    'optionCode' => null,
    'errorBag' => 'default',
])

@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $currentValue = $value ?? request($key);
    $ariaLabel = $label ?? $placeholder;
    $emptyText = $emptyLabel ?? $placeholder;
    $bag = isset($errors) ? $errors->getBag($errorBag) : null;
    $hasError = $bag ? $bag->has($key) : false;
@endphp

<select name="{{ $name }}"
        @if ($id) id="{{ $id }}" @endif
        data-wms-autocomplete
        data-wms-cleaner="{{ $cleaner ? 'true' : 'false' }}"
        data-wms-placeholder="{{ $placeholder }}"
        aria-label="{{ $ariaLabel }}"
        @if ($autosubmit) onchange="this.form && this.form.submit()" @endif
        @required($required)
        @disabled($disabled)
        {{ $attributes->class(['form-select', 'is-invalid' => $hasError]) }}>
    @if ($emptyText !== false)
        <option value="">{{ $emptyText }}</option>
    @endif

    @if ($slot->isNotEmpty())
        {{ $slot }}
    @else
        @foreach ($options as $optKey => $opt)
            @php
                if (is_object($opt)) {
                    $val = data_get($opt, $optionValue);
                    $codeVal = $optionCode ? data_get($opt, $optionCode) : null;
                    $lblVal = data_get($opt, $optionLabel);
                    $text = filled($codeVal) ? ($codeVal . (filled($lblVal) ? ' - ' . $lblVal : '')) : (string) $lblVal;
                } elseif (is_array($opt)) {
                    $val = $opt[$optionValue] ?? $optKey;
                    $codeVal = $optionCode ? ($opt[$optionCode] ?? null) : null;
                    $lblVal = $opt[$optionLabel] ?? '';
                    $text = filled($codeVal) ? ($codeVal . (filled($lblVal) ? ' - ' . $lblVal : '')) : (string) $lblVal;
                } else {
                    $val = $optKey;
                    $text = (string) $opt;
                }
            @endphp
            <option value="{{ $val }}" @selected((string) $currentValue !== '' && (string) $currentValue === (string) $val)>
                {{ $text }}
            </option>
        @endforeach
    @endif
</select>
