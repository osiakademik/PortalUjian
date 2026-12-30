@extends('layouts.admin')

@section('title', 'Koreksi Kunci & Anulir — ' . $exam->title)
@section('header', 'Koreksi Kunci & Anulir Soal: ' . $exam->title)

@section('content')
<div class="mb-4 flex items-center justify-between">
    <a href="{{ route('admin.exams.index') }}" class="text-xs font-semibold text-[#0077E6] hover:underline">&larr; Kembali ke Daftar Ujian</a>
    @if ($recalcStatus)
        <span class="px-3 py-1 rounded-full text-xs font-bold {{ ($recalcStatus['status'] ?? '') === 'completed' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
            Status Hitung Ulang: {{ strtoupper($recalcStatus['status'] ?? '') }}
            @if (isset($recalcStatus['recalculated_count']))
                ({{ $recalcStatus['recalculated_count'] }} peserta)
            @endif
        </span>
    @endif
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    <div class="lg:col-span-5 glass-card rounded-3xl p-5">
        <h2 class="text-sm font-bold text-[#041E4E] mb-3">1. Pilih Soal &amp; Simulasi Dampak</h2>
        <form method="GET" class="space-y-3">
            <div>
                <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Soal</label>
                <select name="question_id" onchange="this.form.submit()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                    <option value="">-- Pilih Soal --</option>
                    @foreach ($questions as $q)
                        <option value="{{ $q->id }}" {{ $selectedQuestion?->id === $q->id ? 'selected' : '' }}>
                            No. {{ $q->order_number }} — {{ \Illuminate\Support\Str::limit(strip_tags($q->question_text), 60) }}
                            @if ($q->annulment_mode) [DIANULIR: {{ $q->annulment_mode }}] @endif
                        </option>
                    @endforeach
                </select>
            </div>

            @if ($selectedQuestion)
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Simulasi Kunci Baru (Opsional)</label>
                    <select name="new_option_id" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                        <option value="">-- Pilih Opsi --</option>
                        @foreach ($selectedQuestion->options as $opt)
                            <option value="{{ $opt->id }}" {{ request('new_option_id') == $opt->id ? 'selected' : '' }}>
                                {{ $opt->label }}. {{ \Illuminate\Support\Str::limit($opt->option_text, 40) }} {{ $opt->is_correct ? '(Kunci Saat Ini)' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Atau Simulasi Anulir</label>
                    <select name="annulment_mode" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                        <option value="">-- Tidak Dianulir --</option>
                        <option value="all_correct" {{ request('annulment_mode') === 'all_correct' ? 'selected' : '' }}>Semua Peserta Benar</option>
                        <option value="exclude" {{ request('annulment_mode') === 'exclude' ? 'selected' : '' }}>Keluarkan Soal dari Perhitungan</option>
                    </select>
                </div>

                <button type="submit" class="btn-osia-navy w-full py-2.5 rounded-xl text-xs font-bold cursor-pointer">
                    Hitung Simulasi Dampak
                </button>
            @endif
        </form>

        @if ($impact)
            <div class="mt-4 rounded-2xl bg-sky-50 border border-sky-200 p-4 text-xs space-y-1">
                <div class="font-bold text-[#041E4E]">Pratinjau Dampak:</div>
                <div>Total peserta sudah submit: <strong>{{ $impact['total_submitted'] }}</strong></div>
                <div>Peserta terpengaruh: <strong>{{ $impact['affected_count'] }}</strong></div>
                <div class="text-emerald-700">Bertambah benar: <strong>+{{ $impact['gain_correct'] }}</strong></div>
                <div class="text-rose-700">Berkurang benar: <strong>-{{ $impact['lose_correct'] }}</strong></div>
            </div>
        @endif
    </div>

    <div class="lg:col-span-7 space-y-5">
        @if ($selectedQuestion)
            <div class="glass-card rounded-3xl p-6">
                <h2 class="text-sm font-bold text-[#041E4E] mb-3">2A. Koreksi Kunci Jawaban (Soal #{{ $selectedQuestion->order_number }})</h2>
                <form action="{{ route('admin.exams.corrections.key', $exam) }}" method="POST" class="space-y-3">
                    @csrf
                    <input type="hidden" name="question_id" value="{{ $selectedQuestion->id }}">
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Pilih Kunci Jawaban Baru</label>
                        <select name="correct_option_id" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                            @foreach ($selectedQuestion->options as $opt)
                                <option value="{{ $opt->id }}" {{ $opt->is_correct ? 'selected' : '' }}>
                                    {{ $opt->label }}. {{ $opt->option_text }} {{ $opt->is_correct ? '(Saat ini)' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Alasan Koreksi Kunci (Wajib)</label>
                        <input type="text" name="reason" required placeholder="Contoh: Revisi kunci resmi dari tim pembuat soal"
                               class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                    </div>
                    <button type="submit" class="btn-osia-primary px-5 py-2.5 rounded-xl text-xs font-bold cursor-pointer">
                        Terapkan Koreksi &amp; Hitung Ulang Nilai
                    </button>
                </form>
            </div>

            <div class="glass-card rounded-3xl p-6">
                <h2 class="text-sm font-bold text-[#041E4E] mb-3">2B. Anulir Soal Bermasalah</h2>
                <form action="{{ route('admin.exams.corrections.annul', $exam) }}" method="POST" class="space-y-3">
                    @csrf
                    <input type="hidden" name="question_id" value="{{ $selectedQuestion->id }}">
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Mode Anulir</label>
                        <select name="annulment_mode" required class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                            <option value="all_correct">Semua peserta dianggap benar</option>
                            <option value="exclude">Keluarkan soal dari perhitungan nilai</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-600 mb-1">Alasan Anulir (Wajib)</label>
                        <input type="text" name="reason" required placeholder="Contoh: Soal tidak memiliki jawaban yang tepat"
                               class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                    </div>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer">
                        Anulir Soal &amp; Hitung Ulang Nilai
                    </button>
                </form>
            </div>
        @else
            <div class="glass-card rounded-3xl p-8 text-center text-sm text-slate-500">
                Pilih soal di sebelah kiri untuk melihat dampak dan melakukan koreksi kunci atau anulir soal.
            </div>
        @endif
    </div>
</div>
@endsection
