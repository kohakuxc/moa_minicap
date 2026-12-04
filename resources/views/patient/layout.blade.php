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
    <link rel="stylesheet" href="/app.css">
    <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet">
</head>

<body>
    <div class="patient-portal">
        @include('partials.patient-topbar')
        <main class="patient-content">
            @include('partials.patient-notifications')
            @yield('content')
        </main>
    </div>
    @include('partials.patient-logout')
    <script>
        const autoGrowTextarea = (el) => { el.style.height = ''; if (!el.value) return; el.style.height = 'auto'; if (el.scrollHeight > 0) el.style.height = el.scrollHeight + 'px'; };
        document.querySelectorAll('[data-auto-grow]').forEach(autoGrowTextarea);
        document.addEventListener('input', (event) => { if (event.target.matches('[data-auto-grow]')) autoGrowTextarea(event.target); });
    </script>
    @stack('modals')
    @stack('scripts')
</body>

</html>