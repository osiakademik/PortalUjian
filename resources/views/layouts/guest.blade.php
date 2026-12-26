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
<body class="osia-luminous-bg min-h-screen flex flex-col antialiased text-white overflow-x-hidden">
    <!-- Subtle ambient color orbs from OSIA 4-color palette -->
    <div class="pointer-events-none fixed inset-0 overflow-hidden z-0">
        <div class="absolute -top-32 left-1/4 w-[28rem] h-[28rem] rounded-full bg-[#0095F6]/20 blur-[110px]"></div>
        <div class="absolute bottom-0 right-[-6rem] w-[26rem] h-[26rem] rounded-full bg-[#F26B9E]/18 blur-[120px]"></div>
        <div class="absolute bottom-12 left-[-5rem] w-[18rem] h-[18rem] rounded-full bg-[#FACC15]/10 blur-[100px]"></div>
    </div>

    <!-- Sleek translucent top navbar -->
    <header class="relative z-10 w-full border-b border-white/10 bg-[#020D26]/35 backdrop-blur-md">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-3">
            <a href="{{ url('/') }}" class="flex items-center gap-3 shrink-0">
                <div class="px-2.5 py-1.5 rounded-xl bg-white/95 shadow-sm">
                    <img src="{{ asset('images/osia-logo.png') }}" alt="Logo OSIA" class="h-6 sm:h-7 w-auto object-contain">
                </div>
                <span class="hidden sm:inline text-sm font-semibold text-white/90 tracking-tight">Portal Ujian CBT</span>
            </a>

            <div class="flex items-center gap-2.5 shrink-0">
                <span class="osia-pill-glow hidden sm:inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs font-semibold">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#FACC15]"></span>
                    CBT Resmi &middot; WIB
                </span>
                @if (request()->routeIs('admin.login'))
                    <a href="{{ route('participant.login') }}" class="px-3.5 py-1.5 rounded-full text-xs font-semibold text-sky-100 border border-white/20 bg-white/8 hover:bg-white/16 transition">
                        Login Peserta
                    </a>
                @else
                    <a href="{{ route('admin.login') }}" class="px-3.5 py-1.5 rounded-full text-xs font-semibold text-sky-100 border border-white/20 bg-white/8 hover:bg-white/16 transition">
                        Admin / Panitia
                    </a>
                @endif
            </div>
        </div>
    </header>

    <!-- Main centered hero & frosted glass card -->
    <main class="relative z-10 flex-1 flex items-center justify-center px-4 sm:px-6 py-10 sm:py-14">
        <div class="w-full max-w-lg">
            @yield('content')
        </div>
    </main>

    <!-- Subtle footer with OSIA 4-color palette accent dots -->
    <footer class="relative z-10 py-5 px-4 text-center text-xs text-sky-100/65 space-y-2">
        <div class="flex items-center justify-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-[#041E4E] ring-1 ring-white/40"></span>
            <span class="w-2 h-2 rounded-full bg-[#0077E6]"></span>
            <span class="w-2 h-2 rounded-full bg-[#F26B9E]"></span>
            <span class="w-2 h-2 rounded-full bg-[#FACC15]"></span>
        </div>
        <div>&copy; {{ date('Y') }} Portal Ujian OSIA &middot; Olimpiade Sains Indonesia Akademi</div>
    </footer>
</body>
</html>
