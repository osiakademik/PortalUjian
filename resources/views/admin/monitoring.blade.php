@extends('layouts.admin')

@section('title', 'Monitoring Peserta — Admin OSIA')
@section('header', 'Monitoring Peserta & Kontrol Sesi')

@section('content')
@php
    $isAdmin = auth('web')->user()?->isAdmin() ?? false;
    $maxExtraMinutes = (int) config('osia.monitoring.max_extra_minutes', 60);
    $pollIntervalMs = max(5, (int) config('osia.monitoring.poll_interval_seconds', 15)) * 1000;
@endphp

@if (!$isAdmin)
    <div class="mb-5 rounded-2xl border border-sky-200 bg-sky-50/90 px-4 py-3 text-xs sm:text-sm text-[#041E4E]">
        <strong>Mode Panitia (Read-Only):</strong> Anda dapat memantau jalannya ujian dan melihat rekap hasil untuk pengumuman akhir acara.
    </div>
@endif

<!-- Summary Cards -->
<div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3 mb-5">
    <div class="glass-card rounded-2xl p-3.5 text-center">
        <div class="text-[11px] font-semibold text-slate-500">Total</div>
        <div id="sum-total" class="text-xl font-extrabold text-[#041E4E] tabular-nums">{{ number_format($summary['total']) }}</div>
    </div>
    <div class="glass-card rounded-2xl p-3.5 text-center">
        <div class="text-[11px] font-semibold text-slate-500">Belum Mulai</div>
        <div id="sum-not-started" class="text-xl font-extrabold text-slate-600 tabular-nums">{{ number_format($summary['not_started']) }}</div>
    </div>
    <div class="glass-card rounded-2xl p-3.5 text-center">
        <div class="text-[11px] font-semibold text-slate-500">Mengerjakan</div>
        <div id="sum-in-progress" class="text-xl font-extrabold text-[#0077E6] tabular-nums">{{ number_format($summary['in_progress']) }}</div>
    </div>
    <div class="glass-card rounded-2xl p-3.5 text-center">
        <div class="text-[11px] font-semibold text-slate-500">Selesai</div>
        <div id="sum-finished" class="text-xl font-extrabold text-purple-700 tabular-nums">{{ number_format($summary['finished']) }}</div>
    </div>
    <div class="glass-card rounded-2xl p-3.5 text-center">
        <div class="text-[11px] font-semibold text-slate-500">Online</div>
        <div id="sum-online" class="text-xl font-extrabold text-emerald-600 tabular-nums">{{ number_format($summary['online']) }}</div>
    </div>
    <div class="glass-card rounded-2xl p-3.5 text-center">
        <div class="text-[11px] font-semibold text-slate-500">Offline</div>
        <div id="sum-offline" class="text-xl font-extrabold text-rose-600 tabular-nums">{{ number_format($summary['offline']) }}</div>
    </div>
    <div class="glass-card rounded-2xl p-3.5 text-center">
        <div class="text-[11px] font-semibold text-slate-500">Sesi Terkunci</div>
        <div id="sum-locked" class="text-xl font-extrabold text-amber-600 tabular-nums">{{ number_format($summary['locked']) }}</div>
    </div>
</div>

