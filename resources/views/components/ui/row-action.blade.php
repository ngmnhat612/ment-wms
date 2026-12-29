@props([
    'type' => 'detail',
    'href' => null,
    'title' => null,
    'icon' => null,
    'color' => null,
    'deleteId' => null,
    'deleteName' => null,
    'deleteModal' => null,
])

@php
    $presets = [
        'detail' => ['color' => 'primary', 'icon' => 'cil-list',   'title' => 'Xem chi tiết'],
        'edit'   => ['color' => 'primary', 'icon' => 'cil-pencil', 'title' => 'Chỉnh sửa'],
        'delete' => ['color' => 'danger',  'icon' => 'cil-trash',  'title' => 'Xóa'],
    ];

    $preset = $presets[$type] ?? ['color' => 'primary', 'icon' => 'cil-options', 'title' => 'Thao tác'];
    $resolvedColor = $color ?? $preset['color'];
    $resolvedIcon = $icon ?? $preset['icon'];
    $resolvedTitle = $title ?? $preset['title'];
    $isDeleteTrigger = $type === 'delete' && $deleteId !== null;
@endphp

@if (filled($href))
    <a href="{{ $href }}"
       title="{{ $resolvedTitle }}"
       aria-label="{{ $resolvedTitle }}"
       {{ $attributes->class(['btn', 'btn-sm', "btn-outline-{$resolvedColor}"]) }}>
        <x-ui.icon :name="$resolvedIcon" />
    </a>
@else
    <button type="button"
            title="{{ $resolvedTitle }}"
            aria-label="{{ $resolvedTitle }}"
            @if ($isDeleteTrigger)
                data-delete-trigger
                data-delete-id="{{ $deleteId }}"
                data-delete-name="{{ $deleteName ?? '' }}"
                @if ($deleteModal) data-delete-modal="{{ $deleteModal }}" @endif
            @endif
            {{ $attributes->class(['btn', 'btn-sm', "btn-outline-{$resolvedColor}"]) }}>
        <x-ui.icon :name="$resolvedIcon" />
    </button>
@endif
