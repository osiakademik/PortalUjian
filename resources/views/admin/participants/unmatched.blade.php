@extends('layouts.admin')

@section('title', 'Peserta Tidak Cocok — Admin OSIA')
@section('header', 'Peserta Tidak Cocok dengan Ujian Terpublikasi')

@section('content')
<div class="mb-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
    <a href="{{ route('admin.dashboard') }}" class="text-xs font-semibold text-[#0077E6] hover:underline">&larr; Kembali ke Ringkasan</a>
    <a href="{{ route('admin.participants.unmatched.export.csv') }}" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
        Ekspor CSV
    </a>
</div>

<div class="glass-card rounded-3xl overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead>
                <tr class="text-xs uppercase text-slate-500 bg-slate-50/70 border-b border-slate-200">
                    <th class="px-4 py-3.5">Nama</th>
                    <th class="px-4 py-3.5">Username</th>
                    <th class="px-4 py-3.5">Sekolah</th>
                    <th class="px-4 py-3.5">Jenjang / Bidang</th>
                    <th class="px-4 py-3.5">Event</th>
                    <th class="px-4 py-3.5">Alasan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white/60 text-xs">
                @forelse ($participants as $p)
                    <tr>
                        <td class="px-4 py-3 font-bold text-[#041E4E]">{{ $p->name }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $p->username }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $p->asal_sekolah }}</td>
                        <td class="px-4 py-3 text-slate-700">{{ $p->jenjang }} &middot; {{ $p->bidang_lomba }}</td>
                        <td class="px-4 py-3 text-slate-500">{{ $p->event_slug }}</td>
                        <td class="px-4 py-3 text-rose-700">Tidak ada ujian terpublikasi yang cocok dengan event, jenjang, dan bidang.</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-5 py-10 text-center text-slate-500">Semua peserta tersinkron sudah cocok dengan ujian terpublikasi.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($participants->hasPages())
        <div class="px-5 py-4 border-t border-slate-200/70">{{ $participants->links() }}</div>
    @endif
</div>
@endsection
