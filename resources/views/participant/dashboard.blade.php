@extends('layouts.participant')

@section('title', 'Pra-Ujian — Portal Ujian OSIA')

@section('content')
<div id="osia-server-now" data-server-now-ms="{{ $serverNowMs }}" class="hidden"></div>

<!-- Profil Peserta (Hostinger-inspired Luminous Hero Banner) -->
<section class="osia-luminous-hero text-white rounded-3xl p-6 sm:p-8 mb-7 relative overflow-hidden shadow-xl shadow-[#020D26]/20 border border-white/10">
    <div class="pointer-events-none absolute -top-20 right-0 w-72 h-72 rounded-full bg-[#0095F6]/25 blur-[90px]"></div>
    <div class="pointer-events-none absolute -bottom-16 left-1/3 w-64 h-64 rounded-full bg-[#F26B9E]/20 blur-[90px]"></div>
    <div class="pointer-events-none absolute top-0 right-0 w-44 h-44 bauhaus-dots opacity-40"></div>
    <div class="relative flex flex-col sm:flex-row sm:items-center justify-between gap-5">
        <div class="flex items-start gap-4">
            <div class="w-13 h-13 sm:w-16 sm:h-16 rounded-2xl bg-white/12 border border-white/25 backdrop-blur text-white font-extrabold text-xl flex items-center justify-center shrink-0 shadow-lg">
                {{ mb_strtoupper(mb_substr($participant->name, 0, 1)) }}
            </div>
            <div>
                <div class="osia-pill-glow inline-flex items-center gap-1.5 rounded-full px-3 py-0.5 text-[11px] font-bold uppercase tracking-wide mb-2">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#F26B9E]"></span>
                    {{ $participant->jenjang }} &middot; {{ $participant->bidang_lomba }}
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-white leading-tight tracking-tight">{{ $participant->name }}</h1>
                <p class="text-sm text-sky-100/85 mt-1">{{ $participant->asal_sekolah }} &middot; {{ $participant->kabupaten_kota }}</p>
                <p class="text-xs text-[#FACC15]/95 font-medium mt-2">Bersama Osi, raih prestasi setinggi-tingginya!</p>
            </div>
        </div>
        <div class="grid grid-cols-2 sm:flex sm:flex-col gap-2.5 sm:items-stretch text-xs">
            <div class="rounded-2xl bg-white/10 backdrop-blur border border-white/15 px-4 py-2.5">
                <span class="text-sky-200/80 block text-[11px]">Username</span>
                <span class="font-bold text-white tracking-wide">{{ $participant->username }}</span>
            </div>
            <div class="rounded-2xl bg-white/10 backdrop-blur border border-white/15 px-4 py-2.5">
                <span class="text-sky-200/80 block text-[11px]">Kode Pendaftaran</span>
                <span class="font-bold text-white tracking-wide">{{ $participant->registration_code }}</span>
            </div>
        </div>
    </div>
</section>

