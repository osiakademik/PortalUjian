@extends('layouts.guest')

@section('title', 'Login Admin & Panitia — Portal Ujian OSIA')

@section('content')
<div class="text-center mb-7">
    <div class="osia-pill-glow inline-flex items-center gap-2 px-4 py-1.5 rounded-full text-xs font-semibold mb-4">
        <span class="w-2 h-2 rounded-full bg-[#F26B9E]"></span>
        Panel Pengelola &amp; Pengawas
    </div>
    <h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight text-white">
        Admin &amp; Panitia OSIA
    </h1>
    <p class="text-sm text-sky-100/80 mt-2 max-w-sm mx-auto">
        Masuk sebagai Admin (pengelola penuh) atau Panitia (monitoring &amp; rekap hasil).
    </p>
</div>

<div class="osia-dark-glass rounded-3xl p-6 sm:p-8">
    @if (session('status'))
        <div class="mb-4 rounded-2xl bg-emerald-500/15 border border-emerald-400/35 px-4 py-3 text-sm text-emerald-100">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4 rounded-2xl bg-[#F26B9E]/18 border border-[#F26B9E]/45 px-4 py-3 text-sm text-pink-50">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form action="{{ route('admin.login.attempt') }}" method="POST" class="space-y-4">
        @csrf

        <div>
            <label for="email" class="block text-xs font-semibold uppercase tracking-wider text-sky-100/90 mb-1.5">Email Panitia</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus
                   placeholder="admin@osia.id"
                   class="osia-dark-input w-full rounded-2xl px-4 py-3.5 text-sm">
        </div>

        <div>
            <label for="password" class="block text-xs font-semibold uppercase tracking-wider text-sky-100/90 mb-1.5">Password</label>
            <input type="password" id="password" name="password" required
                   placeholder="Masukkan password"
                   class="osia-dark-input w-full rounded-2xl px-4 py-3.5 text-sm">
        </div>

        <label class="flex items-center gap-2 text-xs text-sky-100/80 cursor-pointer">
            <input type="checkbox" name="remember" class="rounded border-white/30 bg-white/10 text-[#0095F6]">
            Ingat saya di perangkat ini
        </label>

        <button type="submit" class="btn-osia-white w-full py-3.5 rounded-full font-bold text-sm cursor-pointer">
            Masuk Panel Admin
        </button>
    </form>

    <div class="mt-5 pt-4 border-t border-white/12 text-center">
        <a href="{{ route('participant.login') }}" class="text-xs font-semibold text-[#7DD3FC] hover:text-white transition">
            &larr; Kembali ke Login Peserta
        </a>
    </div>
</div>
@endsection
