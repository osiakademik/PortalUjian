@extends('layouts.admin')

@section('title', 'Monitoring Peserta — Admin OSIA')
@section('header', 'Monitoring Peserta & Kontrol Sesi')

@section('content')
@php
    $isAdmin = auth('web')->user()?->isAdmin() ?? false;
    $toggleDir = fn (string $col) => ($sort === $col && $dir === 'asc') ? 'desc' : 'asc';
@endphp

@if (!$isAdmin)
    <div class="mb-5 rounded-2xl border border-sky-200 bg-sky-50/90 px-4 py-3 text-xs sm:text-sm text-[#041E4E]">
        <strong>Mode Panitia (Read-Only):</strong> Anda dapat memantau jalannya ujian, melihat detail sesi, dan mengekspor snapshot CSV.
    </div>
@endif

<!-- Summary Cards -->
<div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3 mb-5">
    <div class="glass-card rounded-2xl p-3.5 text-center">
        <div class="text-[11px] font-semibold text-slate-500">Total</div>
        <div id="sum-total" class="text-xl font-extrabold text-[#041E4E] tabular-nums mt-0.5">{{ $summary['total'] }}</div>
    </div>
    <div class="glass-card rounded-2xl p-3.5 text-center">
        <div class="text-[11px] font-semibold text-slate-500">Belum Mulai</div>
        <div id="sum-not-started" class="text-xl font-extrabold text-slate-600 tabular-nums mt-0.5">{{ $summary['not_started'] }}</div>
    </div>
    <div class="glass-card rounded-2xl p-3.5 text-center">
        <div class="text-[11px] font-semibold text-slate-500">Mengerjakan</div>
        <div id="sum-in-progress" class="text-xl font-extrabold text-[#0077E6] tabular-nums mt-0.5">{{ $summary['in_progress'] }}</div>
    </div>
    <div class="glass-card rounded-2xl p-3.5 text-center">
        <div class="text-[11px] font-semibold text-slate-500">Selesai</div>
        <div id="sum-finished" class="text-xl font-extrabold text-emerald-700 tabular-nums mt-0.5">{{ $summary['finished'] }}</div>
    </div>
    <div class="glass-card rounded-2xl p-3.5 text-center">
        <div class="text-[11px] font-semibold text-slate-500">Online</div>
        <div id="sum-online" class="text-xl font-extrabold text-emerald-600 tabular-nums mt-0.5">{{ $summary['online'] }}</div>
    </div>
    <div class="glass-card rounded-2xl p-3.5 text-center">
        <div class="text-[11px] font-semibold text-slate-500">Offline</div>
        <div id="sum-offline" class="text-xl font-extrabold text-rose-600 tabular-nums mt-0.5">{{ $summary['offline'] }}</div>
    </div>
    <div class="glass-card rounded-2xl p-3.5 text-center col-span-2 sm:col-span-1">
        <div class="text-[11px] font-semibold text-slate-500">Sesi Terkunci</div>
        <div id="sum-locked" class="text-xl font-extrabold text-amber-600 tabular-nums mt-0.5">{{ $summary['locked'] }}</div>
    </div>
</div>

