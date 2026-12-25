<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('layouts.partials.head')
</head>
<body class="min-vh-100 d-flex align-items-center">
    <div class="container py-4">
        <div class="row justify-content-center">
            <div class="col-12 col-sm-8 col-md-5 col-lg-4">
                {{ $slot }}
            </div>
        </div>
    </div>
    <script src="{{ asset('vendor/coreui/js/coreui.bundle.min.js') }}"></script>
</body>
</html>
