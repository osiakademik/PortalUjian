@extends('layouts.guest')

@section('title', 'Login Admin — Portal Ujian OSIA')

@section('content')
<div class="glass-card rounded-3xl p-6 sm:p-8">
    <div class="flex flex-col items-center text-center mb-7">
        <img src="{{ asset('images/osia-logo.png') }}" alt="Logo OSIA" class="h-12 sm:h-14 w-auto object-contain mb-4">
        <h1 class="text-xl font-bold text-[#041E4E]">Panel Admin &amp; Panitia</h1>
        <p class="text-xs text-slate-500 mt-1">Masuk sebagai Admin (pengelola penuh) atau Panitia (monitoring &amp; rekap hasil).</p>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-2xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4 rounded-2xl bg-rose-50 border border-rose-200 px-4 py-3 text-sm text-rose-800">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form action="{{ route('admin.login.attempt') }}" method="POST" class="space-y-4">
        @csrf

        <div>
            <label for="email" class="block text-xs font-semibold uppercase tracking-wide text-[#041E4E] mb-1.5">Email Panitia</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus
                   class="w-full rounded-2xl border border-slate-200 bg-white/90 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-[#0077E6]/30 focus:border-[#0077E6]">
        </div>

        <div>
            <label for="password" class="block text-xs font-semibold uppercase tracking-wide text-[#041E4E] mb-1.5">Password</label>
            <input type="password" id="password" name="password" required
                   class="w-full rounded-2xl border border-slate-200 bg-white/90 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-[#0077E6]/30 focus:border-[#0077E6]">
        </div>

        <label class="flex items-center gap-2 text-xs text-slate-600">
            <input type="checkbox" name="remember" class="rounded border-slate-300 text-[#0077E6]">
            Ingat saya di perangkat ini
        </label>

        <button type="submit" class="btn-osia-navy w-full py-3.5 rounded-2xl font-semibold text-sm cursor-pointer">
            Masuk Panel Admin
        </button>
    </form>

    <div class="mt-5 pt-4 border-t border-slate-200/70 text-center">
        <a href="{{ route('participant.login') }}" class="text-xs font-semibold text-[#0077E6] hover:underline">
            &larr; Kembali ke Login Peserta
        </a>
    </div>
</div>
@endsection