<!-- Filters & Actions -->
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
            <option value="">Semua Status</option>
            <option value="not_started" {{ request('status') === 'not_started' ? 'selected' : '' }}>Belum Mulai</option>
            <option value="in_progress" {{ request('status') === 'in_progress' ? 'selected' : '' }}>Sedang Mengerjakan</option>
            <option value="submitted" {{ request('status') === 'submitted' ? 'selected' : '' }}>Submitted</option>
            <option value="auto_submitted" {{ request('status') === 'auto_submitted' ? 'selected' : '' }}>Auto-Submitted</option>
            <option value="force_finished" {{ request('status') === 'force_finished' ? 'selected' : '' }}>Force Finished</option>
        </select>

        <select name="asal_sekolah" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Sekolah</option>
            @foreach ($schools as $sch)
                <option value="{{ $sch }}" {{ request('asal_sekolah') === $sch ? 'selected' : '' }}>{{ $sch }}</option>
            @endforeach
        </select>

        <select name="kabupaten_kota" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Kab/Kota</option>
            @foreach ($cities as $city)
                <option value="{{ $city }}" {{ request('kabupaten_kota') === $city ? 'selected' : '' }}>{{ $city }}</option>
            @endforeach
        </select>

        <select name="connection" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Koneksi</option>
            <option value="online" {{ request('connection') === 'online' ? 'selected' : '' }}>Online</option>
            <option value="unstable" {{ request('connection') === 'unstable' ? 'selected' : '' }}>Tidak Stabil</option>
            <option value="offline" {{ request('connection') === 'offline' ? 'selected' : '' }}>Offline</option>
            <option value="locked" {{ request('connection') === 'locked' ? 'selected' : '' }}>Sesi Terkunci</option>
        </select>

        <select name="per_page" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            @foreach ([25, 50, 100] as $pp)
                <option value="{{ $pp }}" {{ $perPage === $pp ? 'selected' : '' }}>{{ $pp }} / halaman</option>
            @endforeach
        </select>

        <div class="flex gap-2">
            <button type="submit" class="btn-osia-navy flex-1 rounded-xl px-4 py-2 text-xs font-bold cursor-pointer">Terapkan</button>
            <a href="{{ route('admin.monitoring') }}" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-200/70 text-xs">
        <div class="text-slate-500">
            <span id="monitoring-updated-at">Diperbarui {{ now('Asia/Jakarta')->format('H:i:s') }} WIB</span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.monitoring.export.csv', request()->query()) }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">
                Ekspor CSV
            </a>
            @if ($isAdmin)
                <button type="button" onclick="openBulkExtendModal()" class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold cursor-pointer">
                    + Tambah Waktu Massal
                </button>
            @endif
        </div>
    </div>
</div>

