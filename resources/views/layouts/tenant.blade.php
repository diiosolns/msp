<!doctype html>
@php
    // D-39: branding comes from the institution (server side); platform pages use the standard look.
    $brandingPlatform = (bool) ($platformLayout ?? request()->routeIs('platform.*'));
    $brandingTenantId = $brandingPlatform ? null : \App\Support\Ui\ViewerIdentity::tenant(auth()->user(), request()->attributes->get('tenant'))?->id;
@endphp
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-navbar-position="vertical" {!! \App\Services\Tenants\InstitutionBranding::attributes($brandingTenantId) !!} data-msp-i18n="{{ \App\Support\Ui\Asset::scriptStrings() }}">
  <head>
    <!-- BEGIN META -->
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', config('app.name', 'Microfinance SaaS Platform'))</title>
    <meta name="description" content="{{ config('app.name', 'Microfinance SaaS Platform') }}" />

    <link rel="icon" href="{{ asset('assets/favicon.ico') }}" type="image/x-icon" />
    <link rel="shortcut icon" href="{{ asset('assets/favicon.ico') }}" type="image/x-icon" />
    <!-- END META -->

    <!-- BEGIN GLOBAL MANDATORY STYLES -->
    <link href="{{ asset('assets/tabler/dist/css/tabler.min.css') }}" rel="stylesheet" />
    <!-- Theme settings (accent, base, radius, font) -->
    <link href="{{ asset('assets/tabler/dist/css/tabler-themes.min.css') }}" rel="stylesheet" />
    <!-- Shared interface styles (Phase 7B) -->
    <link href="{{ \App\Support\Ui\Asset::url('assets/msp/msp.css') }}" rel="stylesheet" />
    <link href="{{ \App\Support\Ui\Asset::url('assets/msp/icons.css') }}" rel="stylesheet" />
    <!-- END GLOBAL MANDATORY STYLES -->

    {{-- Phase 7B: page-specific libraries (charts, maps, enhanced selects) are pushed by the pages that use them,
         e.g. @include('partials.assets.charts'); the flags, socials, payments, marketing and vendor sheets and the
         jsvectormap styles are no longer loaded on every authenticated page. --}}
    @stack('styles')
  </head>

  <body>
      
    <!-- BEGIN GLOBAL THEME SCRIPT -->
    {{-- D-39: only light/dark is a personal (browser) choice. Branding and layout keys that the former panel saved in
         this browser are removed so they cannot override the institution's branding. --}}
    <script>
      (function () {
        try {
          ['theme-primary', 'theme-font', 'theme-base', 'theme-radius', 'layout', 'navbar', 'navbar-position', 'navbar-style',
           'navbar-theme', 'offcanvas-style', 'sidebar'].forEach(function (key) { localStorage.removeItem('tabler-' + key) })
          var t = localStorage.getItem('tabler-theme')
          var choice = (t === 'light' || t === 'dark') ? t : (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
          document.documentElement.setAttribute('data-bs-theme', choice)
        } catch (e) {}
      })()
    </script>
    <!-- END GLOBAL THEME SCRIPT -->

    <div class="page">
      <!--  BEGIN SIDEBAR  -->
      <!-- BEGIN SIDEBAR -->
      @include('partials.sidebar')
      <!-- END SIDEBAR -->
      <!--  END SIDEBAR  -->

      <!-- BEGIN NAVBAR  -->
      
      <!-- END NAVBAR  -->

      <div class="page-wrapper">
        <!-- BEGIN PAGE HEADER -->
        @include('partials.navbar')
        <!-- END PAGE HEADER -->

        <!-- BEGIN PAGE BODY -->
        <main style=" margin-top: 0 !important;" id="content" class="page-body">
          @include('partials.breadcrumbs')
          @include('partials.flash-messages')
          @yield('content')
        </main>
        <!-- END PAGE BODY -->

        <!--  BEGIN FOOTER  -->
        @include('partials.footer')
        <!--  END FOOTER  -->
      </div>
    </div>


    <!-- BEGIN THEME SETTINGS -->
    {{-- Decision D-39 (Phase 9D): the panel (opened from the navbar) offers only the institution's branding. --}}
    @include('partials.branding-panel')
    <!-- END THEME SETTINGS -->


    <!-- BEGIN GLOBAL MANDATORY SCRIPTS -->
    <script src="{{ asset('assets/tabler/dist/js/tabler.min.js') }}" defer></script>
    <script src="{{ \App\Support\Ui\Asset::url('assets/msp/msp.js') }}" defer></script>
    <!-- END GLOBAL MANDATORY SCRIPTS -->

    {{-- Page scripts: libraries and their initialisers pushed by the page (deferred libraries run before DOMContentLoaded). --}}
    @stack('scripts')

    <script>
      // onclick, not addEventListener: a page with several navbars runs this once per navbar,
      // and assigning the property keeps it at one handler per button.
      for (const close of document.querySelectorAll('[data-navbar-notifications-close]')) {
        close.onclick = () => {
          const toggle = close.closest('.dropdown').querySelector('[data-bs-toggle="dropdown"]')
          window.tabler.bootstrap.Dropdown.getOrCreateInstance(toggle).hide()
        }
      }
    </script>

    <!-- BEGIN PAGE SCRIPTS -->
    <script>
    (function () {
      // Light/dark: a personal choice kept in this browser (navbar button). Branding: D-39, from the institution.
      function init() {
        const root = document.documentElement
        const system = window.matchMedia('(prefers-color-scheme: dark)')
        const stored = () => { try { const v = localStorage.getItem('tabler-theme'); return v === 'light' || v === 'dark' ? v : 'auto' } catch { return 'auto' } }
        function sync() {
          const dark = root.getAttribute('data-bs-theme') === 'dark'
          document.querySelectorAll('[data-msp-theme-toggle]').forEach(button => {
            button.setAttribute('aria-pressed', String(dark))
            button.title = dark ? 'Switch to light mode' : 'Switch to dark mode'
            button.querySelector('[data-msp-theme-moon]')?.classList.toggle('d-none', dark)
            button.querySelector('[data-msp-theme-sun]')?.classList.toggle('d-none', !dark)
            const label = button.querySelector('[data-msp-theme-label]')
            if (label) label.textContent = dark ? 'Light mode' : 'Dark mode'
          })
        }
        function apply(choice) {
          const resolved = choice === 'auto' ? (system.matches ? 'dark' : 'light') : choice
          root.setAttribute('data-bs-theme', resolved)
          root.style.colorScheme = resolved
          sync()
        }
        document.addEventListener('click', event => {
          if (!(event.target instanceof Element)) return
          const button = event.target.closest('[data-msp-theme-toggle]')
          if (!button) return
          event.preventDefault()
          const next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark'
          try { localStorage.setItem('tabler-theme', next) } catch {}
          apply(next)
        })
        system.addEventListener('change', () => { if (stored() === 'auto') apply('auto') })
        window.addEventListener('storage', event => { if (event.key === 'tabler-theme' || event.key === null) apply(stored()) })
        apply(stored())

        // Branding panel: preview a choice at once; Save stores it for the institution, closing without saving reverts.
        const form = document.querySelector('[data-msp-branding]')
        if (!form) return
        const saved = {}
        form.querySelectorAll('input[data-brand-attr]:checked').forEach(input => { saved[input.dataset.brandAttr] = input.value })
        const defaults = { 'theme-primary': 'blue', 'theme-font': 'sans-serif', 'theme-base': 'neutral', 'theme-radius': '1' }
        const preview = (attr, value) => value === defaults[attr] ? root.removeAttribute('data-bs-' + attr) : root.setAttribute('data-bs-' + attr, value)
        form.addEventListener('change', event => {
          const input = event.target
          if (input instanceof HTMLInputElement && input.dataset.brandAttr) preview(input.dataset.brandAttr, input.value)
        })
        form.querySelector('[data-msp-branding-defaults]')?.addEventListener('click', () => {
          Object.entries(defaults).forEach(([attr, value]) => {
            const input = form.querySelector('input[data-brand-attr="' + attr + '"][value="' + value + '"]')
            if (input) input.checked = true
            preview(attr, value)
          })
        })
        let submitting = false
        form.addEventListener('submit', () => { submitting = true })
        form.addEventListener('hidden.bs.offcanvas', () => {
          if (submitting) return
          Object.entries(saved).forEach(([attr, value]) => {
            const input = form.querySelector('input[data-brand-attr="' + attr + '"][value="' + value + '"]')
            if (input) input.checked = true
            preview(attr, value)
          })
        })
      }
      if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true })
      else init()
    })()
    </script>
    <!-- END PAGE SCRIPTS -->
  </body>
</html>
