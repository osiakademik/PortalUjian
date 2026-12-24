<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Portal Ujian OSIA')</title>
    <link rel="icon" type="image/png" href="{{ asset('images/osia-logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="osia-bg-canvas min-h-screen flex flex-col antialiased text-slate-900">
    <div class="relative flex-1 flex items-center justify-center p-4 sm:p-6 overflow-hidden">
        <!-- Bauhaus geometric accents -->
        <div class="pointer-events-none absolute -top-24 -left-24 w-72 h-72 rounded-full bg-[#0077E6]/15 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-24 -right-24 w-80 h-80 rounded-full bg-[#041E4E]/15 blur-3xl"></div>
        <div class="pointer-events-none hidden sm:block absolute top-12 right-16 w-16 h-16 rounded-2xl rotate-12 border-4 border-[#0095F6]/25"></div>
        <div class="pointer-events-none hidden sm:block absolute bottom-14 left-16 w-10 h-10 rounded-full bg-[#041E4E]/10"></div>

        <div class="relative w-full max-w-md z-10">
            @yield('content')
        </div>
    </div>

    <footer class="py-4 text-center text-xs text-slate-500">
        &copy; {{ date('Y') }} Portal Ujian OSIA &middot; Olimpiade Sains Indonesia Akademi
    </footer>
</body>
</html>
