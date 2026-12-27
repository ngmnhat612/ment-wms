{{-- Banner tổng hợp lỗi validate cho form trang hoặc form modal. --}}
@props(['bag' => 'default', 'title' => 'Vui lòng kiểm tra lại thông tin:'])

@php
    $errorBag = isset($errors) ? $errors->getBag($bag) : null;
    $messages = $errorBag ? array_values(array_unique($errorBag->all())) : [];
@endphp

@if (count($messages) > 0)
    <div {{ $attributes->class('alert alert-danger alert-dismissible fade show') }} role="alert" data-form-errors>
        <div class="d-flex align-items-start gap-2">
            <svg class="icon flex-shrink-0 mt-1">
                <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-warning') }}"></use>
            </svg>
            <div class="flex-grow-1">
                @if (count($messages) === 1)
                    {{ $messages[0] }}
                @else
                    @if (filled($title))
                        <strong class="d-block mb-1">{{ $title }}</strong>
                    @endif
                    <ul class="mb-0 ps-3">
                        @foreach ($messages as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
        <button type="button" class="btn-close" data-coreui-dismiss="alert" aria-label="Đóng"></button>
    </div>
@endif
