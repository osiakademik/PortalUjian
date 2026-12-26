<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard Peserta — Portal Ujian OSIA')</title>
    <link rel="icon" type="image/png" href="{{ asset('images/osia-logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="osia-bg-canvas min-h-screen flex flex-col antialiased text-slate-900">
    <header class="sticky top-0 z-30 osia-luminous-hero text-white shadow-lg shadow-[#020D26]/25 border-b border-white/10">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-3">
            <a href="{{ route('participant.dashboard') }}" class="flex items-center gap-3 min-w-0">
                <div class="px-2.5 py-1.5 rounded-xl bg-white/95 shadow-sm shrink-0">
                    <img src="{{ asset('images/osia-logo.png') }}" alt="Logo OSIA" class="h-7 w-auto object-contain">
                </div>
                <div class="min-w-0">
                    <div class="text-sm sm:text-base font-bold tracking-tight truncate">Portal Ujian OSIA</div>
                    <div class="text-[11px] text-sky-200/90 leading-none truncate">Computer Based Test</div>
                </div>
            </a>

            @auth('participant')
                <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                    <span class="osia-pill-glow hidden md:inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#FACC15]"></span>
                        WIB
                    </span>
                    <div class="hidden sm:block text-right">
                        <div class="text-xs font-semibold leading-tight">{{ auth('participant')->user()->name }}</div>
                        <div class="text-[11px] text-sky-200/80">{{ auth('participant')->user()->username }}</div>
                    </div>
                    <form action="{{ route('participant.logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="px-4 py-1.5 rounded-full text-xs font-semibold bg-white/12 hover:bg-white/22 border border-white/20 transition cursor-pointer">
                            Keluar
                        </button>
                    </form>
                </div>
            @endauth
        </div>
    </header>

    <main class="flex-1 max-w-5xl w-full mx-auto px-4 sm:px-6 py-6 sm:py-8">
        @if (session('status'))
            <div class="mb-5 rounded-2xl border border-emerald-200 bg-emerald-50/90 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50/90 px-4 py-3 text-sm text-rose-800">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="py-5 text-center text-xs text-slate-500">
        Zona Waktu Server: WIB (Asia/Jakarta) &middot; &copy; {{ date('Y') }} OSIA
    </footer>
</body>
</html>