<!-- Filters & Toolbar -->
<div class="glass-card rounded-3xl p-5 mb-5 space-y-3">
    <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5">
        <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nama / username / sekolah..."
               class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs lg:col-span-2">

        <select name="exam_id" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Ujian</option>
            @foreach ($exams as $exam)
                <option value="{{ $exam->id }}" {{ request('exam_id') == $exam->id ? 'selected' : '' }}>{{ $exam->title }}</option>
            @endforeach
        </select>

        <select name="jenjang" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Jenjang</option>
            @foreach ($jenjangs as $j)
                <option value="{{ $j }}" {{ request('jenjang') === $j ? 'selected' : '' }}>{{ $j }}</option>
            @endforeach
        </select>

        <select name="status" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Status Ujian</option>
            <option value="not_started" {{ request('status') === 'not_started' ? 'selected' : '' }}>Belum Mulai</option>
            <option value="in_progress" {{ request('status') === 'in_progress' ? 'selected' : '' }}>Sedang Mengerjakan</option>
            <option value="submitted" {{ request('status') === 'submitted' ? 'selected' : '' }}>Submitted</option>
            <option value="auto_submitted" {{ request('status') === 'auto_submitted' ? 'selected' : '' }}>Auto-Submitted</option>
            <option value="force_finished" {{ request('status') === 'force_finished' ? 'selected' : '' }}>Force Finished</option>
        </select>

        <select name="asal_sekolah" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Sekolah</option>
            @foreach ($schools as $school)
                <option value="{{ $school }}" {{ request('asal_sekolah') === $school ? 'selected' : '' }}>{{ $school }}</option>
            @endforeach
        </select>

        <select name="kabupaten_kota" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Kab/Kota</option>
            @foreach ($cities as $city)
                <option value="{{ $city }}" {{ request('kabupaten_kota') === $city ? 'selected' : '' }}>{{ $city }}</option>
            @endforeach
        </select>

        <select name="connection_status" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Koneksi</option>
            <option value="online" {{ request('connection_status') === 'online' ? 'selected' : '' }}>Online</option>
            <option value="unstable" {{ request('connection_status') === 'unstable' ? 'selected' : '' }}>Tidak Stabil</option>
            <option value="offline" {{ request('connection_status') === 'offline' ? 'selected' : '' }}>Offline</option>
            <option value="locked" {{ request('connection_status') === 'locked' ? 'selected' : '' }}>Sesi Terkunci</option>
        </select>

        <select name="per_page" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            @foreach ([25, 50, 100] as $pp)
                <option value="{{ $pp }}" {{ (int) request('per_page', 50) === $pp ? 'selected' : '' }}>{{ $pp }} / halaman</option>
            @endforeach
        </select>

        <div class="flex gap-2">
            <button type="submit" class="btn-osia-navy flex-1 rounded-xl px-4 py-2 text-xs font-bold cursor-pointer">Terapkan</button>
            <a href="{{ route('admin.monitoring') }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset filter</a>
        </div>
    </form>

    <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-200/70 text-xs">
        <div class="text-slate-500">
            Diperbarui <strong id="monitoring-updated-at" class="text-[#041E4E]">{{ $updatedAtWib }} WIB</strong>
            <span id="monitoring-poll-status" class="ml-2 text-slate-400">(auto-refresh 15 dtk)</span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.monitoring.export.csv', request()->query()) }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">
                Ekspor CSV
            </a>
            @if ($isAdmin)
                <button type="button" onclick="openBulkTimeModal()" class="px-3.5 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-bold cursor-pointer">
                    + Tambah Waktu Massal
                </button>
            @endif
        </div>
    </div>
</div>

<!-- Table -->
@php
    $sortLink = function (string $col) {
        $isCurrent = request('sort', 'name') === $col;
        $nextDir = ($isCurrent && request('dir', 'asc') === 'asc') ? 'desc' : 'asc';
        return route('admin.monitoring', array_merge(request()->query(), ['sort' => $col, 'dir' => $nextDir]));
    };
