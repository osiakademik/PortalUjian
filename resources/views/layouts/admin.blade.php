<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Panel Admin — Portal Ujian OSIA')</title>
    <link rel="icon" type="image/png" href="{{ asset('images/osia-logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="osia-bg-canvas min-h-screen antialiased text-slate-900">
    <div class="min-h-screen flex flex-col lg:flex-row">
        <!-- Sidebar -->
        <aside class="osia-luminous-hero text-white lg:w-64 shrink-0 flex flex-col border-b lg:border-b-0 lg:border-r border-white/10">
            <div class="h-16 px-5 flex items-center gap-3 border-b border-white/10">
                <div class="px-2.5 py-1.5 rounded-xl bg-white/95 shrink-0">
                    <img src="{{ asset('images/osia-logo.png') }}" alt="Logo OSIA" class="h-6 w-auto object-contain">
                </div>
                <div>
                    <div class="text-sm font-bold leading-tight">{{ auth('web')->user()?->isPanitia() ? 'OSIA Panitia' : 'OSIA Admin' }}</div>
                    <div class="text-[11px] text-sky-200/80">{{ auth('web')->user()?->isPanitia() ? 'Monitoring & Hasil' : 'Panel Pengelola CBT' }}</div>
                </div>
            </div>

            <nav class="p-3 flex lg:flex-col gap-1.5 overflow-x-auto no-scrollbar lg:flex-1">
                @php
                    $isAdmin = auth('web')->user()?->isAdmin() ?? false;
                    $navItems = $isAdmin
                        ? [
                            ['route' => 'admin.dashboard', 'active' => request()->routeIs('admin.dashboard'), 'label' => 'Ringkasan'],
                            ['route' => 'admin.exams.index', 'active' => request()->routeIs('admin.exams.*'), 'label' => 'Ujian & Bank Soal'],
                            ['route' => 'admin.monitoring', 'active' => request()->routeIs('admin.monitoring'), 'label' => 'Monitoring Peserta'],
                            ['route' => 'admin.results', 'active' => request()->routeIs('admin.results*'), 'label' => 'Rekap & Peringkat'],
                            ['route' => 'admin.users.index', 'active' => request()->routeIs('admin.users.*'), 'label' => 'Akun Panitia'],
                            ['route' => 'admin.audit-logs.index', 'active' => request()->routeIs('admin.audit-logs.*'), 'label' => 'Log Aktivitas'],
                        ]
                        : [
                            ['route' => 'admin.monitoring', 'active' => request()->routeIs('admin.monitoring'), 'label' => 'Monitoring Peserta'],
                            ['route' => 'admin.results', 'active' => request()->routeIs('admin.results*'), 'label' => 'Rekap & Peringkat'],
                        ];
                @endphp
                @foreach ($navItems as $item)
                    <a href="{{ route($item['route']) }}"
                       class="whitespace-nowrap px-4 py-2.5 rounded-xl text-sm font-medium transition {{ $item['active'] ? 'bg-white text-[#041E4E] font-bold shadow-lg shadow-black/20' : 'text-sky-100/85 hover:bg-white/10 hover:text-white' }}">
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>

            <div class="hidden lg:block p-4 border-t border-white/10">
                <div class="flex items-center gap-2 mb-0.5">
                    <div class="text-xs font-semibold truncate">{{ auth('web')->user()->name ?? 'Admin' }}</div>
                    <span class="px-1.5 py-0.5 rounded-md text-[9px] font-bold uppercase {{ auth('web')->user()?->isPanitia() ? 'bg-[#FACC15]/25 text-[#FDE047]' : 'bg-[#F26B9E]/25 text-pink-100' }}">
                        {{ auth('web')->user()?->isPanitia() ? 'Panitia' : 'Admin' }}
                    </span>
                </div>
                <div class="text-[11px] text-sky-200/75 truncate mb-3">{{ auth('web')->user()->email ?? '' }}</div>
                <a href="{{ route('admin.profile.edit') }}" class="block w-full text-center py-2 mb-2 rounded-xl text-xs font-semibold bg-white/10 hover:bg-white/20 border border-white/15 transition">
                    Ganti Password
                </a>
                <form action="{{ route('admin.logout') }}" method="POST">
                    @csrf
                    <button type="submit" class="w-full py-2 rounded-xl text-xs font-semibold bg-white/10 hover:bg-white/20 border border-white/15 transition cursor-pointer">
                        Keluar Panel
                    </button>
                </form>
            </div>
        </aside>

        <!-- Main content -->
        <div class="flex-1 flex flex-col min-w-0">
            <header class="bg-white/80 backdrop-blur border-b border-slate-200/80 px-4 sm:px-8 h-16 flex items-center justify-between gap-4">
                <h1 class="text-base sm:text-lg font-bold text-[#041E4E] truncate">@yield('header', 'Panel Admin')</h1>
                <form action="{{ route('admin.logout') }}" method="POST" class="lg:hidden">
                    @csrf
                    <button type="submit" class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-slate-100 text-[#041E4E] hover:bg-slate-200">
                        Keluar
                    </button>
                </form>
            </header>

            <main class="flex-1 p-4 sm:p-8 max-w-7xl w-full mx-auto">
                @if (session('status'))
                    <div class="mb-5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
                        {{ session('status') }}
                    </div>
                @endif

                @if (session('warning'))
                    <div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900">
                        {{ session('warning') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                        @foreach ($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>
