@extends('layouts.guest')

@section('title', 'Masuk Peserta — Portal Ujian OSIA')

@section('content')
<div class="text-center mb-7">
    <div class="osia-pill-glow inline-flex items-center gap-2 px-4 py-1.5 rounded-full text-xs font-semibold mb-4">
        <span class="text-[#FACC15]">&#10022;</span>
        Olimpiade Sains Indonesia Akademi
    </div>
    <h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight leading-tight text-white">
        Ujian Online OSIA.<br>
        <span class="bg-gradient-to-r from-[#7DD3FC] via-white to-[#F9A8D4] bg-clip-text text-transparent">Fokus &amp; Anti Ribet.</span>
    </h1>
    <p class="text-sm sm:text-base text-sky-100/80 mt-3 max-w-md mx-auto">
        Bersama Osi, raih prestasi setinggi-tingginya. Masuk dengan akun peserta dari portal pendaftaran Anda.
    </p>
</div>

<div class="osia-dark-glass rounded-3xl p-6 sm:p-8">
    @if (session('status'))
        <div class="mb-5 rounded-2xl bg-emerald-500/15 border border-emerald-400/35 px-4 py-3 text-sm text-emerald-100">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-5 rounded-2xl bg-[#F26B9E]/18 border border-[#F26B9E]/45 px-4 py-3 text-sm text-pink-50">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form action="{{ route('participant.login.attempt') }}" method="POST" class="space-y-4">
        @csrf

        <div>
            <label for="username" class="block text-xs font-semibold uppercase tracking-wider text-sky-100/90 mb-1.5">Username Peserta</label>
            <input
                type="text"
                id="username"
                name="username"
                value="{{ old('username') }}"
                placeholder="Contoh: OSIA27000123"
                autocomplete="username"
                required
                autofocus
                class="osia-dark-input w-full rounded-2xl px-4 py-3.5 text-sm"
            >
        </div>

        <div>
            <label for="password" class="block text-xs font-semibold uppercase tracking-wider text-sky-100/90 mb-1.5">Password</label>
            <div class="relative">
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Masukkan password Anda"
                    autocomplete="current-password"
                    required
                    class="osia-dark-input w-full rounded-2xl px-4 py-3.5 pr-12 text-sm"
                >
                <button
                    type="button"
                    data-toggle-password="password"
                    aria-label="Tampilkan password"
                    aria-pressed="false"
                    class="absolute inset-y-0 right-0 flex items-center pr-4 text-sky-200/75 hover:text-white transition cursor-pointer"
                >
                    <svg data-eye-open class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    <svg data-eye-closed class="w-5 h-5 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c1.73 0 3.368-.395 4.83-1.101M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                    </svg>
                </button>
            </div>
        </div>

        <button type="submit" class="btn-osia-white w-full py-3.5 rounded-full font-bold text-sm cursor-pointer mt-2">
            Masuk ke Ruang Peserta
        </button>
    </form>

    <div class="mt-6 pt-5 border-t border-white/12 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-sky-100/75">
        <span class="inline-flex items-center gap-1.5">
            <span class="w-1.5 h-1.5 rounded-full bg-[#FACC15]"></span>
            1 akun aktif di <strong>1 perangkat</strong>
        </span>
        <a href="{{ route('admin.login') }}" class="font-semibold text-[#7DD3FC] hover:text-white transition">
            Masuk sebagai Panitia / Admin &rarr;
        </a>
    </div>
</div>
@endsection
