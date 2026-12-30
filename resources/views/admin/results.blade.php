@extends('layouts.admin')

@section('title', 'Rekap Nilai & Peringkat — Admin OSIA')
@section('header', 'Rekap Nilai & Peringkat')

@section('content')
@php
    $isAdmin = auth('web')->user()?->isAdmin() ?? false;
    $isFinal = $selectedExam ? $selectedExam->isResultsFinalized() : false;
    $hasAwards = ! empty($awards);
@endphp

@if ($selectedExam)
    <div class="mb-5 rounded-2xl border px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 {{ $isFinal ? 'border-emerald-300 bg-emerald-50 text-emerald-950' : 'border-amber-300 bg-amber-50 text-amber-950' }}">
        <div class="text-xs sm:text-sm">
            <span class="px-2.5 py-1 rounded-full font-extrabold uppercase text-[11px] mr-2 {{ $isFinal ? 'bg-emerald-600 text-white' : 'bg-amber-500 text-white' }}">
                {{ $isFinal ? 'FINAL' : 'HASIL SEMENTARA' }}
            </span>
            <strong>{{ $selectedExam->title }}</strong>
            @if ($stats && $stats['in_progress'] > 0)
                <span class="ml-2 text-xs">({{ $stats['in_progress'] }} peserta masih mengerjakan)</span>
            @endif
        </div>

        @if ($isAdmin)
            @if (! $isFinal)
                <form action="{{ route('admin.exams.finalize', $selectedExam) }}" method="POST"
                      onsubmit="return confirm('Finalisasi hasil untuk {{ $stats['attended'] ?? 0 }} peserta yang sudah selesai?')">
                    @csrf
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer">
                        Finalisasi Hasil
                    </button>
                </form>
            @else
                <form action="{{ route('admin.exams.reopen-finalization', $selectedExam) }}" method="POST" class="flex items-center gap-2">
                    @csrf
                    <input type="text" name="reason" required minlength="5" placeholder="Alasan buka finalisasi..."
                           class="rounded-xl border border-amber-300 bg-white px-3 py-1.5 text-xs">
                    <button type="submit" class="px-3.5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold cursor-pointer">
                        Buka Finalisasi
                    </button>
                </form>
            @endif
        @endif
    </div>
@endif

@if ($stats)
    <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-3 mb-5">
        <div class="glass-card rounded-2xl p-3 text-center">
            <div class="text-[11px] text-slate-500 font-semibold">Terdaftar</div>
            <div class="text-lg font-extrabold text-[#041E4E] tabular-nums">{{ $stats['registered'] }}</div>
        </div>
        <div class="glass-card rounded-2xl p-3 text-center">
            <div class="text-[11px] text-slate-500 font-semibold">Hadir (Selesai)</div>
            <div class="text-lg font-extrabold text-emerald-700 tabular-nums">{{ $stats['attended'] }}</div>
        </div>
        <div class="glass-card rounded-2xl p-3 text-center">
            <div class="text-[11px] text-slate-500 font-semibold">Belum Selesai</div>
            <div class="text-lg font-extrabold text-[#0077E6] tabular-nums">{{ $stats['in_progress'] }}</div>
        </div>
        <div class="glass-card rounded-2xl p-3 text-center">
            <div class="text-[11px] text-slate-500 font-semibold">Tidak Hadir</div>
            <div class="text-lg font-extrabold text-rose-600 tabular-nums">{{ $stats['absent'] }}</div>
        </div>
        <div class="glass-card rounded-2xl p-3 text-center">
            <div class="text-[11px] text-slate-500 font-semibold">Rata-rata</div>
            <div class="text-lg font-extrabold text-[#041E4E] tabular-nums">{{ $stats['avg'] !== null ? number_format($stats['avg'], 2) : '-' }}</div>
        </div>
        <div class="glass-card rounded-2xl p-3 text-center">
            <div class="text-[11px] text-slate-500 font-semibold">Tertinggi</div>
            <div class="text-lg font-extrabold text-emerald-700 tabular-nums">{{ $stats['max'] !== null ? number_format($stats['max'], 2) : '-' }}</div>
        </div>
        <div class="glass-card rounded-2xl p-3 text-center">
            <div class="text-[11px] text-slate-500 font-semibold">Terendah</div>
            <div class="text-lg font-extrabold text-rose-700 tabular-nums">{{ $stats['min'] !== null ? number_format($stats['min'], 2) : '-' }}</div>
        </div>
        <div class="glass-card rounded-2xl p-3 text-center">
            <div class="text-[11px] text-slate-500 font-semibold">Median</div>
            <div class="text-lg font-extrabold text-indigo-700 tabular-nums">{{ $stats['median'] !== null ? number_format($stats['median'], 2) : '-' }}</div>
        </div>
    </div>

    @if (! empty($stats['distribution']))
        <div class="glass-card rounded-3xl p-4 mb-5">
            <div class="text-xs font-bold uppercase text-slate-500 mb-2">Distribusi Skor</div>
            <div class="flex flex-wrap gap-2 text-xs">
                @foreach ($stats['distribution'] as $bucket => $count)
                    <span class="px-3 py-1 rounded-xl bg-slate-100 text-[#041E4E] font-semibold">
                        {{ $bucket }}: <strong>{{ $count }}</strong>
                    </span>
                @endforeach
            </div>
        </div>
    @endif
