@extends('layouts.admin')

@section('title', 'Detail Jawaban Peserta — Admin OSIA')
@section('header', 'Detail Jawaban Peserta')

@section('content')
<div class="mb-4 flex items-center justify-between print:hidden">
    <a href="{{ route('admin.results', ['exam_id' => $session->exam_id]) }}" class="text-xs font-semibold text-[#0077E6] hover:underline">&larr; Kembali ke Rekap Nilai</a>
    <button type="button" onclick="window.print()" class="px-4 py-2 rounded-xl bg-slate-800 text-white text-xs font-bold cursor-pointer">
        Cetak Halaman
    </button>
</div>

<div class="glass-card rounded-3xl p-6 mb-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-xs">
    <div>
        <div class="text-slate-500">Peserta</div>
        <div class="font-bold text-[#041E4E] text-sm">{{ $session->participant?->name }}</div>
        <div class="text-slate-500">{{ $session->participant?->username }} &middot; {{ $session->participant?->asal_sekolah }}</div>
    </div>
    <div>
        <div class="text-slate-500">Ujian</div>
        <div class="font-bold text-[#041E4E]">{{ $session->exam?->title }}</div>
        <div class="text-slate-500">Status: <strong>{{ $session->status }}</strong></div>
    </div>
    <div>
        <div class="text-slate-500">Skor &amp; Peringkat</div>
        <div class="font-extrabold text-[#041E4E] text-base">{{ number_format((float) $session->score, 2) }}</div>
        <div class="text-slate-600">
            B: <strong class="text-emerald-700">{{ $session->correct_count }}</strong> /
            S: <strong class="text-rose-700">{{ $session->wrong_count }}</strong> /
            K: <strong>{{ $session->empty_count }}</strong> &middot;
            Rank: <strong>{{ $session->final_rank ?? $rankInfo['rank'] ?? '-' }}</strong>
        </div>
    </div>
    <div>
        <div class="text-slate-500">Waktu</div>
        <div>Mulai: {{ $session->started_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB</div>
        <div>Submit: {{ $session->submitted_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB</div>
        <div>Durasi: {{ isset($rankInfo['duration_seconds']) ? \App\Services\RankingService::formatDuration($rankInfo['duration_seconds']) : '-' }} (Extra: +{{ intdiv((int) $session->extra_seconds, 60) }} mnt)</div>
    </div>
</div>

<div class="glass-card rounded-3xl overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead>
                <tr class="text-xs uppercase text-slate-500 bg-slate-50/70 border-b border-slate-200">
                    <th class="px-4 py-3 text-center">No</th>
                    <th class="px-4 py-3">Soal</th>
                    <th class="px-4 py-3">Jawaban Peserta</th>
                    <th class="px-4 py-3">Kunci Jawaban</th>
                    <th class="px-4 py-3 text-center">Hasil</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white/60 text-xs">
                @foreach ($session->exam->questions as $question)
                    @php
                        $ans = $answersByQuestion->get($question->id);
                        $pickedOpt = $ans && $ans->question_option_id ? $question->options->firstWhere('id', $ans->question_option_id) : null;
                        $correctOpt = $question->options->firstWhere('is_correct', true);
                        $statusText = 'Kosong';
                        $statusClass = 'bg-slate-100 text-slate-600';

                        if ($question->annulment_mode === 'all_correct') {
                            $statusText = 'Benar (Anulir)';
                            $statusClass = 'bg-amber-100 text-amber-800';
                        } elseif ($question->annulment_mode === 'exclude') {
                            $statusText = 'Dikeluarkan (Anulir)';
                            $statusClass = 'bg-amber-100 text-amber-800';
                        } elseif ($pickedOpt) {
                            if ($correctOpt && $pickedOpt->id === $correctOpt->id) {
                                $statusText = 'Benar';
                                $statusClass = 'bg-emerald-100 text-emerald-800';
                            } else {
                                $statusText = 'Salah';
                                $statusClass = 'bg-rose-100 text-rose-800';
                            }
                        }
                    @endphp
                    <tr>
                        <td class="px-4 py-3 text-center font-bold">{{ $question->order_number }}</td>
                        <td class="px-4 py-3 max-w-md">
                            {{ \Illuminate\Support\Str::limit(strip_tags($question->question_text), 120) }}
                            @if ($question->annulment_mode)
                                <span class="ml-1 px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">Teranulir</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $pickedOpt ? "{$pickedOpt->label}. {$pickedOpt->option_text}" : '-' }}</td>
                        <td class="px-4 py-3 font-semibold text-emerald-800">{{ $correctOpt ? "{$correctOpt->label}. {$correctOpt->option_text}" : '-' }}</td>
                        <td class="px-4 py-3 text-center">
                            <span class="px-2.5 py-1 rounded-full font-bold {{ $statusClass }}">{{ $statusText }}</span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
