@extends('layouts.admin')

@section('title', 'Ringkasan — Admin OSIA')
@section('header', 'Ringkasan Portal Ujian')

@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
    <div>
        Diperbarui <strong id="dash-updated-at" class="text-[#041E4E]">{{ $updatedAtWib }} WIB</strong>
        <span id="dash-poll-status" class="ml-2 text-slate-400">(auto-refresh 20 dtk)</span>
    </div>
    <a href="{{ route('admin.participants.unmatched') }}" class="text-[#0077E6] font-semibold hover:underline">
        Cek Peserta Tidak Cocok ({{ $unmatchedCount }})
    </a>
</div>

@if ($unmatchedCount > 0)
    <div class="mb-5 rounded-2xl border border-amber-300 bg-amber-50 px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs sm:text-sm text-amber-950">
        <div>
            <strong>Peringatan Sinkronisasi:</strong> Terdapat <strong>{{ $unmatchedCount }} peserta</strong> yang jenjang/bidangnya tidak cocok dengan ujian terpublikasi mana pun.
        </div>
        <a href="{{ route('admin.participants.unmatched') }}" class="px-3.5 py-2 rounded-xl bg-amber-600 text-white text-xs font-bold shrink-0">
            Lihat Daftar
        </a>
    </div>
@endif

<!-- 8 Summary Cards -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="glass-card rounded-3xl p-5 border-t-4 border-t-[#041E4E]">
        <div class="text-xs font-semibold text-slate-500">Total Peserta Tersinkron</div>
        <div id="dash-total-participants" class="text-3xl font-extrabold text-[#041E4E] mt-2 tabular-nums">{{ number_format($stats['total_participants']) }}</div>
    </div>
    <div class="glass-card rounded-3xl p-5 border-t-4 border-t-[#0077E6]">
        <div class="text-xs font-semibold text-slate-500">Ujian Aktif</div>
        <div id="dash-active-exams" class="text-3xl font-extrabold text-[#0077E6] mt-2 tabular-nums">{{ number_format($stats['active_exams']) }}</div>
    </div>
    <div class="glass-card rounded-3xl p-5 border-t-4 border-t-[#FACC15]">
        <div class="text-xs font-semibold text-slate-500">Sedang Mengerjakan</div>
        <div id="dash-in-progress" class="text-3xl font-extrabold text-amber-600 mt-2 tabular-nums">{{ number_format($stats['in_progress_sessions']) }}</div>
    </div>
    <div class="glass-card rounded-3xl p-5 border-t-4 border-t-[#F26B9E]">
        <div class="text-xs font-semibold text-slate-500">Sudah Submit</div>
        <div id="dash-submitted" class="text-3xl font-extrabold text-[#C22568] mt-2 tabular-nums">{{ number_format($stats['submitted_sessions']) }}</div>
    </div>
    <div class="glass-card rounded-3xl p-5 border-t-4 border-t-emerald-500">
        <div class="text-xs font-semibold text-slate-500">Online Sekarang</div>
        <div id="dash-online" class="text-3xl font-extrabold text-emerald-600 mt-2 tabular-nums">{{ number_format($stats['online_now']) }}</div>
    </div>
    <div class="glass-card rounded-3xl p-5 border-t-4 border-t-rose-500">
        <div class="text-xs font-semibold text-slate-500">Offline (Mengerjakan)</div>
        <div id="dash-offline" class="text-3xl font-extrabold text-rose-600 mt-2 tabular-nums">{{ number_format($stats['offline_now']) }}</div>
    </div>
    <div class="glass-card rounded-3xl p-5 border-t-4 border-t-amber-500">
        <div class="text-xs font-semibold text-slate-500">Sesi Terkunci</div>
        <div id="dash-locked" class="text-3xl font-extrabold text-amber-700 mt-2 tabular-nums">{{ number_format($stats['locked_sessions']) }}</div>
    </div>
    <div class="glass-card rounded-3xl p-5 border-t-4 border-t-slate-400">
        <div class="text-xs font-semibold text-slate-500">Belum Mulai (Ujian Berlangsung)</div>
        <div id="dash-not-started" class="text-3xl font-extrabold text-slate-600 mt-2 tabular-nums">{{ number_format($stats['ongoing_not_started']) }}</div>
    </div>
