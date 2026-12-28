{{--
    Modal xác nhận hành động chuẩn CoreUI (thay thế hoàn toàn hộp thoại xác nhận trình duyệt và các modal xác nhận lặp).
    - Chế độ 1 (có action): đặt sẵn action & method trên component, mở bằng data-coreui-toggle="modal" data-coreui-target="#...".
    - Chế độ 2 (động / gắn vào form sẵn có): dùng openConfirmModal({...}) hoặc nút [data-confirm-trigger] với data-confirm-form="#formId".
    - variant: primary | success | warning | danger.
--}}
@props([
    'id' => 'confirmModal',
    'title' => 'Xác nhận thao tác',
    'message' => '',
    'confirmLabel' => 'Xác nhận',
    'cancelLabel' => 'Hủy',
    'variant' => 'primary',
    'action' => null,
    'method' => 'POST',
    'icon' => null,
    'size' => 'sm',
    'lockVersion' => null,
])

@php
    $iconName = $icon ?? match ($variant) {
        'danger'  => 'cil-warning',
        'warning' => 'cil-warning',
        'success' => 'cil-check-circle',
        default   => 'cil-info',
    };
    $dialogClass = trim('modal-dialog modal-dialog-centered ' . ($size ? "modal-{$size}" : ''));
    $httpMethod = strtoupper($method);
@endphp

<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-hidden="true" data-confirm-modal>
    <div class="{{ $dialogClass }}">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <button type="button" class="btn-close" data-coreui-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body text-center px-4 pb-2">
                <svg class="icon icon-3xl text-{{ $variant }} mb-3" data-confirm-icon>
                    <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#' . $iconName) }}"></use>
                </svg>
                <h6 class="fw-semibold mb-1" data-confirm-title>{{ $title }}</h6>
                @if (filled($message))
                    <p class="text-body-secondary small mb-3 text-wrap-pre" data-confirm-message>{{ $message }}</p>
                @else
                    <p class="text-body-secondary small mb-3 text-wrap-pre {{ $slot->isEmpty() ? '' : 'd-none' }}" data-confirm-message></p>
                @endif
                @if ($slot->isNotEmpty())
                    <div class="text-start small mb-2" data-confirm-extra>{{ $slot }}</div>
                @endif
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-coreui-dismiss="modal">{{ $cancelLabel }}</button>
                @if (filled($action))
                    <form method="POST" action="{{ $action }}" class="d-inline" data-submit-loading="Đang xử lý...">
                        @csrf
                        @if (! in_array($httpMethod, ['GET', 'POST'], true))
                            @method($httpMethod)
                        @endif
                        @if ($lockVersion !== null)
                            <input type="hidden" name="lock_version" value="{{ $lockVersion }}">
                        @endif
                        <button type="submit" class="btn btn-{{ $variant }} btn-sm" data-confirm-submit>{{ $confirmLabel }}</button>
                    </form>
                @else
                    <button type="button" class="btn btn-{{ $variant }} btn-sm" data-confirm-submit>{{ $confirmLabel }}</button>
                @endif
            </div>
        </div>
    </div>
</div>