@endphp
<div class="glass-card rounded-3xl overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead>
                <tr class="text-xs uppercase text-slate-500 bg-slate-50/70 border-b border-slate-200">
                    <th class="px-5 py-3.5"><a href="{{ $sortLink('name') }}" class="hover:text-[#041E4E]">Peserta &updownarrow;</a></th>
                    <th class="px-4 py-3.5">Sekolah / Kategori</th>
                    <th class="px-4 py-3.5 text-center">Koneksi</th>
                    <th class="px-4 py-3.5"><a href="{{ $sortLink('progress') }}" class="hover:text-[#041E4E]">Status &amp; Progres &updownarrow;</a></th>
                    <th class="px-4 py-3.5"><a href="{{ $sortLink('remaining_seconds') }}" class="hover:text-[#041E4E]">Sisa Waktu &updownarrow;</a></th>
                    <th class="px-4 py-3.5"><a href="{{ $sortLink('last_seen_at') }}" class="hover:text-[#041E4E]">Terakhir Terlihat &updownarrow;</a></th>
                    @if ($isAdmin)
                        <th class="px-5 py-3.5 text-right">Kontrol Admin</th>
                    @endif
                </tr>
            </thead>
            <tbody id="monitoring-tbody" class="divide-y divide-slate-100 bg-white/60">
                @forelse ($rows as $row)
                    <tr class="hover:bg-sky-50/50 cursor-pointer" onclick="openDetailModal({{ $row['participant_id'] }})">
                        <td class="px-5 py-3.5">
                            <div class="font-bold text-[#041E4E]">{{ $row['name'] }}</div>
                            <div class="text-xs text-slate-500">{{ $row['username'] }}</div>
                        </td>
                        <td class="px-4 py-3.5 text-xs">
                            <div class="font-semibold text-slate-700">{{ $row['asal_sekolah'] }}</div>
                            <div class="text-slate-400">{{ $row['kabupaten_kota'] }} &middot; {{ $row['jenjang'] }} &middot; {{ $row['bidang_lomba'] }}</div>
                        </td>
                        <td class="px-4 py-3.5 text-center text-xs">
                            @if ($row['connection_status'] === 'online')
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 font-semibold">Online</span>
                            @elseif ($row['connection_status'] === 'unstable')
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-semibold">Tidak Stabil</span>
                            @elseif ($row['connection_status'] === 'locked')
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-100 text-amber-900 font-semibold">Sesi Terkunci</span>
                            @else
                                <span class="text-slate-400">Offline</span>
                            @endif
                        </td>
                        <td class="px-4 py-3.5 text-xs space-y-0.5">
                            <div class="font-semibold text-slate-700">{{ $row['exam_title'] ?? '-' }}</div>
                            <div>
                                <span class="px-2 py-0.5 rounded-full {{ $row['session_status'] === 'in_progress' ? 'bg-sky-100 text-[#0077E6]' : 'bg-slate-100 text-slate-700' }} font-bold">
                                    {{ $row['status_label'] }}
                                </span>
                                @if ($row['session_id'])
                                    <span class="ml-1 font-semibold text-[#041E4E]">{{ $row['answers_count'] }}/{{ $row['questions_count'] }}</span>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3.5 text-xs tabular-nums">
                            <div class="font-bold text-[#041E4E]">{{ $row['remaining_human'] }}</div>
                            <div class="text-slate-400">Mulai: {{ $row['started_at_wib'] }}</div>
                        </td>
                        <td class="px-4 py-3.5 text-xs text-slate-600 whitespace-nowrap">
                            {{ $row['last_seen_human'] }}
                        </td>
                        @if ($isAdmin)
                            <td class="px-5 py-3.5 text-right whitespace-nowrap space-x-1" onclick="event.stopPropagation()">
                                @if ($row['has_lock'])
                                    <button type="button"
                                            onclick='openResetModal(@json($row))'
                                            class="px-2.5 py-1 rounded-lg bg-amber-100 text-amber-900 text-xs font-bold hover:bg-amber-200 cursor-pointer">
                                        Reset Sesi
                                    </button>
                                @endif
                                @if ($row['session_id'] && $row['session_status'] === 'in_progress')
                                    <button type="button"
                                            onclick='openAddTimeModal(@json($row))'
                                            class="px-2.5 py-1 rounded-lg bg-sky-100 text-[#041E4E] text-xs font-bold hover:bg-sky-200 cursor-pointer">
                                        +Waktu
                                    </button>
                                    <button type="button"
                                            onclick='openForceFinishModal(@json($row))'
                                            class="px-2.5 py-1 rounded-lg bg-rose-100 text-rose-800 text-xs font-bold hover:bg-rose-200 cursor-pointer">
                                        Force Finish
                                    </button>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $isAdmin ? 7 : 6 }}" class="px-5 py-10 text-center text-slate-500">Tidak ada peserta yang cocok dengan filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($paginator->hasPages())
        <div class="px-5 py-4 border-t border-slate-200/70">
            {{ $paginator->links() }}
        </div>
    @endif
