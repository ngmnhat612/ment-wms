<meta charset="utf-8">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=device-width, initial-scale=1.0, shrink-to-fit=no">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title', 'MenT WMS')</title>

<link rel="icon" type="image/png" href="{{ asset('images/MENT.ico') }}">

<link rel="stylesheet" href="{{ asset('vendor/coreui/simplebar/simplebar.min.css') }}">

<link rel="stylesheet" href="{{ asset('vendor/coreui/css/style.min.css') }}">
<link rel="stylesheet" href="{{ asset('vendor/coreui/css/chip-component.css') }}">

<link rel="stylesheet" href="{{ asset('vendor/coreui/chartjs/coreui-chartjs.css') }}">

@vite('resources/css/app.css')

@stack('styles')
