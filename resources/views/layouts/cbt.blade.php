<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Ruang Ujian — Portal Ujian OSIA')</title>
    <link rel="icon" type="image/png" href="{{ asset('images/osia-logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#F4F7FB] min-h-screen flex flex-col antialiased text-slate-900 select-none sm:select-auto">
    @yield('content')
</body>
</html>