</div>

<!-- Detail Modal (Read-Only) -->
<div id="detail-modal" class="hidden fixed inset-0 z-50 items-center justify-center p-4 bg-slate-900/60">
    <div class="bg-white rounded-3xl max-w-xl w-full p-6 shadow-2xl space-y-4 max-h-[85vh] overflow-y-auto">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <h3 class="text-base font-bold text-[#041E4E]">Detail Peserta &amp; Riwayat Aksi</h3>
            <button type="button" onclick="closeAllModals()" class="text-xs font-bold text-slate-500 hover:text-slate-800 cursor-pointer">Tutup</button>
        </div>
        <div id="detail-modal-body" class="text-xs space-y-3 text-slate-700">Memuat...</div>
    </div>
</div>

@if ($isAdmin)
<!-- Reset Sesi Modal -->
<div id="reset-modal" class="hidden fixed inset-0 z-50 items-center justify-center p-4 bg-slate-900/60">
    <form id="reset-form" method="POST" class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
        @csrf
        <h3 class="text-base font-bold text-[#041E4E]">Konfirmasi Reset Sesi Login</h3>
        <p id="reset-desc" class="text-xs text-slate-600"></p>
        <div>
            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Alasan Reset (min. 5 karakter)</label>
            <input type="text" name="reason" required minlength="5" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
        </div>
        <div class="flex justify-end gap-2">
            <button type="button" onclick="closeAllModals()" class="px-4 py-2 rounded-xl bg-slate-100 text-xs font-bold cursor-pointer">Batal</button>
            <button type="submit" class="px-4 py-2 rounded-xl bg-amber-600 text-white text-xs font-bold cursor-pointer">Reset Sesi</button>
        </div>
    </form>
</div>

<!-- Force Finish Modal -->
<div id="force-finish-modal" class="hidden fixed inset-0 z-50 items-center justify-center p-4 bg-slate-900/60">
    <form id="force-finish-form" method="POST" class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
        @csrf
        <h3 class="text-base font-bold text-rose-700">Konfirmasi Force Finish</h3>
        <p id="ff-desc" class="text-xs text-slate-600"></p>
        <div>
            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Ketik Username Peserta untuk Konfirmasi</label>
            <input type="text" name="confirm_username" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
        </div>
        <div>
            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Alasan Force Finish (min. 5 karakter)</label>
            <input type="text" name="reason" required minlength="5" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
        </div>
        <div class="flex justify-end gap-2">
            <button type="button" onclick="closeAllModals()" class="px-4 py-2 rounded-xl bg-slate-100 text-xs font-bold cursor-pointer">Batal</button>
            <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 text-white text-xs font-bold cursor-pointer">Ya, Force Finish</button>
        </div>
    </form>
</div>

<!-- Add Time Modal -->
<div id="add-time-modal" class="hidden fixed inset-0 z-50 items-center justify-center p-4 bg-slate-900/60">
    <form id="add-time-form" method="POST" class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
        @csrf
        <h3 class="text-base font-bold text-[#041E4E]">Tambah Waktu Peserta</h3>
        <p id="add-time-desc" class="text-xs text-slate-600"></p>
        <div>
            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Tambahan Waktu (1 - {{ $maxExtraMinutes }} menit)</label>
            <input type="number" name="minutes" min="1" max="{{ $maxExtraMinutes }}" value="10" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
        </div>
        <div>
            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Alasan (min. 5 karakter)</label>
            <input type="text" name="reason" required minlength="5" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
        </div>
        <div class="flex justify-end gap-2">
            <button type="button" onclick="closeAllModals()" class="px-4 py-2 rounded-xl bg-slate-100 text-xs font-bold cursor-pointer">Batal</button>
            <button type="submit" class="btn-osia-primary px-4 py-2 rounded-xl text-xs font-bold cursor-pointer">Simpan Tambahan Waktu</button>
        </div>
    </form>
</div>

