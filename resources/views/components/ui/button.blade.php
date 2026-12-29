@props([
    'variant' => 'custom',
    'href' => null,
    'label' => null,
    'icon' => null,
    'color' => 'primary',
    'outline' => false,
    'size' => null,
    'type' => null,
    'iconOnly' => false,
])

@php
    $presets = [
        'add'          => ['color' => 'primary',   'outline' => false, 'icon' => 'cil-plus',           'label' => 'Thêm mới',   'type' => 'button'],
        'edit'         => ['color' => 'primary',   'outline' => false, 'icon' => null,                 'label' => 'Chỉnh sửa',  'type' => 'button'],
        'save'         => ['color' => 'primary',   'outline' => false, 'icon' => null,                 'label' => 'Lưu',        'type' => 'submit'],
        'approve'      => ['color' => 'success',   'outline' => false, 'icon' => null,                 'label' => 'Duyệt',      'type' => 'button'],
        'complete'     => ['color' => 'success',   'outline' => false, 'icon' => null,                 'label' => 'Hoàn thành', 'type' => 'button'],
        'cancel'       => ['color' => 'danger',    'outline' => true,  'icon' => null,                 'label' => 'Hủy',        'type' => 'button'],
        'back'         => ['color' => 'secondary', 'outline' => true,  'icon' => null,                 'label' => 'Quay lại',   'type' => 'button'],
        'print'        => ['color' => 'secondary', 'outline' => false, 'icon' => 'cil-print',          'label' => 'In phiếu',   'type' => 'button'],
        'template'     => ['color' => 'secondary', 'outline' => false, 'icon' => 'cil-cloud-download', 'label' => 'Mẫu',        'type' => 'button'],
        'excel'        => ['color' => 'success',   'outline' => false, 'icon' => 'cil-cloud-download', 'label' => 'Excel',      'type' => 'button'],
        'excel-import' => ['color' => 'success',   'outline' => false, 'icon' => 'cil-cloud-upload',   'label' => 'Excel',      'type' => 'button'],
        'pdf'          => ['color' => 'danger',    'outline' => false, 'icon' => 'cil-cloud-download', 'label' => 'PDF',        'type' => 'button'],
    ];

    $preset = $presets[$variant] ?? null;
    $resolvedColor = $preset['color'] ?? $color;
    $resolvedOutline = $preset ? $preset['outline'] : $outline;
    $resolvedIcon = $icon === false ? null : ($icon !== null ? $icon : ($preset['icon'] ?? null));
    $resolvedLabel = $label ?? ($preset['label'] ?? '');
    $resolvedType = $type ?? ($preset['type'] ?? 'button');

    $btnClass = $resolvedOutline ? "btn-outline-{$resolvedColor}" : "btn-{$resolvedColor}";
    $sizeClass = $size ? "btn-{$size}" : null;
    $content = $slot->isNotEmpty() ? $slot : $resolvedLabel;
@endphp

@if (filled($href))
    <a href="{{ $href }}"
       @if ($iconOnly && filled($resolvedLabel) && ! $attributes->has('title')) title="{{ $resolvedLabel }}" aria-label="{{ $resolvedLabel }}" @endif
       {{ $attributes->class(['btn', $btnClass, $sizeClass]) }}>
        @if ($resolvedIcon)
            <x-ui.icon :name="$resolvedIcon" :class="$iconOnly ? '' : 'me-1'" />
        @endif
        @unless ($iconOnly)
            {{ $content }}
        @endunless
    </a>
@else
    <button type="{{ $resolvedType }}"
            @if ($iconOnly && filled($resolvedLabel) && ! $attributes->has('title')) title="{{ $resolvedLabel }}" aria-label="{{ $resolvedLabel }}" @endif
            {{ $attributes->class(['btn', $btnClass, $sizeClass]) }}>
        @if ($resolvedIcon)
            <x-ui.icon :name="$resolvedIcon" :class="$iconOnly ? '' : 'me-1'" />
        @endif
        @unless ($iconOnly)
            {{ $content }}
        @endunless
    </button>
@endif