@endif

<div class="glass-card rounded-3xl p-5 mb-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
    <form method="GET" class="flex flex-wrap gap-2">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <select name="exam_id" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            @foreach ($exams as $exam)
                <option value="{{ $exam->id }}" {{ $selectedExam?->id === $exam->id ? 'selected' : '' }}>{{ $exam->title }}</option>
            @endforeach
        </select>
        <select name="event_slug" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Event</option>
            @foreach ($events as $ev)
                <option value="{{ $ev }}" {{ request('event_slug') === $ev ? 'selected' : '' }}>{{ $ev }}</option>
            @endforeach
        </select>
        <select name="jenjang" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Jenjang</option>
            @foreach ($jenjangs as $j)
                <option value="{{ $j }}" {{ request('jenjang') === $j ? 'selected' : '' }}>{{ $j }}</option>
            @endforeach
        </select>
        <select name="bidang_lomba" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Bidang</option>
            @foreach ($bidangs as $b)
                <option value="{{ $b }}" {{ request('bidang_lomba') === $b ? 'selected' : '' }}>{{ $b }}</option>
            @endforeach
        </select>
        <select name="per_page" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            @foreach ([25, 50, 100] as $pp)
                <option value="{{ $pp }}" {{ (int) request('per_page', 50) === $pp ? 'selected' : '' }}>{{ $pp }} / hal</option>
            @endforeach
        </select>
        <button type="submit" class="btn-osia-navy px-4 py-2 rounded-xl text-xs font-bold cursor-pointer">Filter</button>
    </form>

    <div class="flex items-center gap-2 shrink-0">
        <a href="{{ route('admin.results.export.csv', array_merge(request()->query(), ['exam_id' => $selectedExam?->id])) }}" class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
            Export CSV
        </a>
        <a href="{{ route('admin.results.export.pdf', array_merge(request()->query(), ['exam_id' => $selectedExam?->id])) }}" class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold">
            Export PDF
        </a>
    </div>
</div>

<!-- Tabs -->
<div class="flex items-center gap-2 mb-4 text-xs font-bold">
    <a href="{{ route('admin.results', array_merge(request()->query(), ['tab' => 'results', 'exam_id' => $selectedExam?->id])) }}"
       class="px-4 py-2 rounded-xl {{ $tab !== 'absent' ? 'bg-[#041E4E] text-white' : 'bg-white text-slate-600 border border-slate-200' }}">
        Peringkat &amp; Nilai
    </a>
    <a href="{{ route('admin.results', array_merge(request()->query(), ['tab' => 'absent', 'exam_id' => $selectedExam?->id])) }}"
       class="px-4 py-2 rounded-xl {{ $tab === 'absent' ? 'bg-[#041E4E] text-white' : 'bg-white text-slate-600 border border-slate-200' }}">
        Tidak Hadir ({{ $stats['absent'] ?? 0 }})
    </a>
</div>

@if ($tab === 'absent')
    <div class="glass-card rounded-3xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead>
                    <tr class="text-xs uppercase text-slate-500 bg-slate-50/70 border-b border-slate-200">
                        <th class="px-4 py-3.5">Nama</th>
                        <th class="px-4 py-3.5">Username</th>
                        <th class="px-4 py-3.5">Sekolah</th>
                        <th class="px-4 py-3.5">Kabupaten/Kota</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white/60">
                    @forelse ($absentParticipants ?? [] as $p)
                        <tr>
                            <td class="px-4 py-3 font-bold text-[#041E4E]">{{ $p->name }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ $p->username }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ $p->asal_sekolah }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ $p->kabupaten_kota }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-8 text-center text-slate-500">Semua peserta terdaftar sudah memulai ujian.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($absentParticipants && $absentParticipants->hasPages())
            <div class="px-5 py-4 border-t border-slate-200/70">{{ $absentParticipants->links() }}</div>
        @endif
    </div>
