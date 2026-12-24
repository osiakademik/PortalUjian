@extends('layouts.guest')

@section('title', 'Masuk Peserta — Portal Ujian OSIA')

@section('content')
<div class="glass-card rounded-3xl p-6 sm:p-8">
    <div class="flex flex-col items-center text-center mb-7">
        <img src="{{ asset('images/osia-logo.png') }}" alt="Logo OSIA" class="h-14 sm:h-16 w-auto object-contain mb-4">
        <h1 class="text-2xl font-bold tracking-tight text-[#041E4E]">Portal Ujian OSIA</h1>
        <p class="text-sm text-slate-500 mt-1">Masuk menggunakan akun peserta yang dikirim setelah pembayaran lunas.</p>
    </div>

    @if (session('status'))
        <div class="mb-5 rounded-2xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-5 rounded-2xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form action="{{ route('participant.login.attempt') }}" method="POST" class="space-y-4">
        @csrf

        <div>
            <label for="username" class="block text-xs font-semibold uppercase tracking-wide text-[#041E4E] mb-1.5">Username Peserta</label>
            <input
                type="text"
                id="username"
                name="username"
                value="{{ old('username') }}"
                placeholder="Contoh: OSIA27000123"
                autocomplete="username"
                required
                autofocus
                class="w-full rounded-2xl border border-slate-200 bg-white/90 px-4 py-3.5 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-[#0077E6]/30 focus:border-[#0077E6] transition"
            >
        </div>

        <div>
            <label for="password" class="block text-xs font-semibold uppercase tracking-wide text-[#041E4E] mb-1.5">Password</label>
            <input
                type="password"
                id="password"
                name="password"
                placeholder="Masukkan password Anda"
                autocomplete="current-password"
                required
                class="w-full rounded-2xl border border-slate-200 bg-white/90 px-4 py-3.5 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-[#0077E6]/30 focus:border-[#0077E6] transition"
            >
        </div>

        <button type="submit" class="btn-osia-primary w-full py-3.5 rounded-2xl font-semibold text-sm cursor-pointer mt-2">
            Masuk ke Ruang Peserta
        </button>
    </form>

    <div class="mt-6 pt-5 border-t border-slate-200/70 text-center space-y-2">
        <p class="text-xs text-slate-500">Satu akun hanya dapat aktif pada <strong>1 perangkat</strong> dalam satu waktu.</p>
        <a href="{{ route('admin.login') }}" class="inline-block text-xs font-semibold text-[#0077E6] hover:underline">
            Masuk sebagai Panitia / Admin &rarr;
        </a>
    </div>
</div>
@endsection
