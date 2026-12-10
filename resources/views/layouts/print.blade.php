<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>@yield('title', 'Print')</title>
    <link href="{{ asset('assets/tabler/dist/css/tabler.min.css') }}" rel="stylesheet">
    <style>@media print {.no-print{display:none!important}.card{box-shadow:none!important}}</style>
    @stack('styles')
</head>
<body class="bg-white">
    <main class="container-xl py-4">@yield('content')</main>
    @stack('scripts')
</body>
</html>
