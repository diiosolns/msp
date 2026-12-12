<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-msp-i18n="{{ \App\Support\Ui\Asset::scriptStrings() }}">
  <head>
    <!-- BEGIN META -->
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
    <meta http-equiv="X-UA-Compatible" content="ie=edge" />
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', config('app.name', 'Microfinance Management System'))</title>
    <meta name="description" content="{{ config('app.name', 'Microfinance Management System') }}" />

    <link rel="icon" href="{{ asset('assets/favicon.ico') }}" type="image/x-icon" />
    <link rel="shortcut icon" href="{{ asset('assets/favicon.ico') }}" type="image/x-icon" />
    <!-- END META -->

    <!-- BEGIN GLOBAL MANDATORY STYLES -->
    <link href="{{ asset('assets/tabler/dist/css/tabler.min.css') }}" rel="stylesheet" />
    <!-- END GLOBAL MANDATORY STYLES -->

    <!-- Theme settings (accent, base, radius, font) and shared interface styles (Phase 7B) -->
    <link href="{{ asset('assets/tabler/dist/css/tabler-themes.min.css') }}" rel="stylesheet" />
    <link href="{{ \App\Support\Ui\Asset::url('assets/msp/msp.css') }}" rel="stylesheet" />
    <link href="{{ \App\Support\Ui\Asset::url('assets/msp/icons.css') }}" rel="stylesheet" />
    @stack('styles')
  </head>

  <body>
    <!-- BEGIN GLOBAL THEME SCRIPT -->
    <script src="{{ asset('assets/tabler/dist/js/tabler-theme.min.js') }}"></script>
    <!-- END GLOBAL THEME SCRIPT -->


    <!-- BEGIN PAGE CONTENT -->
    @yield('content')
    <!-- END PAGE CONTENT -->


    <!-- BEGIN GLOBAL MANDATORY SCRIPTS -->
    <script src="{{ asset('assets/tabler/dist/js/tabler.min.js') }}" defer></script>
    <script src="{{ \App\Support\Ui\Asset::url('assets/msp/msp.js') }}" defer></script>
    <!-- END GLOBAL MANDATORY SCRIPTS -->
    @stack('scripts')

    <!-- BEGIN PAGE SCRIPTS -->

    <!-- END PAGE SCRIPTS -->
  </body>
</html>