<!-- Table -->
<div class="glass-card rounded-3xl overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead>
                <tr class="text-xs uppercase text-slate-500 bg-slate-50/70 border-b border-slate-200">
                    <th class="px-4 py-3.5">
                        <a href="{{ request()->fullUrlWithQuery(['sort' => 'name', 'dir' => $toggleDir('name')]) }}" class="hover:text-[#041E4E]">Peserta</a>
                    </th>
                    <th class="px-4 py-3.5">Sekolah / Kota</th>
                    <th class="px-4 py-3.5">Ujian &amp; Status</th>
                    <th class="px-4 py-3.5 text-center">Koneksi</th>
                    <th class="px-4 py-3.5 text-center">
                        <a href="{{ request()->fullUrlWithQuery(['sort' => 'progress', 'dir' => $toggleDir('progress')]) }}" class="hover:text-[#041E4E]">Progres</a>
                    </th>
                    <th class="px-4 py-3.5 text-center">
                        <a href="{{ request()->fullUrlWithQuery(['sort' => 'remaining', 'dir' => $toggleDir('remaining')]) }}" class="hover:text-[#041E4E]">Sisa Waktu</a>
                    </th>
                    <th class="px-4 py-3.5">
                        <a href="{{ request()->fullUrlWithQuery(['sort' => 'last_seen', 'dir' => $toggleDir('last_seen')]) }}" class="hover:text-[#041E4E]">Terakhir Terlihat</a>
                    </th>
                    @if ($isAdmin)
                        <th class="px-4 py-3.5 text-right">Kontrol Admin</th>
                    @endif
                </tr>
            </thead>
            <tbody id="monitoring-tbody" class="divide-y divide-slate-100 bg-white/60">
                @forelse ($rows as $row)
                    <tr class="hover:bg-sky-50/50 cursor-pointer" onclick="openDetailModal({{ $row['participant_id'] }})">
                        <td class="px-4 py-3">
                            <div class="font-bold text-[#041E4E]">{{ $row['name'] }}</div>
                            <div class="text-xs text-slate-500">{{ $row['username'] }} &middot; {{ $row['jenjang'] }} {{ $row['bidang_lomba'] }}</div>
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-600">
                            <div>{{ $row['asal_sekolah'] }}</div>
                            <div class="text-slate-400">{{ $row['kabupaten_kota'] }}</div>
                        </td>
                        <td class="px-4 py-3 text-xs">
                            <div class="font-semibold text-slate-700">{{ $row['exam_title'] ?? '-' }}</div>
                            <span class="inline-block mt-0.5 px-2 py-0.5 rounded-full font-bold {{ $row['session_status'] === 'in_progress' ? 'bg-sky-100 text-[#0077E6]' : ($row['session_status'] === 'not_started' ? 'bg-slate-100 text-slate-600' : 'bg-emerald-100 text-emerald-800') }}">
                                {{ $row['status_label'] }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-center text-xs">
                            @if ($row['connection'] === 'online')
                                <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 font-semibold">Online</span>
                            @elseif ($row['connection'] === 'unstable')
                                <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-semibold">Tidak Stabil</span>
                            @elseif ($row['connection'] === 'offline')
                                <span class="px-2.5 py-1 rounded-full bg-rose-100 text-rose-800 font-semibold">Offline</span>
                            @elseif ($row['connection'] === 'locked')
                                <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-900 font-semibold">Sesi Terkunci</span>
                            @else
                                <span class="text-slate-400">-</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center text-xs font-bold text-[#041E4E] tabular-nums">{{ $row['progress_label'] }}</td>
                        <td class="px-4 py-3 text-center text-xs font-bold tabular-nums">
                            {{ $row['remaining_formatted'] }}
                            @if ($row['extra_minutes'] > 0)
                                <span class="text-[10px] text-indigo-600">(+{{ $row['extra_minutes'] }}m)</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-600">
                            <div>{{ $row['last_seen_human'] }}</div>
                            <div class="text-[10px] text-slate-400">Mulai: {{ $row['started_at_wib'] }}</div>
                        </td>
                        @if ($isAdmin)
                            <td class="px-4 py-3 text-right whitespace-nowrap space-x-1" onclick="event.stopPropagation()">
                                @if ($row['has_lock'] || $row['session_status'] === 'in_progress')
                                    <button type="button"
                                            onclick='openResetModal(@json($row))'
                                            class="px-2.5 py-1 rounded-lg bg-amber-100 text-amber-900 text-xs font-bold hover:bg-amber-200 cursor-pointer">
                                        Reset Sesi
                                    </button>
                                @endif
                                @if ($row['session_id'] && $row['session_status'] === 'in_progress')
                                    <button type="button"
                                            onclick='openExtendModal(@json($row))'
                                            class="px-2.5 py-1 rounded-lg bg-indigo-100 text-indigo-800 text-xs font-bold hover:bg-indigo-200 cursor-pointer">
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
                        <td colspan="{{ $isAdmin ? 8 : 7 }}" class="px-5 py-10 text-center text-slate-500">Tidak ada peserta yang cocok dengan filter.</td>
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
<div id="detail-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
    <div class="bg-white rounded-3xl max-w-xl w-full p-6 max-h-[85vh] overflow-y-auto space-y-4">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
            <h3 class="text-base font-bold text-[#041E4E]">Detail Peserta &amp; Riwayat Aksi</h3>
            <button type="button" onclick="closeAllModals()" class="px-2.5 py-1 rounded-lg bg-slate-100 text-xs font-bold cursor-pointer">Tutup</button>
        </div>
        <div id="detail-body" class="text-xs text-slate-700 space-y-3">Memuat...</div>
    </div>
</div>

@if ($isAdmin)
    <!-- Reset Sesi Modal -->
    <div id="reset-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
        <form id="reset-form" method="POST" class="bg-white rounded-3xl max-w-md w-full p-6 space-y-4">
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
    <div id="force-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
        <form id="force-form" method="POST" class="bg-white rounded-3xl max-w-md w-full p-6 space-y-4">
            @csrf
            <h3 class="text-base font-bold text-rose-700">Konfirmasi Force Finish</h3>
            <p id="force-desc" class="text-xs text-slate-600"></p>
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

    <!-- Extend Time Modal -->
    <div id="extend-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
        <form id="extend-form" method="POST" class="bg-white rounded-3xl max-w-md w-full p-6 space-y-4">
            @csrf
            <h3 class="text-base font-bold text-[#041E4E]">Tambah Waktu Peserta</h3>
            <p id="extend-desc" class="text-xs text-slate-600"></p>
            <div>
                <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Tambahan Menit (1–{{ $maxExtraMinutes }})</label>
                <input type="number" name="minutes" min="1" max="{{ $maxExtraMinutes }}" value="10" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Alasan (min. 5 karakter)</label>
                <input type="text" name="reason" required minlength="5" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="closeAllModals()" class="px-4 py-2 rounded-xl bg-slate-100 text-xs font-bold cursor-pointer">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold cursor-pointer">Tambah Waktu</button>
            </div>
        </form>
    </div>

    <!-- Bulk Extend Time Modal -->
    <div id="bulk-extend-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
        <form action="{{ route('admin.monitoring.bulk-extend-time') }}" method="POST" class="bg-white rounded-3xl max-w-md w-full p-6 space-y-4">
            @csrf
            <h3 class="text-base font-bold text-[#041E4E]">Tambah Waktu Massal</h3>
            <p class="text-xs text-slate-600">Hanya memengaruhi peserta yang berstatus <strong>Sedang Mengerjakan</strong> pada ujian terpilih (terdeteksi saat ini: <strong>{{ $summary['in_progress'] }}</strong> peserta sesuai filter).</p>
            <div>
                <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Ujian</label>
                <select name="exam_id" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
                    @foreach ($exams as $exam)
                        <option value="{{ $exam->id }}" {{ request('exam_id') == $exam->id ? 'selected' : '' }}>{{ $exam->title }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <input type="text" name="asal_sekolah" value="{{ request('asal_sekolah') }}" placeholder="Filter sekolah (opsional)" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
                <input type="text" name="kabupaten_kota" value="{{ request('kabupaten_kota') }}" placeholder="Filter kab/kota (opsional)" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Tambahan Menit (1–{{ $maxExtraMinutes }})</label>
                <input type="number" name="minutes" min="1" max="{{ $maxExtraMinutes }}" value="10" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Alasan (min. 5 karakter)</label>
                <input type="text" name="reason" required minlength="5" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs">
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="closeAllModals()" class="px-4 py-2 rounded-xl bg-slate-100 text-xs font-bold cursor-pointer">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-bold cursor-pointer">Terapkan Massal</button>
            </div>
        </form>
    </div>
@endif

<script>
(() => {
    const isAdmin = @json($isAdmin);
    const dataUrl = @json(route('admin.monitoring.data', request()->query()));
    const detailBaseUrl = @json(url('/admin/monitoring/participants'));
    const resetBaseUrl = @json(url('/admin/participants'));
    const sessionBaseUrl = @json(url('/admin/sessions'));
    const basePollMs = {{ $pollIntervalSeconds }} * 1000;
    let currentBackoffMs = basePollMs;
    let modalOpen = false;
    let timerId = null;

    function esc(str) {
        const d = document.createElement('div');
        d.textContent = str ?? '';
        return d.innerHTML;
    }

    window.closeAllModals = function () {
        ['detail-modal', 'reset-modal', 'force-modal', 'extend-modal', 'bulk-extend-modal'].forEach((id) => {
            document.getElementById(id)?.classList.add('hidden');
        });
        modalOpen = false;
    };

    window.openDetailModal = async function (participantId) {
        modalOpen = true;
        const modal = document.getElementById('detail-modal');
        const body = document.getElementById('detail-body');
        body.textContent = 'Memuat detail...';
        modal.classList.remove('hidden');

        try {
            const res = await fetch(`${detailBaseUrl}/${participantId}`, { headers: { 'Accept': 'application/json' } });
            const json = await res.json();
            const p = json.participant;
            const sessHtml = (json.sessions || []).map((s) =>
                `<div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="font-bold text-[#041E4E]">${esc(s.exam_title)}</div>
                    <div>Status: <strong>${esc(s.status)}</strong> | Koneksi: <strong>${esc(s.connection)}</strong></div>
                    <div>Progres: ${s.answers_count} / ${s.total_questions} | Sisa: ${esc(s.remaining_formatted)} (+${s.extra_minutes}m)</div>
                    <div>Mulai: ${esc(s.started_at_wib || '-')} | Batas efektif: ${esc(s.effective_end_wib || '-')}</div>
                </div>`
            ).join('') || '<div class="text-slate-400">Belum ada sesi ujian.</div>';

            const logHtml = (json.audit_logs || []).map((l) =>
                `<div class="p-2 rounded-lg bg-amber-50 border border-amber-200">
                    <strong>${esc(l.action)}</strong> oleh ${esc(l.user_name || '-')} (${esc(l.created_at_wib)})
                    ${l.reason ? `<div>Alasan: ${esc(l.reason)}</div>` : ''}
                </div>`
            ).join('') || '<div class="text-slate-400">Belum ada riwayat aksi admin.</div>';

            body.innerHTML = `
                <div class="p-3 rounded-xl bg-sky-50 border border-sky-200">
                    <div class="font-bold text-sm text-[#041E4E]">${esc(p.name)} (${esc(p.username)})</div>
                    <div>${esc(p.jenjang)} &middot; ${esc(p.bidang_lomba)} | ${esc(p.asal_sekolah)} (${esc(p.kabupaten_kota)})</div>
                </div>
                <div class="font-bold text-[#041E4E]">Sesi Ujian</div>${sessHtml}
                <div class="font-bold text-[#041E4E]">Riwayat Aksi Admin</div>${logHtml}
            `;
        } catch {
            body.textContent = 'Gagal memuat detail peserta.';
        }
    };

    @if ($isAdmin)
    window.openResetModal = function (row) {
        modalOpen = true;
        document.getElementById('reset-form').action = `${resetBaseUrl}/${row.participant_id}/reset-session`;
        document.getElementById('reset-desc').textContent = `Reset sesi login untuk ${row.name} (${row.username}) pada ujian ${row.exam_title || '-'}.`;
        document.getElementById('reset-modal').classList.remove('hidden');
    };

    window.openForceFinishModal = function (row) {
        modalOpen = true;
        document.getElementById('force-form').action = `${sessionBaseUrl}/${row.session_id}/force-finish`;
        document.getElementById('force-desc').textContent = `Force finish ujian untuk ${row.name} (${row.username}). Ketik username "${row.username}" untuk mengonfirmasi.`;
        document.getElementById('force-modal').classList.remove('hidden');
    };

    window.openExtendModal = function (row) {
        modalOpen = true;
        document.getElementById('extend-form').action = `${sessionBaseUrl}/${row.session_id}/extend-time`;
        document.getElementById('extend-desc').textContent = `Tambah waktu untuk ${row.name} (${row.username}).`;
        document.getElementById('extend-modal').classList.remove('hidden');
    };

    window.openBulkExtendModal = function () {
        modalOpen = true;
        document.getElementById('bulk-extend-modal').classList.remove('hidden');
    };
    @endif

    function renderRows(rows) {
        const tbody = document.getElementById('monitoring-tbody');
        if (!tbody) return;
        if (!rows || rows.length === 0) {
            tbody.innerHTML = `<tr><td colspan="${isAdmin ? 8 : 7}" class="px-5 py-10 text-center text-slate-500">Tidak ada peserta yang cocok dengan filter.</td></tr>`;
            return;
        }
        tbody.innerHTML = rows.map((r) => {
            const connBadge = r.connection === 'online'
                ? '<span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 font-semibold">Online</span>'
                : r.connection === 'unstable'
                    ? '<span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-semibold">Tidak Stabil</span>'
                    : r.connection === 'offline'
                        ? '<span class="px-2.5 py-1 rounded-full bg-rose-100 text-rose-800 font-semibold">Offline</span>'
                        : r.connection === 'locked'
                            ? '<span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-900 font-semibold">Sesi Terkunci</span>'
                            : '<span class="text-slate-400">-</span>';
            const statusCls = r.session_status === 'in_progress'
                ? 'bg-sky-100 text-[#0077E6]'
                : (r.session_status === 'not_started' ? 'bg-slate-100 text-slate-600' : 'bg-emerald-100 text-emerald-800');
            @if ($isAdmin)
            const payload = JSON.stringify(r).replace(/'/g, '&#39;');
            const adminBtns = `<td class="px-4 py-3 text-right whitespace-nowrap space-x-1" onclick="event.stopPropagation()">
                ${(r.has_lock || r.session_status === 'in_progress') ? `<button type="button" onclick='openResetModal(${payload})' class="px-2.5 py-1 rounded-lg bg-amber-100 text-amber-900 text-xs font-bold hover:bg-amber-200 cursor-pointer">Reset Sesi</button>` : ''}
                ${(r.session_id && r.session_status === 'in_progress') ? `<button type="button" onclick='openExtendModal(${payload})' class="px-2.5 py-1 rounded-lg bg-indigo-100 text-indigo-800 text-xs font-bold hover:bg-indigo-200 cursor-pointer">+Waktu</button><button type="button" onclick='openForceFinishModal(${payload})' class="px-2.5 py-1 rounded-lg bg-rose-100 text-rose-800 text-xs font-bold hover:bg-rose-200 cursor-pointer">Force Finish</button>` : ''}
            </td>`;
            @else
            const adminBtns = '';
            @endif
            return `<tr class="hover:bg-sky-50/50 cursor-pointer" onclick="openDetailModal(${r.participant_id})">
                <td class="px-4 py-3"><div class="font-bold text-[#041E4E]">${esc(r.name)}</div><div class="text-xs text-slate-500">${esc(r.username)} &middot; ${esc(r.jenjang)} ${esc(r.bidang_lomba)}</div></td>
                <td class="px-4 py-3 text-xs text-slate-600"><div>${esc(r.asal_sekolah)}</div><div class="text-slate-400">${esc(r.kabupaten_kota)}</div></td>
                <td class="px-4 py-3 text-xs"><div class="font-semibold text-slate-700">${esc(r.exam_title || '-')}</div><span class="inline-block mt-0.5 px-2 py-0.5 rounded-full font-bold ${statusCls}">${esc(r.status_label)}</span></td>
                <td class="px-4 py-3 text-center text-xs">${connBadge}</td>
                <td class="px-4 py-3 text-center text-xs font-bold text-[#041E4E] tabular-nums">${esc(r.progress_label)}</td>
                <td class="px-4 py-3 text-center text-xs font-bold tabular-nums">${esc(r.remaining_formatted)}${r.extra_minutes > 0 ? ` <span class="text-[10px] text-indigo-600">(+${r.extra_minutes}m)</span>` : ''}</td>
                <td class="px-4 py-3 text-xs text-slate-600"><div>${esc(r.last_seen_human)}</div><div class="text-[10px] text-slate-400">Mulai: ${esc(r.started_at_wib)}</div></td>
                ${adminBtns}
            </tr>`;
        }).join('');
    }

    function renderSummary(s) {
        document.getElementById('sum-total').textContent = s.total;
        document.getElementById('sum-not-started').textContent = s.not_started;
        document.getElementById('sum-in-progress').textContent = s.in_progress;
        document.getElementById('sum-finished').textContent = s.finished;
        document.getElementById('sum-online').textContent = s.online;
        document.getElementById('sum-offline').textContent = s.offline;
        document.getElementById('sum-locked').textContent = s.locked;
    }

    async function poll() {
        if (document.visibilityState !== 'visible' || modalOpen) {
            scheduleNext(basePollMs);
            return;
        }
        try {
            const res = await fetch(dataUrl, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const json = await res.json();
            renderSummary(json.summary);
            renderRows(json.rows);
            document.getElementById('monitoring-updated-at').textContent = `Diperbarui ${json.server_time_wib} WIB`;
            currentBackoffMs = basePollMs;
        } catch {
            currentBackoffMs = Math.min(currentBackoffMs * 2, 120000);
        }
        scheduleNext(currentBackoffMs);
    }

    function scheduleNext(ms) {
        clearTimeout(timerId);
        timerId = setTimeout(poll, ms);
    }

    scheduleNext(basePollMs);
})();
</script>
@endsection
