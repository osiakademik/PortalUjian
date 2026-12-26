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
            <input
                type="password"
                id="password"
                name="password"
                placeholder="Masukkan password Anda"
                autocomplete="current-password"
                required
                class="osia-dark-input w-full rounded-2xl px-4 py-3.5 text-sm"
            >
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
