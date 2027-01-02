@section('title', 'Đăng nhập')
<!DOCTYPE html>
<html lang="vi" data-coreui-theme="light">
<head>
    @include('layouts.partials.head')
</head>
<body class="bg-body-tertiary min-vh-100 d-flex flex-row align-items-center">

    <div class="container py-4">
        <div class="row justify-content-center">
            <div class="col-lg-8">

                <div class="card-group d-block d-md-flex row">

                    <div class="card col-md-7 p-4 mb-0">
                        <div class="card-body">

                            <h1 class="h3 fw-semibold mb-1">Đăng nhập</h1>
                            <p class="text-body-secondary small mb-4">Đăng nhập Hệ thống Quản lý Kho MenT WMS</p>

                            @if (session('status'))
                                <x-ui.alert type="success" class="mb-3">{{ session('status') }}</x-ui.alert>
                            @endif

                            <form method="POST" action="{{ route('login') }}">
                                @csrf

                                <div class="input-group mb-3">
                                    <span class="input-group-text">
                                        <x-ui.icon name="cil-user" />
                                    </span>
                                    <input class="form-control @error('username') is-invalid @enderror"
                                           type="text"
                                           name="username"
                                           value="{{ old('username') }}"
                                           placeholder="Tên đăng nhập"
                                           autocomplete="username"
                                           autofocus>
                                    @error('username')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="input-group mb-4">
                                    <span class="input-group-text">
                                        <x-ui.icon name="cil-lock-locked" />
                                    </span>
                                    <input class="form-control @error('password') is-invalid @enderror"
                                           type="password"
                                           name="password"
                                           placeholder="Mật khẩu"
                                           autocomplete="current-password">
                                    @error('password')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="form-check mb-4">
                                    <input class="form-check-input" type="checkbox" name="remember" id="remember">
                                    <label class="form-check-label" for="remember">Ghi nhớ đăng nhập</label>
                                </div>

                                <button class="btn btn-primary px-4" type="submit">Đăng nhập</button>

                            </form>
                        </div>
                    </div>

                    <div class="card col-md-5 text-white bg-primary py-5">
                        <div class="card-body text-center d-flex flex-column justify-content-center align-items-center gap-3">
                            <img src="{{ asset('images/MENT.ico') }}"
                                 alt="Logo MenT WMS"
                                 class="wms-login-logo">
                            <div>
                                <h2 class="h4 fw-semibold mb-1">MenT WMS</h2>
                                <p class="small mb-0 opacity-75">Hệ thống Quản lý Kho MenT</p>
                            </div>
                            <a href="{{ route('user-guide') }}"
                               target="_blank"
                               rel="noopener"
                               class="btn btn-outline-light btn-sm mt-2">
                                <x-ui.icon name="cil-book" size="sm" class="me-1" />
                                Hướng dẫn sử dụng
                            </a>
                        </div>
                    </div>

                </div>

            </div>
        </div>
    </div>

    <script src="{{ asset('vendor/coreui/js/coreui.bundle.min.js') }}"></script>

</body>
</html>
