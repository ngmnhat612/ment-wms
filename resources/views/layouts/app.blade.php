<!DOCTYPE html>
<html lang="vi" data-coreui-theme="light">

<head>
    @include('layouts.partials.head')
</head>

<body data-pfa="{{ session('product_form_action', '') }}">

    @include('layouts.partials.sidebar')

    <div class="wrapper d-flex flex-column min-vh-100 bg-body-tertiary">

        @include('layouts.partials.header')

        <div class="body flex-grow-1">
            <div id="main-content"
                 data-pfa="{{ session('product_form_action', '') }}"
                 data-title="@yield('title', 'MenT WMS')">

                <div class="container-fluid px-4 pb-4">

                    {{-- Alert thông báo chung --}}
                    @if (session('success'))
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <svg class="icon me-2">
                            <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-check-circle') }}"></use>
                        </svg>
                        {{ session('success') }}
                        <button type="button" class="btn-close" data-coreui-dismiss="alert" aria-label="Đóng"></button>
                    </div>
                    @endif

                    @if (session('error'))
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <svg class="icon me-2">
                            <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-warning') }}"></use>
                        </svg>
                        {{ session('error') }}
                        @if (session('conflict_reload_url'))
                            <a href="{{ session('conflict_reload_url') }}" class="alert-link ms-2">Tải bản mới</a>
                        @endif
                        <button type="button" class="btn-close" data-coreui-dismiss="alert" aria-label="Đóng"></button>
                    </div>
                    @endif

                    @if (session('warning'))
                    <div class="alert alert-warning alert-dismissible fade show" role="alert">
                        <svg class="icon me-2">
                            <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-bell') }}"></use>
                        </svg>
                        {{ session('warning') }}
                        <button type="button" class="btn-close" data-coreui-dismiss="alert" aria-label="Đóng"></button>
                    </div>
                    @endif

                    {{-- Nội dung chính của từng trang --}}
                    @yield('content')

                </div>

            </div>
        </div>

        @include('layouts.partials.footer')

        {{-- Echo (Reverb): chỉ nạp ở trang đã đăng nhập --}}
        @vite('resources/js/app.js')

    </div>

</body>

</html>
