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

                    @if (session('success'))
                        <x-ui.alert type="success" dismissible>{{ session('success') }}</x-ui.alert>
                    @endif

                    @if (session('error'))
                        <x-ui.alert type="danger" dismissible
                            :action-label="session('conflict_reload_url') ? 'Tải bản mới' : null"
                            :action-url="session('conflict_reload_url')">
                            {{ session('error') }}
                        </x-ui.alert>
                    @endif

                    @if (session('warning'))
                        <x-ui.alert type="warning" dismissible>{{ session('warning') }}</x-ui.alert>
                    @endif

                    @yield('content')

                </div>

            </div>
        </div>

        @include('layouts.partials.footer')

        @vite('resources/js/app.js')

    </div>

</body>

</html>
