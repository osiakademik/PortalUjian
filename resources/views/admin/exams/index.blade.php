@extends('layouts.admin')

@section('title', 'Manajemen Ujian — Admin OSIA')
@section('header', 'Manajemen Ujian & Jadwal')

@section('content')
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-5">
    <form method="GET" class="flex flex-wrap gap-2">
        <input type="text" name="event_slug" value="{{ request('event_slug') }}" placeholder="Filter event slug..."
               class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
        <input type="text" name="jenjang" value="{{ request('jenjang') }}" placeholder="Jenjang (SMA/SMP/SD)"
               class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs w-36">
        <input type="text" name="bidang_lomba" value="{{ request('bidang_lomba') }}" placeholder="Bidang lomba"
               class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs w-36">
        <button type="submit" class="px-4 py-2 rounded-xl bg-slate-800 text-white text-xs font-semibold cursor-pointer">Filter</button>
    </form>

    <a href="{{ route('admin.exams.create') }}" class="btn-osia-primary px-5 py-2.5 rounded-xl text-xs font-bold text-center">
        + Buat Ujian Baru
    </a>
</div>

<div class="glass-card rounded-3xl overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead>
                <tr class="text-xs uppercase text-slate-500 bg-slate-50/70 border-b border-slate-200">
                    <th class="px-5 py-3.5">Judul &amp; Event</th>
                    <th class="px-4 py-3.5">Jenjang / Bidang</th>
                    <th class="px-4 py-3.5">Jadwal &amp; Durasi</th>
                    <th class="px-4 py-3.5 text-center">Soal</th>
                    <th class="px-4 py-3.5 text-center">Status</th>
                    <th class="px-4 py-3.5 text-center">Nilai Peserta</th>
                    <th class="px-5 py-3.5 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white/60">
                @forelse ($exams as $exam)
                    <tr>
                        <td class="px-5 py-3.5">
                            <div class="font-bold text-[#041E4E]">{{ $exam->title }}</div>
                            <div class="text-xs text-slate-500">{{ $exam->event_slug }}</div>
                        </td>
                        <td class="px-4 py-3.5 text-xs">
                            <span class="px-2 py-0.5 rounded-full bg-sky-100 text-[#041E4E] font-bold">{{ $exam->jenjang }}</span>
                            <div class="mt-1 text-slate-700 font-medium">{{ $exam->bidang_lomba }}</div>
                        </td>
                        <td class="px-4 py-3.5 text-xs text-slate-600 whitespace-nowrap">
                            <div>{{ $exam->start_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</div>
                            <div class="text-slate-400">s/d {{ $exam->end_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</div>
                            <div class="font-semibold text-[#041E4E] mt-0.5">{{ $exam->duration_minutes }} menit</div>
                        </td>
                        <td class="px-4 py-3.5 text-center">
                            <a href="{{ route('admin.exams.questions.index', $exam) }}" class="inline-flex items-center px-3 py-1 rounded-xl bg-sky-50 text-[#0077E6] border border-sky-200 font-bold text-xs hover:bg-sky-100">
                                {{ $exam->questions_count }} soal
                            </a>
                        </td>
                        <td class="px-4 py-3.5 text-center text-xs">
                            @if ($exam->is_active)
                                <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 font-semibold">Aktif</span>
                            @else
                                <span class="px-2.5 py-1 rounded-full bg-slate-200 text-slate-600 font-semibold">Nonaktif</span>
                            @endif
                        </td>
                        <td class="px-4 py-3.5 text-center">
                            <form action="{{ route('admin.exams.toggle-score', $exam) }}" method="POST">
                                @csrf
                                <button type="submit" class="px-3 py-1 rounded-full text-[11px] font-bold cursor-pointer {{ $exam->show_score ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">
                                    {{ $exam->show_score ? 'Ditampilkan' : 'Disembunyikan' }}
                                </button>
                            </form>
                        </td>
                        <td class="px-5 py-3.5 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-2 text-xs font-semibold">
                                <form action="{{ route('admin.exams.warm-cache', $exam) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-sky-50 text-[#0077E6] hover:bg-sky-100 cursor-pointer" title="Refresh Redis Cache">Cache</button>
                                </form>
                                <a href="{{ route('admin.exams.edit', $exam) }}" class="px-2.5 py-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200">Edit</a>
                                <form action="{{ route('admin.exams.destroy', $exam) }}" method="POST" onsubmit="return confirm('Hapus ujian beserta seluruh soal dan sesi terkait?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 cursor-pointer">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-5 py-10 text-center text-slate-500">Belum ada ujian. Klik "Buat Ujian Baru" untuk memulai.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($exams->hasPages())
        <div class="px-5 py-4 border-t border-slate-200/70">
            {{ $exams->links() }}
        </div>
    @endif
</div>
@endsection