</div>

<!-- Ongoing & Upcoming Panels -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <!-- Ujian Berlangsung -->
    <div class="glass-card rounded-3xl p-6">
        <h2 class="text-base font-bold text-[#041E4E] mb-4">Ujian Sedang Berlangsung</h2>
        <div class="space-y-3">
            @forelse ($ongoingExams as $oe)
                @php($oeStats = $ongoingExamStats[$oe->id] ?? ['in_progress' => 0, 'finished' => 0, 'online' => 0, 'offline' => 0, 'remaining_human' => '00:00:00'])
                <div class="rounded-2xl border border-slate-200 bg-white/80 p-4 text-xs space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-bold text-[#041E4E] text-sm">{{ $oe->title }}</div>
                            <div class="text-slate-500">{{ $oe->jenjang }} &middot; {{ $oe->bidang_lomba }}</div>
                        </div>
                        <a href="{{ route('admin.monitoring', ['exam_id' => $oe->id]) }}" class="px-3 py-1 rounded-lg bg-sky-50 text-[#0077E6] font-bold hover:bg-sky-100 shrink-0">
                            Monitoring &rarr;
                        </a>
                    </div>
                    <div class="flex flex-wrap gap-3 text-slate-600">
                        <span>Mengerjakan: <strong>{{ $oeStats['in_progress'] }}</strong></span>
                        <span>Selesai: <strong>{{ $oeStats['finished'] }}</strong></span>
                        <span class="text-emerald-700">Online: <strong>{{ $oeStats['online'] }}</strong></span>
                        <span class="text-rose-700">Offline: <strong>{{ $oeStats['offline'] }}</strong></span>
                        <span>Sisa jendela: <strong class="tabular-nums">{{ $oeStats['remaining_human'] }}</strong></span>
                    </div>
                </div>
            @empty
                <div class="text-xs text-slate-500 py-4 text-center">Tidak ada ujian yang sedang berlangsung saat ini.</div>
            @endforelse
        </div>
    </div>

    <!-- Ujian Akan Datang (7 Hari) & Kesiapan -->
    <div class="glass-card rounded-3xl p-6">
        <h2 class="text-base font-bold text-[#041E4E] mb-4">Ujian Akan Datang (7 Hari) &amp; Kesiapan</h2>
        <div class="space-y-3">
            @forelse ($upcomingExams as $ue)
                @php($rd = $readinessMap[$ue->id] ?? null)
                <div class="rounded-2xl border border-slate-200 bg-white/80 p-4 text-xs space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-bold text-[#041E4E] text-sm">{{ $ue->title }}</div>
                            <div class="text-slate-500">Mulai: {{ $ue->start_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</div>
                        </div>
                        @if ($rd)
                            <span class="px-2.5 py-1 rounded-full font-bold uppercase text-[10px] {{ $rd['overall'] === 'pass' ? 'bg-emerald-100 text-emerald-800' : ($rd['overall'] === 'warn' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') }}">
                                {{ $rd['overall'] === 'pass' ? 'Siap' : ($rd['overall'] === 'warn' ? 'Peringatan' : 'Belum Siap') }}
                            </span>
                        @endif
                    </div>
                    @if ($rd)
                        <div class="space-y-1 pt-1 border-t border-slate-100">
                            @foreach ($rd['checks'] as $chk)
                                @if ($chk['status'] !== 'pass')
                                    <div class="flex items-center justify-between gap-2 {{ $chk['status'] === 'fail' ? 'text-rose-700' : 'text-amber-700' }}">
                                        <span>&bull; {{ $chk['label'] }}: {{ $chk['message'] }}</span>
                                        @if ($chk['key'] === 'warm_cache')
                                            <form action="{{ route('admin.exams.warm-cache', $ue) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="underline font-bold cursor-pointer">Panaskan</button>
                                            </form>
                                        @elseif ($chk['fix_url'])
                                            <a href="{{ $chk['fix_url'] }}" class="underline font-bold shrink-0">{{ $chk['fix_label'] }}</a>
                                        @endif
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </div>
            @empty
                <div class="text-xs text-slate-500 py-4 text-center">Tidak ada ujian dalam 7 hari ke depan.</div>
            @endforelse
        </div>
    </div>
</div>

<!-- Baru Selesai & Kesehatan Sistem -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <!-- Baru Selesai -->
    <div class="glass-card rounded-3xl p-6">
        <h2 class="text-base font-bold text-[#041E4E] mb-4">Ujian Baru Selesai</h2>
        <div class="space-y-2.5 text-xs">
            @forelse ($recentlyFinishedExams as $fe)
                <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
                    <div>
                        <div class="font-bold text-[#041E4E]">{{ $fe->title }}</div>
                        <div class="text-slate-400">Selesai: {{ $fe->end_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $fe->isResultsFinalized() ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                            {{ $fe->isResultsFinalized() ? 'FINAL' : 'HASIL SEMENTARA' }}
                        </span>
                        <a href="{{ route('admin.results', ['exam_id' => $fe->id]) }}" class="text-[#0077E6] font-bold hover:underline">Rekap &rarr;</a>
                    </div>
                </div>
            @empty
                <div class="text-slate-500 py-4 text-center">Belum ada ujian yang selesai.</div>
            @endforelse
        </div>
    </div>

    <!-- Kesehatan Sistem -->
    <div class="glass-card rounded-3xl p-6">
        <div class="flex items-center justify-between mb-4">
            <h2 class="text-base font-bold text-[#041E4E]">Kesehatan Sistem</h2>
            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase {{ $health['overall'] === 'pass' ? 'bg-emerald-100 text-emerald-800' : ($health['overall'] === 'warn' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') }}">
                {{ strtoupper($health['overall']) }}
            </span>
        </div>
        <div class="space-y-2 text-xs">
            @foreach ($health['items'] as $item)
                <div class="flex items-start justify-between gap-2 border-b border-slate-100 pb-2">
                    <div>
                        <span class="inline-block w-2 h-2 rounded-full mr-1.5 {{ $item['status'] === 'pass' ? 'bg-emerald-500' : ($item['status'] === 'warn' ? 'bg-amber-500' : 'bg-rose-500') }}"></span>
                        <strong class="text-[#041E4E]">{{ $item['label'] }}:</strong>
                        <span class="text-slate-600">{{ $item['value'] }}</span>
                        <div class="text-[11px] text-slate-400 pl-3.5">{{ $item['action'] }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>

<!-- Daftar Ujian Terbaru (existing) -->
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

<script>
const DASH_DATA_URL = @json(route('admin.dashboard.data'));
let dashDelayMs = 20000;

async function pollDashboard() {
    if (document.visibilityState === 'visible') {
        try {
            const res = await fetch(DASH_DATA_URL, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            const s = data.stats;
            document.getElementById('dash-total-participants').textContent = Number(s.total_participants).toLocaleString();
            document.getElementById('dash-active-exams').textContent = Number(s.active_exams).toLocaleString();
            document.getElementById('dash-in-progress').textContent = Number(s.in_progress_sessions).toLocaleString();
            document.getElementById('dash-submitted').textContent = Number(s.submitted_sessions).toLocaleString();
            document.getElementById('dash-online').textContent = Number(s.online_now).toLocaleString();
            document.getElementById('dash-offline').textContent = Number(s.offline_now).toLocaleString();
            document.getElementById('dash-locked').textContent = Number(s.locked_sessions).toLocaleString();
            document.getElementById('dash-not-started').textContent = Number(s.ongoing_not_started).toLocaleString();
            document.getElementById('dash-updated-at').textContent = `${data.updated_at_wib} WIB`;
            document.getElementById('dash-poll-status').textContent = '(auto-refresh 20 dtk)';
            dashDelayMs = 20000;
        } catch (e) {
            dashDelayMs = Math.min(120000, dashDelayMs * 2);
            document.getElementById('dash-poll-status').textContent = `(koneksi terganggu, coba lagi ${Math.round(dashDelayMs/1000)} dtk)`;
        }
    }
    setTimeout(pollDashboard, dashDelayMs);
}
setTimeout(pollDashboard, 20000);
</script>
@endsection