@else
    <div class="glass-card rounded-3xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead>
                    <tr class="text-xs uppercase text-slate-500 bg-slate-50/70 border-b border-slate-200">
                        <th class="px-4 py-3.5 text-center w-16">Rank</th>
                        <th class="px-4 py-3.5 text-center">Rank Kab/Kota</th>
                        @if ($hasAwards)
                            <th class="px-4 py-3.5">Predikat</th>
                        @endif
                        <th class="px-4 py-3.5">Peserta</th>
                        <th class="px-4 py-3.5">Ujian / Bidang</th>
                        <th class="px-3 py-3.5 text-center">B / S / K</th>
                        <th class="px-4 py-3.5 text-right">Skor</th>
                        <th class="px-4 py-3.5">Status &amp; Durasi</th>
                        <th class="px-4 py-3.5">Submit (WIB)</th>
                        @if ($isAdmin)
                            <th class="px-4 py-3.5 text-right">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white/60">
                    @forelse ($sessions ?? [] as $session)
                        @php
                            $info = $rankMap[$session->id] ?? null;
                            $rank = $session->final_rank ?? $info['rank'] ?? '-';
                            $cityRank = $info['city_rank'] ?? '-';
                            $durSec = $info['duration_seconds'] ?? max(0, ($session->submitted_at?->timestamp ?? 0) - ($session->started_at?->timestamp ?? 0));
                        @endphp
                        <tr>
                            <td class="px-4 py-3 text-center">
                                <span class="inline-flex items-center justify-center w-8 h-8 rounded-xl text-xs font-extrabold {{ $rank === 1 ? 'bg-amber-400 text-amber-950' : ($rank === 2 ? 'bg-slate-200 text-slate-800' : ($rank === 3 ? 'bg-orange-200 text-orange-900' : 'bg-slate-100 text-slate-600')) }}">
                                    {{ $rank }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-center text-xs font-bold text-slate-700">{{ $cityRank }}</td>
                            @if ($hasAwards)
                                <td class="px-4 py-3 text-xs font-bold text-amber-800">{{ $info['award'] ?? '-' }}</td>
                            @endif
                            <td class="px-4 py-3">
                                <div class="font-bold text-[#041E4E]">{{ $session->participant?->name }}</div>
                                <div class="text-xs text-slate-500">{{ $session->participant?->username }} &middot; {{ $session->participant?->asal_sekolah }} &middot; {{ $session->participant?->kabupaten_kota }}</div>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <div class="font-semibold text-slate-800">{{ $session->exam?->title }}</div>
                                <div class="text-slate-500">{{ $session->exam?->jenjang }} &middot; {{ $session->exam?->bidang_lomba }}</div>
                            </td>
                            <td class="px-3 py-3 text-center text-xs tabular-nums whitespace-nowrap">
                                <span class="text-emerald-700 font-bold">{{ $session->correct_count }}</span> /
                                <span class="text-rose-700 font-bold">{{ $session->wrong_count }}</span> /
                                <span class="text-slate-500 font-bold">{{ $session->empty_count }}</span>
                            </td>
                            <td class="px-4 py-3 text-right font-extrabold text-[#041E4E] tabular-nums">
                                {{ number_format((float) $session->score, 2) }}
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-semibold">{{ $session->status }}</span>
                                <div class="text-slate-400 mt-0.5">{{ \App\Services\RankingService::formatDuration($durSec) }}</div>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600 whitespace-nowrap">
                                {{ $session->submitted_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }}
                            </td>
                            @if ($isAdmin)
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <a href="{{ route('admin.results.show', $session) }}" class="px-2.5 py-1 rounded-lg bg-sky-50 text-[#0077E6] text-xs font-bold hover:bg-sky-100">
                                        Detail
                                    </a>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ ($isAdmin ? 9 : 8) + ($hasAwards ? 1 : 0) }}" class="px-5 py-10 text-center text-slate-500">Belum ada hasil ujian yang selesai.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($sessions && $sessions->hasPages())
            <div class="px-5 py-4 border-t border-slate-200/70">{{ $sessions->links() }}</div>
        @endif
    </div>
@endif

@if ($exportJobs->isNotEmpty())
    <div class="mt-6 glass-card rounded-3xl p-5">
        <h3 class="text-xs font-bold uppercase text-slate-500 mb-3">Riwayat Ekspor PDF (Latar Belakang)</h3>
        <div class="space-y-2 text-xs">
            @foreach ($exportJobs as $ej)
                <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                    <div>
                        <span class="font-bold text-[#041E4E]">#{{ $ej->id }}</span> &middot;
                        Status: <span class="font-bold uppercase">{{ $ej->status }}</span> &middot;
                        <span class="text-slate-500">{{ $ej->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB</span>
                        @if ($ej->error)
                            <span class="text-rose-600 ml-2">{{ $ej->error }}</span>
                        @endif
                    </div>
                    @if ($ej->status === 'done' && $ej->path)
                        <a href="{{ route('admin.results.exports.download', $ej) }}" class="px-3 py-1 rounded-lg bg-emerald-600 text-white font-bold">Unduh PDF</a>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
@endif
@endsection
