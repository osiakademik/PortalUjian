@extends('layouts.admin')

@section('title', 'Monitoring Peserta — Admin OSIA')
@section('header', 'Monitoring Peserta & Kontrol Sesi')

@section('content')
@php
    $isAdmin = auth('web')->user()?->isAdmin() ?? false;
@endphp

@if (!$isAdmin)
    <div class="mb-5 rounded-2xl border border-sky-200 bg-sky-50/90 px-4 py-3 text-xs sm:text-sm text-[#041E4E]">
        <strong>Mode Panitia (Read-Only):</strong> Anda dapat memantau jalannya ujian dan melihat rekap hasil untuk pengumuman akhir acara.
    </div>
@endif

<div class="glass-card rounded-3xl p-5 mb-5">
    <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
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

        <button type="submit" class="btn-osia-navy rounded-xl px-4 py-2 text-xs font-bold cursor-pointer">Terapkan</button>
    </form>
</div>

<div class="glass-card rounded-3xl overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead>
                <tr class="text-xs uppercase text-slate-500 bg-slate-50/70 border-b border-slate-200">
                    <th class="px-5 py-3.5">Peserta</th>
                    <th class="px-4 py-3.5">Kategori</th>
                    <th class="px-4 py-3.5 text-center">Koneksi</th>
                    <th class="px-4 py-3.5">Status Ujian</th>
                    @if ($isAdmin)
                        <th class="px-5 py-3.5 text-right">Kontrol Admin</th>
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white/60">
                @forelse ($participants as $participant)
                    @php
                        $isOnline = $onlineMap[$participant->id] ?? false;
                        $hasLock = !empty($participant->active_session_id);
                    @endphp
                    <tr>
                        <td class="px-5 py-3.5">
                            <div class="font-bold text-[#041E4E]">{{ $participant->name }}</div>
                            <div class="text-xs text-slate-500">{{ $participant->username }} &middot; {{ $participant->asal_sekolah }}</div>
                        </td>
                        <td class="px-4 py-3.5 text-xs">
                            <span class="font-semibold text-[#041E4E]">{{ $participant->jenjang }}</span> &middot; {{ $participant->bidang_lomba }}
                            <div class="text-slate-400">{{ $participant->event_slug }}</div>
                        </td>
                        <td class="px-4 py-3.5 text-center text-xs">
                            @if ($isOnline)
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-800 font-semibold">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Online
                                </span>
                            @elseif ($hasLock)
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-semibold">
                                    Sesi Terkunci
                                </span>
                            @else
                                <span class="text-slate-400">Offline</span>
                            @endif
                        </td>
                        <td class="px-4 py-3.5 text-xs space-y-1">
                            @forelse ($participant->examSessions as $session)
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-semibold text-slate-700">{{ $session->exam?->title }}:</span>
                                    @if ($session->status === 'in_progress')
                                        <span class="px-2 py-0.5 rounded-full bg-sky-100 text-[#0077E6] font-bold">Mengerjakan ({{ $session->answers_count }} jwb)</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold">{{ $session->status }}</span>
                                    @endif
                                </div>
                            @empty
                                <span class="text-slate-400">Belum mulai ujian</span>
                            @endforelse
                        </td>
                        @if ($isAdmin)
                            <td class="px-5 py-3.5 text-right whitespace-nowrap space-x-1.5">
                                @if ($hasLock)
                                    <form action="{{ route('admin.participants.reset-session', $participant) }}" method="POST" class="inline" onsubmit="return confirm('Reset sesi login peserta ini? Perangkat lama akan otomatis keluar.')">
                                        @csrf
                                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-amber-100 text-amber-900 text-xs font-bold hover:bg-amber-200 cursor-pointer">
                                            Reset Sesi
                                        </button>
                                    </form>
                                @endif

                                @foreach ($participant->examSessions->where('status', 'in_progress') as $activeSession)
                                    <form action="{{ route('admin.sessions.force-finish', $activeSession) }}" method="POST" class="inline" onsubmit="return confirm('Force-finish sesi ujian peserta ini? Jawaban tersimpan akan langsung dinilai.')">
                                        @csrf
                                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-100 text-rose-800 text-xs font-bold hover:bg-rose-200 cursor-pointer">
                                            Force Finish
                                        </button>
                                    </form>
                                @endforeach
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $isAdmin ? 5 : 4 }}" class="px-5 py-10 text-center text-slate-500">Tidak ada peserta yang cocok dengan filter.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($participants->hasPages())
        <div class="px-5 py-4 border-t border-slate-200/70">
            {{ $participants->links() }}
        </div>
    @endif
</div>
@endsection
