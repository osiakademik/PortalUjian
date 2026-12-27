@extends('layouts.admin')

@section('title', 'Ganti Password — Panel OSIA')
@section('header', 'Profil & Ganti Password')

@section('content')
<div class="max-w-lg">
    @if ($user->must_change_password)
        <div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <strong>Perhatian:</strong> Anda sedang menggunakan password sementara. Silakan buat password baru sebelum mengakses menu lainnya.
        </div>
    @endif

    <div class="glass-card rounded-3xl p-6">
        <div class="mb-5 pb-4 border-b border-slate-200/70">
            <div class="text-sm font-bold text-[#041E4E]">{{ $user->name }}</div>
            <div class="text-xs text-slate-500">{{ $user->email }} &middot; Role: <strong>{{ strtoupper($user->role) }}</strong></div>
        </div>

        <form action="{{ route('admin.profile.password') }}" method="POST" class="space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label for="current_password" class="block text-xs font-bold uppercase text-[#041E4E] mb-1">Password Lama</label>
                <div class="relative">
                    <input type="password" id="current_password" name="current_password" required
                           class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 pr-11 text-sm">
                    <button type="button" data-toggle-password="current_password" aria-label="Tampilkan password"
                            class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 hover:text-slate-700 cursor-pointer">
                        <svg data-eye-open class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <svg data-eye-closed class="w-4 h-4 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c1.73 0 3.368-.395 4.83-1.101M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                        </svg>
                    </button>
                </div>
            </div>

            <div>
                <label for="new_password" class="block text-xs font-bold uppercase text-[#041E4E] mb-1">Password Baru (min. 10 karakter, huruf &amp; angka)</label>
                <div class="relative">
                    <input type="password" id="new_password" name="password" required minlength="10"
                           class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 pr-11 text-sm">
                    <button type="button" data-toggle-password="new_password" aria-label="Tampilkan password"
                            class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 hover:text-slate-700 cursor-pointer">
                        <svg data-eye-open class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <svg data-eye-closed class="w-4 h-4 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c1.73 0 3.368-.395 4.83-1.101M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                        </svg>
                    </button>
                </div>
            </div>

            <div>
                <label for="password_confirmation" class="block text-xs font-bold uppercase text-[#041E4E] mb-1">Konfirmasi Password Baru</label>
                <div class="relative">
                    <input type="password" id="password_confirmation" name="password_confirmation" required minlength="10"
                           class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 pr-11 text-sm">
                    <button type="button" data-toggle-password="password_confirmation" aria-label="Tampilkan password"
                            class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 hover:text-slate-700 cursor-pointer">
                        <svg data-eye-open class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                        <svg data-eye-closed class="w-4 h-4 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c1.73 0 3.368-.395 4.83-1.101M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                        </svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn-osia-primary w-full py-3 rounded-2xl text-sm font-bold cursor-pointer">
                Simpan Password Baru
            </button>
        </form>
    </div>
</div>
@endsection
