<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>@yield('title', 'RoomLink') · RoomLink</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="{{ \App\Support\Asset::url('css/app.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Asset::url('css/components.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Asset::url('css/dashboard.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Asset::url('css/ui.css') }}">

    @stack('styles')

    <link rel="manifest" href="{{ \App\Support\Asset::url('manifest.json') }}">
    <meta name="theme-color" content="#486D87">
    <link rel="icon" href="{{ \App\Support\Asset::url('images/logo.svg') }}" type="image/svg+xml">
    <link rel="alternate icon" href="{{ \App\Support\Asset::url('favicon.ico') }}" sizes="32x32">
    <link rel="apple-touch-icon" href="{{ \App\Support\Asset::url('images/apple-touch-icon.png') }}">

</head>

<body>

    <a href="#main-content" class="skip-link">Skip to main content</a>

    <div class="dashboard-container">

        @php
            $role = auth()->user()?->role;
        @endphp

        @if($role === 'faculty')
            @include('components.faculty-sidebar')
        @elseif($role === 'student')
            @include('components.student-sidebar')
        @else
            @include('components.sidebar')
        @endif

        <div class="sidebar-backdrop" data-sidebar-close></div>

        <main class="content">

            @include('components.topnav')

            <section class="page-body" id="main-content" tabindex="-1">

                @yield('content')

            </section>

        </main>

    </div>

    <script>
        /* Slide-out sidebar on small screens. */
        (function () {
            var body = document.body;

            document.querySelectorAll('[data-sidebar-toggle]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var open = body.classList.toggle('sidebar-open');
                    button.setAttribute('aria-expanded', open ? 'true' : 'false');
                });
            });

            document.querySelectorAll('[data-sidebar-close]').forEach(function (element) {
                element.addEventListener('click', function () {
                    body.classList.remove('sidebar-open');
                });
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    body.classList.remove('sidebar-open');
                }
            });
        })();
    </script>

    <script src="{{ \App\Support\Asset::url('js/keep-place.js') }}"></script>

    @stack('scripts')

</body>

</html>