<!-- Bulk Add Time Modal -->
<div id="bulk-time-modal" class="hidden fixed inset-0 z-50 items-center justify-center p-4 bg-slate-900/60">
    <form action="{{ route('admin.monitoring.bulk-add-time') }}" method="POST" class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
        @csrf
        <h3 class="text-base font-bold text-[#041E4E]">Tambah Waktu Massal</h3>
        <p class="text-xs text-slate-600">Hanya berlaku untuk peserta dengan status <strong>Sedang Mengerjakan</strong> pada ujian terpilih (terdampak saat ini: <strong id="bulk-in-progress-count">{{ $summary['in_progress'] }}</strong>).</p>
        <div>
            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Pilih Ujian</label>
            <select name="exam_id" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                @foreach ($exams as $exam)
                    <option value="{{ $exam->id }}" {{ request('exam_id') == $exam->id ? 'selected' : '' }}>{{ $exam->title }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Filter Sekolah (Opsional)</label>
            <input type="text" name="asal_sekolah" value="{{ request('asal_sekolah') }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
        </div>
        <div>
            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Filter Kab/Kota (Opsional)</label>
            <input type="text" name="kabupaten_kota" value="{{ request('kabupaten_kota') }}" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
        </div>
        <div>
            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Tambahan Waktu (1 - {{ $maxExtraMinutes }} menit)</label>
            <input type="number" name="minutes" min="1" max="{{ $maxExtraMinutes }}" value="10" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
        </div>
        <div>
            <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Alasan (min. 5 karakter)</label>
            <input type="text" name="reason" required minlength="5" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
        </div>
        <div class="flex justify-end gap-2">
            <button type="button" onclick="closeAllModals()" class="px-4 py-2 rounded-xl bg-slate-100 text-xs font-bold cursor-pointer">Batal</button>
            <button type="submit" class="btn-osia-primary px-4 py-2 rounded-xl text-xs font-bold cursor-pointer">Tambah Waktu Massal</button>
        </div>
    </form>
</div>
@endif

<script>
const IS_ADMIN = @json($isAdmin);
const DATA_URL = @json(route('admin.monitoring.data', request()->query()));
const DETAIL_URL_BASE = @json(url('/admin/monitoring/participants'));
const RESET_URL_BASE = @json(url('/admin/participants'));
const SESSION_URL_BASE = @json(url('/admin/sessions'));
const BASE_INTERVAL_MS = @json($pollIntervalMs);
let currentDelayMs = BASE_INTERVAL_MS;
let modalOpen = false;
let pollTimer = null;

function esc(str) {
    return String(str ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}

function showModal(id) {
    closeAllModals();
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.remove('hidden');
    el.classList.add('flex');
    modalOpen = true;
}

function closeAllModals() {
    ['detail-modal', 'reset-modal', 'force-finish-modal', 'add-time-modal', 'bulk-time-modal'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.classList.add('hidden');
            el.classList.remove('flex');
        }
    });
    modalOpen = false;
}

@if ($isAdmin)
function openResetModal(row) {
    document.getElementById('reset-form').action = `${RESET_URL_BASE}/${row.participant_id}/reset-session`;
    document.getElementById('reset-desc').textContent = `Reset sesi login untuk ${row.name} (${row.username}) pada ujian ${row.exam_title || '-'}.`;
    showModal('reset-modal');
}

function openForceFinishModal(row) {
    document.getElementById('force-finish-form').action = `${SESSION_URL_BASE}/${row.session_id}/force-finish`;
    document.getElementById('ff-desc').textContent = `Force finish ujian untuk ${row.name} (${row.username}). Ketik "${row.username}" untuk konfirmasi.`;
    showModal('force-finish-modal');
}

function openAddTimeModal(row) {
    document.getElementById('add-time-form').action = `${SESSION_URL_BASE}/${row.session_id}/add-time`;
    document.getElementById('add-time-desc').textContent = `Tambah waktu untuk ${row.name} (${row.username}).`;
    showModal('add-time-modal');
}

function openBulkTimeModal() {
    showModal('bulk-time-modal');
}
@endif