<!-- Daftar Ujian -->
<section class="space-y-5">
    <div class="flex items-center justify-between">
        <h2 class="text-lg font-bold text-[#041E4E]">Jadwal Ujian Anda</h2>
        <span class="text-xs font-medium text-slate-500">{{ $exams->count() }} ujian tersedia</span>
    </div>

    @forelse ($exams as $exam)
        @php
            $session = $sessionsByExamId->get($exam->id);
            $now = now();
            $isBefore = $now->lt($exam->start_at);
            $isAfter = $now->gt($exam->end_at);
            $isOpen = $now->between($exam->start_at, $exam->end_at);
            $hasFinished = $session && !$session->isInProgress();
            $isInProgress = $session && $session->isInProgress() && !$session->isExpired();
            $isSessionExpired = $session && $session->isInProgress() && $session->isExpired();
        @endphp

        <article class="glass-card rounded-3xl p-5 sm:p-7">
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 pb-5 border-b border-slate-200/70">
                <div class="space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($hasFinished || $isSessionExpired)
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">Sudah Dikerjakan</span>
                        @elseif ($isInProgress)
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-sky-100 text-[#0077E6]">Sedang Berlangsung</span>
                        @elseif ($isOpen)
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">Jadwal Dibuka</span>
                        @elseif ($isBefore)
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-100 text-amber-800">Menunggu Mulai</span>
                        @else
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-200 text-slate-600">Jadwal Berakhir</span>
                        @endif
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700">{{ $exam->duration_minutes }} Menit</span>
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700">{{ $exam->questions_count }} Soal</span>
                    </div>
                    <h3 class="text-lg sm:text-xl font-bold text-[#041E4E]">{{ $exam->title }}</h3>
                    @if ($exam->description)
                        <p class="text-sm text-slate-600">{{ $exam->description }}</p>
                    @endif
                </div>

                <div class="shrink-0 text-xs sm:text-right space-y-1 bg-white/70 rounded-2xl border border-slate-200/80 p-3.5 min-w-[210px]">
                    <div class="text-slate-500">Mulai</div>
                    <div class="font-bold text-[#041E4E]">{{ $exam->start_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</div>
                    <div class="text-slate-500 pt-1">Selesai</div>
                    <div class="font-bold text-[#041E4E]">{{ $exam->end_at->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</div>
                </div>
            </div>

            <!-- Tata Tertib -->
            <div class="py-4">
                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Tata Tertib Ujian</h4>
                <div class="text-sm text-slate-700 leading-relaxed whitespace-pre-line bg-slate-50/80 rounded-2xl border border-slate-200/60 p-4">{{ $exam->instructions ?: "1. Kerjakan soal dengan jujur dan mandiri.\n2. Jawaban akan tersimpan otomatis selama ujian berlangsung.\n3. Pastikan koneksi internet stabil dan jangan menutup halaman ujian.\n4. Waktu ujian dihitung berdasarkan waktu server. Ujian akan terkumpul otomatis saat waktu habis." }}</div>
            </div>

            <!-- Bobot Skor & Tombol Aksi -->
            <div class="pt-2 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex flex-wrap gap-2 text-xs">
                    <span class="px-3 py-1.5 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 font-semibold">Benar: +{{ $exam->score_correct }}</span>
                    <span class="px-3 py-1.5 rounded-xl bg-rose-50 text-rose-700 border border-rose-200 font-semibold">Salah: {{ $exam->score_wrong }}</span>
                    <span class="px-3 py-1.5 rounded-xl bg-slate-50 text-slate-600 border border-slate-200 font-semibold">Tidak Diisi: {{ $exam->score_empty }}</span>
                </div>

                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                    @if ($isBefore && !$session)
                        <div class="text-center sm:text-right">
                            <div class="text-[11px] uppercase tracking-wider text-slate-500 font-semibold">Hitung Mundur</div>
                            <div class="text-base font-bold text-[#041E4E] tabular-nums"
                                 data-countdown-target="{{ $exam->start_at->getTimestampMs() }}"
                                 data-enable-btn="start-btn-{{ $exam->id }}">--:--:--</div>
                        </div>
                        <form action="{{ route('participant.exams.start', $exam) }}" method="POST">
                            @csrf
                            <button id="start-btn-{{ $exam->id }}" type="submit" disabled class="btn-osia-primary w-full sm:w-auto px-6 py-3 rounded-2xl text-sm font-bold">
                                Mulai Ujian
                            </button>
                        </form>
                    @elseif ($hasFinished || $isSessionExpired)
                        <a href="{{ route('participant.exams.result', $session) }}" class="btn-osia-navy text-center px-6 py-3 rounded-2xl text-sm font-bold">
                            Lihat Bukti Selesai
                        </a>
                    @elseif ($isInProgress)
                        <a href="{{ route('participant.exams.show', $session) }}" class="btn-osia-primary text-center px-6 py-3 rounded-2xl text-sm font-bold">
                            Lanjutkan Ujian
                        </a>
                    @elseif ($isOpen)
                        <form action="{{ route('participant.exams.start', $exam) }}" method="POST">
                            @csrf
                            <button type="submit" class="btn-osia-primary w-full sm:w-auto px-6 py-3 rounded-2xl text-sm font-bold cursor-pointer">
                                Mulai Ujian
                            </button>
                        </form>
                    @else
                        <button type="button" disabled class="btn-osia-primary w-full sm:w-auto px-6 py-3 rounded-2xl text-sm font-bold">
                            Jadwal Telah Ditutup
                        </button>
                    @endif
                </div>
            </div>
        </article>
    @empty
        <div class="glass-card rounded-3xl p-10 text-center">
            <div class="text-base font-bold text-[#041E4E]">Belum ada ujian aktif untuk kategori Anda</div>
            <p class="text-sm text-slate-500 mt-1">
                Event: <strong>{{ $participant->event_slug }}</strong> &middot;
                {{ $participant->jenjang }} &middot; {{ $participant->bidang_lomba }}
            </p>
        </div>
    @endforelse
</section>
@endsection
