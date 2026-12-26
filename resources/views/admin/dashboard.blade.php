@extends('layouts.admin')

@section('title', 'Ringkasan — Admin OSIA')
@section('header', 'Ringkasan Portal Ujian')

@section('content')
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
    <div class="glass-card rounded-3xl p-5 border-t-4 border-t-[#041E4E]">
        <div class="text-xs font-semibold text-slate-500">Total Peserta Tersinkron</div>
        <div class="text-3xl font-extrabold text-[#041E4E] mt-2 tabular-nums">{{ number_format($stats['total_participants']) }}</div>
    </div>
    <div class="glass-card rounded-3xl p-5 border-t-4 border-t-[#0077E6]">
        <div class="text-xs font-semibold text-slate-500">Ujian Aktif</div>
        <div class="text-3xl font-extrabold text-[#0077E6] mt-2 tabular-nums">{{ number_format($stats['active_exams']) }}</div>
    </div>
    <div class="glass-card rounded-3xl p-5 border-t-4 border-t-[#FACC15]">
        <div class="text-xs font-semibold text-slate-500">Sedang Mengerjakan</div>
        <div class="text-3xl font-extrabold text-amber-600 mt-2 tabular-nums">{{ number_format($stats['in_progress_sessions']) }}</div>
    </div>
    <div class="glass-card rounded-3xl p-5 border-t-4 border-t-[#F26B9E]">
        <div class="text-xs font-semibold text-slate-500">Sudah Submit</div>
        <div class="text-3xl font-extrabold text-[#C22568] mt-2 tabular-nums">{{ number_format($stats['submitted_sessions']) }}</div>
    </div>
</div>

<div class="glass-card rounded-3xl p-6">
    <div class="flex items-center justify-between gap-4 mb-5">
        <h2 class="text-base font-bold text-[#041E4E]">Daftar Ujian Terbaru</h2>
        <a href="{{ route('admin.exams.create') }}" class="btn-osia-primary px-4 py-2 rounded-xl text-xs font-bold">
            + Buat Ujian Baru
        </a>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead>
                <tr class="text-xs uppercase text-slate-500 border-b border-slate-200">
                    <th class="py-3 pr-4">Ujian</th>
                    <th class="py-3 pr-4">Kategori</th>
                    <th class="py-3 pr-4">Jadwal (WIB)</th>
                    <th class="py-3 pr-4 text-center">Soal</th>
                    <th class="py-3 pr-4 text-center">Peserta</th>
                    <th class="py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($recentExams as $exam)
                    <tr>
                        <td class="py-3 pr-4">
                            <div class="font-semibold text-[#041E4E]">{{ $exam->title }}</div>
                            <div class="text-xs text-slate-400">{{ $exam->event_slug }}</div>
                        </td>
                        <td class="py-3 pr-4 text-xs">
                            <span class="px-2 py-0.5 rounded-full bg-sky-100 text-[#041E4E] font-semibold">{{ $exam->jenjang }}</span>
                            <span class="ml-1 text-slate-600">{{ $exam->bidang_lomba }}</span>
                        </td>
                        <td class="py-3 pr-4 text-xs text-slate-600">
                            {{ $exam->start_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} &ndash;
                            {{ $exam->end_at->timezone('Asia/Jakarta')->format('H:i') }}
                        </td>
                        <td class="py-3 pr-4 text-center font-semibold">{{ $exam->questions_count }}</td>
                        <td class="py-3 pr-4 text-center font-semibold">{{ $exam->sessions_count }}</td>
                        <td class="py-3 text-right whitespace-nowrap space-x-2">
                            <a href="{{ route('admin.exams.questions.index', $exam) }}" class="text-xs font-semibold text-[#0077E6] hover:underline">Bank Soal</a>
                            <a href="{{ route('admin.exams.edit', $exam) }}" class="text-xs font-semibold text-slate-600 hover:underline">Edit</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-8 text-center text-slate-500">Belum ada ujian yang dibuat.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
