<!doctype html>
<html lang="en" data-msp-i18n="{{ \App\Support\Ui\Asset::scriptStrings() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="@yield('meta_description', 'Microfinance management software for institutions, branches, loans, savings, accounting and reporting.')">
    
    <title>@yield('title', 'Microfinance Management System') | Microfinance SaaS Platform</title>
    <link rel="icon" href="{{ asset('assets/favicon.ico') }}" type="image/x-icon">
    <script src="{{ asset('assets/tabler/dist/js/tabler-theme.min.js') }}"></script>
    
    <link href="{{ asset('assets/tabler/dist/css/tabler.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/tabler/dist/css/tabler-flags.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/tabler/dist/css/tabler-socials.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/tabler/dist/css/tabler-payments.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/tabler/dist/css/tabler-vendors.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/tabler/dist/css/tabler-marketing.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/tabler/dist/css/tabler-themes.min.css') }}" rel="stylesheet">
    <link href="{{ \App\Support\Ui\Asset::url('assets/msp/msp.css') }}" rel="stylesheet">
    <link href="{{ \App\Support\Ui\Asset::url('assets/msp/icons.css') }}" rel="stylesheet">
    
    @stack('styles')
</head>

<body class="body-marketing body-gradient">
    <a href="#main-content" class="visually-hidden-focusable">Skip to content</a>
    
    @include('marketing.partials.header')
    
    <main id="main-content">
        @yield('content')
    </main>
    
    @include('marketing.partials.footer')
    
    <script src="{{ asset('assets/tabler/dist/libs/typed.js/dist/typed.umd.js') }}" defer></script>
    <script src="{{ asset('assets/tabler/dist/js/tabler.min.js') }}" defer></script>
    <script src="{{ \App\Support\Ui\Asset::url('assets/msp/msp.js') }}" defer></script>
    
    <script>
        (() => {
            const init = () => {
                const root = document.documentElement;
                const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');
                const form = document.getElementById('offcanvas-settings');
                const reset = document.getElementById('reset-changes');
                const memory = new Map();
                const defaults = {
                    'theme': 'auto', 'theme-base': 'neutral', 'theme-font': 'sans-serif',
                    'theme-primary': 'blue', 'theme-radius': '1', 'layout': 'default',
                    'navbar': 'default', 'navbar-position': 'horizontal', 'navbar-style': 'default',
                    'navbar-theme': 'default', 'offcanvas-style': 'default', 'sidebar': 'default'
                };
                const presets = {
                    scheme: {
                        'auto': {'theme': 'auto', 'navbar-theme': 'default'},
                        'light': {'theme': 'light', 'navbar-theme': 'default'},
                        'dark': {'theme': 'dark', 'navbar-theme': 'default'},
                        'dark-nav': {'theme': 'light', 'navbar-theme': 'dark'},
                        'colored': {'theme': 'light', 'navbar-theme': 'primary'}
                    }
                };
                const owns = (object, key) => Object.prototype.hasOwnProperty.call(object, key);
                const validTheme = value => ['auto', 'light', 'dark'].includes(value);
                const read = key => {
                    if (memory.has(key)) return memory.get(key);
                    try { return localStorage.getItem('tabler-' + key); }
                    catch { return null; }
                };
                const save = (key, value) => {
                    memory.set(key, value);
                    try {
                        if (value === null) localStorage.removeItem('tabler-' + key);
                        else localStorage.setItem('tabler-' + key, value);
                    } catch {}
                };
                const current = key => {
                    const stored = read(key);
                    if (stored !== null) return key === 'theme' && !validTheme(stored) ? 'auto' : stored;
                    return key === 'theme' ? 'auto' : root.getAttribute('data-bs-' + key) || defaults[key];
                };
                const updateButtons = () => {
                    const dark = root.getAttribute('data-bs-theme') === 'dark';
                    document.querySelectorAll('[data-msp-theme-toggle]').forEach(button => {
                        button.setAttribute('aria-pressed', String(dark));
                        button.title = dark ? 'Switch to light mode' : 'Switch to dark mode';
                        button.querySelector('[data-msp-theme-moon]')?.classList.toggle('d-none', dark);
                        button.querySelector('[data-msp-theme-sun]')?.classList.toggle('d-none', !dark);
                        const label = button.querySelector('[data-msp-theme-label]');
                        if (label) label.textContent = dark ? 'Light mode' : 'Dark mode';
                    });
                };
                const apply = (key, value) => {
                    if (key === 'theme') {
                        const choice = validTheme(value) ? value : 'auto';
                        const resolved = choice === 'auto' ? (systemTheme.matches ? 'dark' : 'light') : choice;
                        root.setAttribute('data-bs-theme', resolved);
                        root.style.colorScheme = resolved;
                        if (document.body.hasAttribute('data-bs-theme')) {
                            document.body.setAttribute('data-bs-theme', resolved);
                        }
                        updateButtons();
                    } else if (value === defaults[key]) {
                        root.removeAttribute('data-bs-' + key);
                    } else {
                        root.setAttribute('data-bs-' + key, value);
                    }
                };
                const syncForm = () => {
                    if (!form) return;
                    Object.keys(defaults).forEach(key => {
                        form.querySelectorAll('[name="' + key + '"]').forEach(input => {
                            input.checked = input.value === current(key);
                        });
                    });
                    Object.entries(presets).forEach(([name, values]) => {
                        form.querySelectorAll('[name="' + name + '"]').forEach(input => {
                            const preset = values[input.value];
                            input.checked = Boolean(preset && Object.entries(preset).every(([key, value]) => current(key) === value));
                        });
                    });
                    const vertical = current('navbar-position') === 'vertical';
                    form.querySelectorAll('[data-theme-setting="sidebar"]').forEach(field => field.hidden = !vertical);
                    form.querySelectorAll('[data-theme-setting="navbar"]').forEach(field => field.hidden = vertical);
                };
                const set = (key, value) => {
                    save(key, value);
                    apply(key, value);
                };
                const updateUrl = url => window.history.replaceState({}, '', url);
                document.addEventListener('click', event => {
                    if (!(event.target instanceof Element)) return;
                    const button = event.target.closest('[data-msp-theme-toggle]');
                    if (!button) return;
                    event.preventDefault();
                    const next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
                    set('theme', next);
                    const url = new URL(window.location.href);
                    if (url.searchParams.has('theme')) {
                        url.searchParams.set('theme', next);
                        updateUrl(url);
                    }
                    syncForm();
                    window.dispatchEvent(new Event('resize'));
                });
                form?.addEventListener('change', event => {
                    const target = event.target;
                    if (!(target instanceof HTMLInputElement) && !(target instanceof HTMLSelectElement)) return;
                    const name = target.name;
                    const value = target.value;
                    let changes;
                    if (owns(presets, name)) changes = presets[name][value];
                    else if (owns(defaults, name)) changes = {[name]: value};
                    if (!changes) return;
                    const url = new URL(window.location.href);
                    Object.entries(changes).forEach(([key, setting]) => {
                        set(key, setting);
                        url.searchParams.set(key, setting);
                    });
                    syncForm();
                    updateUrl(url);
                    window.dispatchEvent(new Event('resize'));
                });
                reset?.addEventListener('click', event => {
                    event.preventDefault();
                    const url = new URL(window.location.href);
                    Object.entries(defaults).forEach(([key, value]) => {
                        save(key, null);
                        apply(key, value);
                        url.searchParams.delete(key);
                    });
                    syncForm();
                    updateUrl(url);
                    window.dispatchEvent(new Event('resize'));
                });
                systemTheme.addEventListener('change', () => {
                    if (current('theme') === 'auto') apply('theme', 'auto');
                });
                window.addEventListener('storage', event => {
                    if (event.key === null) {
                        memory.clear();
                        Object.entries(defaults).forEach(([key, value]) => {
                            apply(key, read(key) ?? value);
                        });
                    } else {
                        if (!event.key.startsWith('tabler-')) return;
                        const key = event.key.slice(7);
                        if (!owns(defaults, key)) return;
                        memory.delete(key);
                        apply(key, read(key) ?? defaults[key]);
                    }
                    syncForm();
                });
                new MutationObserver(updateButtons).observe(root, {
                    attributes: true, attributeFilter: ['data-bs-theme']
                });
                const urlTheme = new URL(window.location.href).searchParams.get('theme');
                if (validTheme(urlTheme)) set('theme', urlTheme);
                else apply('theme', current('theme'));
                syncForm();
                const typedElement = document.getElementById('typed');
                if (typedElement && typeof window.Typed === 'function') {
                    new window.Typed(typedElement, {
                        strings: ['more effective', 'more efficient', 'more productive'],
                        typeSpeed: 100, backSpeed: 50, backDelay: 1000,
                        startDelay: 1000, loop: true, fade: true
                    });
                }
            };
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', init, {once: true});
            } else {
                init();
            }
        })();
    </script>
    @stack('scripts')
</body>
</html>