async function openDetailModal(participantId) {
    showModal('detail-modal');
    const body = document.getElementById('detail-modal-body');
    body.textContent = 'Memuat...';
    try {
        const res = await fetch(`${DETAIL_URL_BASE}/${participantId}`, { headers: { 'Accept': 'application/json' } });
        const data = await res.json();
        const p = data.participant;
        const s = data.session;
        const logs = data.audit_logs || [];
        body.innerHTML = `
            <div class="rounded-2xl bg-slate-50 p-3.5 space-y-1">
                <div><strong>Nama:</strong> ${esc(p.name)} (${esc(p.username)})</div>
                <div><strong>Kode Pendaftaran:</strong> ${esc(p.registration_code)}</div>
                <div><strong>Sekolah / Kab:</strong> ${esc(p.asal_sekolah)} &middot; ${esc(p.kabupaten_kota)}</div>
                <div><strong>Kategori:</strong> ${esc(p.jenjang)} &middot; ${esc(p.bidang_lomba)}</div>
                ${p.last_login_ip !== undefined ? `
                    <div><strong>IP Login Terakhir:</strong> ${esc(p.last_login_ip || '-')} (${esc(p.last_login_at_wib || '-')})</div>
                    <div class="truncate" title="${esc(p.last_login_user_agent || '')}"><strong>User-Agent:</strong> ${esc(p.last_login_user_agent || '-')}</div>
                ` : ''}
            </div>
            ${s ? `
            <div class="rounded-2xl bg-sky-50 p-3.5 space-y-1">
                <div><strong>Ujian:</strong> ${esc(s.exam_title)}</div>
                <div><strong>Status:</strong> ${esc(s.status)} &middot; <strong>Terjawab:</strong> ${esc(s.answers_count)}</div>
                <div><strong>Mulai:</strong> ${esc(s.started_at_wib)}</div>
                <div><strong>Batas Efektif:</strong> ${esc(s.effective_ends_at_wib)} (+${esc(s.extra_minutes)} mnt)</div>
                <div><strong>Terakhir Terlihat:</strong> ${esc(s.last_seen_wib || '-')}</div>
            </div>` : '<div class="text-slate-500">Belum ada sesi ujian.</div>'}
            <div>
                <div class="font-bold text-[#041E4E] mb-1.5">Riwayat Aksi Admin</div>
                ${logs.length ? logs.map(l => `
                    <div class="border-b border-slate-100 py-1.5">
                        <span class="font-bold">${esc(l.action)}</span> oleh ${esc(l.user_name)} (${esc(l.created_at_wib)})
                        ${l.reason ? `<div class="text-slate-500">Alasan: ${esc(l.reason)}</div>` : ''}
                    </div>
                `).join('') : '<div class="text-slate-400">Belum ada riwayat aksi admin.</div>'}
            </div>
        `;
    } catch (e) {
        body.textContent = 'Gagal memuat detail peserta.';
    }
}

function renderConnBadge(status) {
    if (status === 'online') return '<span class="inline-flex items-center px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 font-semibold">Online</span>';
    if (status === 'unstable') return '<span class="inline-flex items-center px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-semibold">Tidak Stabil</span>';
    if (status === 'locked') return '<span class="inline-flex items-center px-2.5 py-1 rounded-full bg-amber-100 text-amber-900 font-semibold">Sesi Terkunci</span>';
    return '<span class="text-slate-400">Offline</span>';
}

