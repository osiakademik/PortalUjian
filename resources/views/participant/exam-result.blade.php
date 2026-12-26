@extends('layouts.participant')

@section('title', 'Bukti Selesai Ujian — Portal Ujian OSIA')

@section('content')
<div class="max-w-xl mx-auto">
    <div class="glass-card rounded-3xl p-6 sm:p-8 text-center">
        <div class="w-16 h-16 rounded-2xl bg-[#FACC15]/20 border border-[#FACC15]/50 text-[#041E4E] flex items-center justify-center mx-auto mb-4 shadow-sm">
            <svg class="w-9 h-9 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
            </svg>
        </div>

        <h1 class="text-2xl font-bold text-[#041E4E]">Ujian Telah Diselesaikan</h1>
        <p class="text-sm text-slate-500 mt-1">Jawaban Anda telah tersimpan secara aman di server OSIA.</p>

        <div class="mt-6 rounded-2xl bg-slate-50/90 border border-slate-200/80 p-4 text-left space-y-2.5 text-sm">
            <div class="flex justify-between gap-2">
                <span class="text-slate-500">Nama Peserta</span>
                <span class="font-semibold text-[#041E4E] text-right">{{ $participant->name }}</span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-slate-500">Ujian</span>
                <span class="font-semibold text-[#041E4E] text-right">{{ $exam->title }}</span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-slate-500">Status</span>
                <span class="font-semibold text-emerald-700">
                    @switch($session->status)
                        @case('auto_submitted') Dikumpulkan Otomatis (Waktu Habis) @break
                        @case('force_finished') Diselesaikan Panitia @break
                        @default Terkumpul @break
                    @endswitch
                </span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-slate-500">Waktu Submit</span>
                <span class="font-semibold text-[#041E4E]">{{ $session->submitted_at?->timezone('Asia/Jakarta')->format('d M Y, H:i:s') }} WIB</span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-slate-500">Jumlah Soal Terjawab</span>
                <span class="font-semibold text-[#041E4E]">{{ $answeredCount }} / {{ $totalQuestions }}</span>
            </div>
        </div>

        @if ($exam->show_score)
            <div class="mt-6 rounded-3xl osia-luminous-hero text-white p-6 shadow-xl shadow-[#020D26]/20 border border-white/10">
                <div class="text-xs uppercase tracking-wider text-[#FACC15] font-bold">Nilai Akhir</div>
                <div class="text-4xl font-extrabold mt-1 tabular-nums">{{ number_format((float) $session->score, 2) }}</div>
                <div class="grid grid-cols-3 gap-2 mt-4 text-xs">
                    <div class="rounded-xl bg-white/10 p-2.5">
                        <div class="font-bold text-emerald-300 text-base">{{ $session->correct_count }}</div>
                        <div class="text-sky-100/80">Benar</div>
                    </div>
                    <div class="rounded-xl bg-white/10 p-2.5">
                        <div class="font-bold text-rose-300 text-base">{{ $session->wrong_count }}</div>
                        <div class="text-sky-100/80">Salah</div>
                    </div>
                    <div class="rounded-xl bg-white/10 p-2.5">
                        <div class="font-bold text-slate-200 text-base">{{ $session->empty_count }}</div>
                        <div class="text-sky-100/80">Kosong</div>
                    </div>
                </div>
            </div>
        @else
            <div class="mt-5 rounded-2xl bg-sky-50 border border-sky-200 px-4 py-3 text-xs text-sky-900">
                Pengumuman nilai akan diinformasikan oleh panitia setelah seluruh gelombang ujian selesai.
            </div>
        @endif

        <a href="{{ route('participant.dashboard') }}" class="mt-6 inline-block w-full py-3.5 rounded-2xl btn-osia-primary text-sm font-bold">
            Kembali ke Dashboard
        </a>
    </div>
</div>
@endsection
