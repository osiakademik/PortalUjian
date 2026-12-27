@extends('layouts.admin')

@section('title', 'Akun Panitia & Admin — Admin OSIA')
@section('header', 'Kelola Akun Admin & Panitia')

@section('content')
@if (session('temporary_password_notice'))
    @php($notice = session('temporary_password_notice'))
    <div class="mb-5 rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950">
        <strong>Password Sementara (tampil satu kali):</strong>
        untuk <strong>{{ $notice['email'] }}</strong> adalah
        <code class="px-2 py-0.5 rounded bg-amber-100 font-bold select-all">{{ $notice['password'] }}</code>.
        Pengguna wajib menggantinya saat login berikutnya.
    </div>
@endif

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
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1">Password (min. 10 karakter, huruf &amp; angka)</label>
                <input type="password" name="password" required minlength="10"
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
                        <th class="px-4 py-3.5 text-center">Role &amp; Status</th>
                        <th class="px-4 py-3.5">Login Terakhir</th>
                        <th class="px-5 py-3.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white/60">
                    @foreach ($users as $user)
                        <tr>
                            <td class="px-5 py-3.5 align-top">
                                <div class="font-bold text-[#041E4E]">{{ $user->name }}</div>
                                <div class="text-xs text-slate-500">{{ $user->email }}</div>
                                @if ($user->must_change_password)
                                    <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">Wajib Ganti Password</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-center align-top space-y-1">
                                <div>
                                    @if ($user->isAdmin())
                                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-sky-100 text-[#041E4E]">Admin</span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-100 text-amber-900">Panitia</span>
                                    @endif
                                </div>
                                <div>
                                    @if ($user->is_active)
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">Aktif</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-200 text-slate-600">Nonaktif</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3.5 text-xs text-slate-600 align-top">
                                @if ($user->last_login_at)
                                    <div>{{ $user->last_login_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</div>
                                    <div class="text-slate-400">{{ $user->last_login_ip }}</div>
                                @else
                                    <span class="text-slate-400">Belum pernah</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-right align-top space-y-2">
                                <div class="flex flex-wrap justify-end gap-1.5">
                                    <details class="text-left">
                                        <summary class="list-none px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-xs font-bold hover:bg-slate-200 cursor-pointer">
                                            Edit
                                        </summary>
                                        <form action="{{ route('admin.users.update', $user) }}" method="POST" class="mt-2 p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-2 w-60">
                                            @csrf
                                            @method('PUT')
                                            <input type="text" name="name" value="{{ $user->name }}" required class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs">
                                            <input type="email" name="email" value="{{ $user->email }}" required class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs">
                                            <select name="role" class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs">
                                                <option value="panitia" {{ $user->role === 'panitia' ? 'selected' : '' }}>Panitia</option>
                                                <option value="admin" {{ $user->role === 'admin' ? 'selected' : '' }}>Admin</option>
                                            </select>
                                            <button type="submit" class="w-full py-1.5 rounded-lg bg-[#0077E6] text-white text-xs font-bold cursor-pointer">Simpan</button>
                                        </form>
                                    </details>

                                    <details class="text-left">
                                        <summary class="list-none px-2.5 py-1 rounded-lg bg-amber-50 text-amber-800 text-xs font-bold hover:bg-amber-100 cursor-pointer">
                                            Reset PW
                                        </summary>
                                        <form action="{{ route('admin.users.reset-password', $user) }}" method="POST" class="mt-2 p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-2 w-60">
                                            @csrf
                                            <input type="text" name="password" placeholder="Kosongkan = acak otomatis" class="w-full rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs">
                                            <button type="submit" class="w-full py-1.5 rounded-lg bg-amber-600 text-white text-xs font-bold cursor-pointer">Reset Password</button>
                                        </form>
                                    </details>

                                    @if (auth('web')->id() !== $user->id)
                                        <form action="{{ route('admin.users.toggle-active', $user) }}" method="POST">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="px-2.5 py-1 rounded-lg {{ $user->is_active ? 'bg-rose-50 text-rose-700 hover:bg-rose-100' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }} text-xs font-bold cursor-pointer">
                                                {{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-xs text-slate-400 italic py-1">Akun Anda</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
