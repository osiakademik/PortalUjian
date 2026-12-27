@extends('layouts.participant')

@section('title', 'Bukti Selesai Ujian — Portal Ujian OSIA')

@section('content')
<div class="max-w-xl mx-auto">
    <div class="glass-card rounded-3xl p-6 sm:p-8 text-center">
        <div class="w-16 h-16 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-600 flex items-center justify-center mx-auto mb-4 shadow-sm">
            <svg class="w-9 h-9 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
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
        </div>

        <div class="mt-5 rounded-2xl bg-sky-50 border border-sky-200 px-4 py-3 text-xs text-sky-900">
            Pengumuman nilai akan diinformasikan oleh panitia setelah seluruh gelombang ujian selesai.
        </div>

        <a href="{{ route('participant.dashboard') }}" class="mt-6 inline-block w-full py-3.5 rounded-2xl btn-osia-primary text-sm font-bold">
            Kembali ke Dashboard
        </a>
    </div>
</div>
@endsection