function renderRows(rows) {
    const tbody = document.getElementById('monitoring-tbody');
    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="${IS_ADMIN ? 7 : 6}" class="px-5 py-10 text-center text-slate-500">Tidak ada peserta yang cocok dengan filter.</td></tr>`;
        return;
    }
    tbody.innerHTML = rows.map(row => {
        @if ($isAdmin)
        const jsonRow = esc(JSON.stringify(row));
        const actions = `
            <td class="px-5 py-3.5 text-right whitespace-nowrap space-x-1" onclick="event.stopPropagation()">
                ${row.has_lock ? `<button type="button" onclick='openResetModal(${jsonRow})' class="px-2.5 py-1 rounded-lg bg-amber-100 text-amber-900 text-xs font-bold hover:bg-amber-200 cursor-pointer">Reset Sesi</button>` : ''}
                ${(row.session_id && row.session_status === 'in_progress') ? `
                    <button type="button" onclick='openAddTimeModal(${jsonRow})' class="px-2.5 py-1 rounded-lg bg-sky-100 text-[#041E4E] text-xs font-bold hover:bg-sky-200 cursor-pointer">+Waktu</button>
                    <button type="button" onclick='openForceFinishModal(${jsonRow})' class="px-2.5 py-1 rounded-lg bg-rose-100 text-rose-800 text-xs font-bold hover:bg-rose-200 cursor-pointer">Force Finish</button>
                ` : ''}
            </td>
        `;
        @else
        const actions = '';
        @endif
        return `
            <tr class="hover:bg-sky-50/50 cursor-pointer" onclick="openDetailModal(${row.participant_id})">
                <td class="px-5 py-3.5"><div class="font-bold text-[#041E4E]">${esc(row.name)}</div><div class="text-xs text-slate-500">${esc(row.username)}</div></td>
                <td class="px-4 py-3.5 text-xs"><div class="font-semibold text-slate-700">${esc(row.asal_sekolah)}</div><div class="text-slate-400">${esc(row.kabupaten_kota)} &middot; ${esc(row.jenjang)} &middot; ${esc(row.bidang_lomba)}</div></td>
                <td class="px-4 py-3.5 text-center text-xs">${renderConnBadge(row.connection_status)}</td>
                <td class="px-4 py-3.5 text-xs space-y-0.5"><div class="font-semibold text-slate-700">${esc(row.exam_title || '-')}</div><div><span class="px-2 py-0.5 rounded-full ${row.session_status === 'in_progress' ? 'bg-sky-100 text-[#0077E6]' : 'bg-slate-100 text-slate-700'} font-bold">${esc(row.status_label)}</span>${row.session_id ? `<span class="ml-1 font-semibold text-[#041E4E]">${row.answers_count}/${row.questions_count}</span>` : ''}</div></td>
                <td class="px-4 py-3.5 text-xs tabular-nums"><div class="font-bold text-[#041E4E]">${esc(row.remaining_human)}</div><div class="text-slate-400">Mulai: ${esc(row.started_at_wib)}</div></td>
                <td class="px-4 py-3.5 text-xs text-slate-600 whitespace-nowrap">${esc(row.last_seen_human)}</td>
                ${actions}
            </tr>
        `;
    }).join('');
}

async function pollMonitoring() {
    if (document.visibilityState === 'visible' && !modalOpen) {
        try {
            const res = await fetch(DATA_URL, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            document.getElementById('sum-total').textContent = Number(data.summary.total).toLocaleString();
            document.getElementById('sum-not-started').textContent = Number(data.summary.not_started).toLocaleString();
            document.getElementById('sum-in-progress').textContent = Number(data.summary.in_progress).toLocaleString();
            document.getElementById('sum-finished').textContent = Number(data.summary.finished).toLocaleString();
            document.getElementById('sum-online').textContent = Number(data.summary.online).toLocaleString();
            document.getElementById('sum-offline').textContent = Number(data.summary.offline).toLocaleString();
            document.getElementById('sum-locked').textContent = Number(data.summary.locked).toLocaleString();
            const bulkEl = document.getElementById('bulk-in-progress-count');
            if (bulkEl) bulkEl.textContent = data.summary.in_progress;
            document.getElementById('monitoring-updated-at').textContent = `${data.updated_at_wib} WIB`;
            document.getElementById('monitoring-poll-status').textContent = '(auto-refresh 15 dtk)';
            renderRows(data.rows);
            currentDelayMs = BASE_INTERVAL_MS;
        } catch (e) {
            currentDelayMs = Math.min(120000, currentDelayMs * 2);
            document.getElementById('monitoring-poll-status').textContent = `(koneksi terganggu, coba lagi ${Math.round(currentDelayMs/1000)} dtk)`;
        }
    }
    pollTimer = setTimeout(pollMonitoring, currentDelayMs);
}

pollTimer = setTimeout(pollMonitoring, BASE_INTERVAL_MS);
</script>
@endsection
