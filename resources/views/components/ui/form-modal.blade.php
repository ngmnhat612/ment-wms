@props([
    'id',
    'formId',
    'title' => 'Thêm mới',
    'titleId' => null,
    'methodId' => 'formMethod',
    'recordIdField' => null,
    'action' => '',
    'size' => null,
    'submitLabel' => 'Lưu',
    'cancelLabel' => 'Hủy',
    'submitId' => null,
    'loadingText' => 'Đang lưu...',
    'errorBag' => 'default',
    'enctype' => null,
])

@php
    $dialogClass = trim('modal-dialog modal-dialog-centered ' . ($size ? "modal-{$size}" : ''));
    $resolvedTitleId = $titleId ?? "{$id}Label";
@endphp

<div {{ $attributes->class('modal fade') }} id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $resolvedTitleId }}" aria-hidden="true">
    <div class="{{ $dialogClass }}">
        <div class="modal-content">
            <form id="{{ $formId }}" method="POST" @if (filled($action)) action="{{ $action }}" @endif @if ($enctype) enctype="{{ $enctype }}" @endif data-submit-loading="{{ $loadingText }}">
                @csrf
                @if ($methodId)
                    <input type="hidden" name="_method" id="{{ $methodId }}" value="POST">
                @endif
                @if ($recordIdField)
                    <input type="hidden" name="id" id="{{ $recordIdField }}" value="{{ old('id') }}">
                @endif

                <div class="modal-header">
                    <h5 class="modal-title" id="{{ $resolvedTitleId }}">{{ $title }}</h5>
                    <button type="button" class="btn-close" data-coreui-dismiss="modal" aria-label="Đóng"></button>
                </div>

                <div class="modal-body">
                    <x-ui.form-errors :bag="$errorBag" />
                    {{ $slot }}
                </div>

                <div class="modal-footer">
                    @isset($footer)
                        {{ $footer }}
                    @else
                        <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">{{ $cancelLabel }}</button>
                        <button type="submit" @if ($submitId) id="{{ $submitId }}" @endif class="btn btn-primary">{{ $submitLabel }}</button>
                    @endisset
                </div>
            </form>
        </div>
    </div>
</div>
