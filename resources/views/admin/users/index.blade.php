@extends('layouts.admin')

@section('title', 'Akun Panitia & Admin — Admin OSIA')
@section('header', 'Kelola Akun Admin & Panitia')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    <!-- Create Form -->
    <div class="lg:col-span-4 glass-card rounded-3xl p-6">
        <h2 class="text-sm font-bold text-[#041E4E] mb-1">Tambah Akun Baru</h2>
        <p class="text-xs text-slate-500 mb-4">Akun <strong>Panitia</strong> hanya bisa melihat Monitoring &amp; Rekap Hasil (read-only).</p>

        <form action="{{ route('admin.users.store') }}" method="POST" class="space-y-3.5">
            @csrf

            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1">Nama Lengkap</label>
                <input type="text" name="name" value="{{ old('name') }}" required
                       placeholder="Contoh: Panitia Pengawas 1"
                       class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm">
            </div>

            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1">Email</label>
                <input type="email" name="email" value="{{ old('email') }}" required
                       placeholder="panitia1@osia.id"
                       class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm">
            </div>

            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1">Hak Akses (Role)</label>
                <select name="role" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm">
                    <option value="panitia" {{ old('role', 'panitia') === 'panitia' ? 'selected' : '' }}>Panitia (Monitoring &amp; Hasil Saja)</option>
                    <option value="admin" {{ old('role') === 'admin' ? 'selected' : '' }}>Admin (Akses Penuh)</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1">Password (min. 8 karakter)</label>
                <input type="password" name="password" required minlength="8"
                       class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm">
            </div>

            <button type="submit" class="btn-osia-primary w-full py-3 rounded-2xl text-sm font-bold cursor-pointer">
                + Buat Akun
            </button>
        </form>
    </div>

    <!-- Users Table -->
    <div class="lg:col-span-8 glass-card rounded-3xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead>
                    <tr class="text-xs uppercase text-slate-500 bg-slate-50/70 border-b border-slate-200">
                        <th class="px-5 py-3.5">Nama &amp; Email</th>
                        <th class="px-4 py-3.5 text-center">Role</th>
                        <th class="px-4 py-3.5">Akses</th>
                        <th class="px-5 py-3.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white/60">
                    @foreach ($users as $user)
                        <tr>
                            <td class="px-5 py-3.5">
                                <div class="font-bold text-[#041E4E]">{{ $user->name }}</div>
                                <div class="text-xs text-slate-500">{{ $user->email }}</div>
                            </td>
                            <td class="px-4 py-3.5 text-center">
                                @if ($user->isAdmin())
                                    <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-sky-100 text-[#041E4E]">Admin</span>
                                @else
                                    <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-100 text-amber-900">Panitia</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-xs text-slate-600">
                                {{ $user->isAdmin() ? 'Akses penuh (soal, jadwal, kontrol, hasil)' : 'Read-only (monitoring & rekap hasil)' }}
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                @if (auth('web')->id() === $user->id)
                                    <span class="text-xs text-slate-400 italic">Akun Anda</span>
                                @else
                                    <form action="{{ route('admin.users.destroy', $user) }}" method="POST" onsubmit="return confirm('Hapus akun {{ $user->email }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-50 text-rose-700 text-xs font-bold hover:bg-rose-100 cursor-pointer">
                                            Hapus
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
