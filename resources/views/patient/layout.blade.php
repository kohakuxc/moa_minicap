<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Patient portal') · M.O.A</title>
    @include('partials.favicon')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Alegreya+SC:wght@400;500;600;700&family=DM+Sans:wght@400;500;600;700&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="/app.css?v={{ @filemtime(public_path('app.css')) ?: '1' }}">
    <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
</head>

<body>
    <div class="patient-portal">
        @if(auth()->check() && !auth()->user()->isStaff())
            @include('partials.patient-topbar')
        @else
            <header class="site-header patient-topbar" data-topbar>
                <a class="brand" href="/" aria-label="M.O.A home"><span class="brand-mark"><i></i><i></i></span><span>M.O.A</span></a>
                <nav class="main-nav patient-topnav" id="guest-navigation" aria-label="Main navigation">
                    <a href="/#home">Home</a>
                    <a class="{{ request()->routeIs('patient.eyewear') ? 'active' : '' }}" href="{{ route('patient.eyewear', [], false) }}">Catalog</a>
                    <a class="{{ request()->routeIs('patient.care-services') ? 'active' : '' }}" href="{{ route('patient.care-services', [], false) }}">Services</a>
                    <a href="/#about">Our story</a>
                </nav>
                <div class="header-actions">
                    @auth
                        <a class="button button-teal button-small" href="{{ auth()->user()->staffHomeRoute() }}">Staff Dashboard <span>↗</span></a>
                    @else
                        <a class="text-button" href="/?login=1">Log in</a>
                        <a class="button button-teal button-small" href="{{ route('register', [], false) }}">Book an appointment <span>↗</span></a>
                    @endauth
                </div>
                <button class="menu-button" type="button" data-menu-toggle aria-expanded="false" aria-controls="guest-navigation" aria-label="Open menu"><span class="menu-icon" aria-hidden="true"><i></i><i></i><i></i></span></button>
            </header>
        @endif
        <main class="patient-content">
            @include('partials.patient-notifications')
            @yield('content')
        </main>
    </div>
    @if(auth()->check() && !auth()->user()->isStaff())
        @include('partials.patient-logout')
    @else
        <script>
            (() => {
                const topbar = document.querySelector('[data-topbar]');
                const menuToggle = document.querySelector('[data-menu-toggle]');
                menuToggle?.addEventListener('click', () => {
                    const open = topbar.classList.toggle('menu-open');
                    menuToggle.setAttribute('aria-expanded', String(open));
                });
            })();
        </script>
    @endif
    <script>
        const autoGrowTextarea = (el) => { el.style.height = ''; if (!el.value) return; el.style.height = 'auto'; if (el.scrollHeight > 0) el.style.height = el.scrollHeight + 'px'; };
        document.querySelectorAll('[data-auto-grow]').forEach(autoGrowTextarea);
        document.addEventListener('input', (event) => { if (event.target.matches('[data-auto-grow]')) autoGrowTextarea(event.target); });
    </script>
    @include('partials.form-guard-modals')
    @include('partials.single-session-guard')
    @stack('modals')
    @stack('scripts')
</body>

</html>