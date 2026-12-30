@extends('layouts.admin')

@section('title', 'Pratinjau Soal — ' . $exam->title)
@section('header', 'Pratinjau Seperti Peserta: ' . $exam->title)

@section('content')
<div class="mb-5 flex flex-wrap items-center justify-between gap-3">
    <a href="{{ route('admin.exams.questions.index', $exam) }}" class="text-xs font-semibold text-[#0077E6] hover:underline">&larr; Kembali ke Bank Soal</a>

    <div class="flex items-center gap-2">
        @if ($showKey)
            <a href="{{ route('admin.exams.questions.preview', array_filter(['exam' => $exam, 'question_id' => request('question_id')])) }}"
               class="px-4 py-2 rounded-xl bg-slate-200 text-slate-800 text-xs font-bold">
                Sembunyikan Kunci
            </a>
        @else
            <a href="{{ route('admin.exams.questions.preview', array_filter(['exam' => $exam, 'question_id' => request('question_id'), 'show_key' => 1])) }}"
               class="px-4 py-2 rounded-xl bg-amber-100 text-amber-900 border border-amber-300 text-xs font-bold">
                Tampilkan Kunci (Khusus Admin)
            </a>
        @endif
    </div>
</div>

<div class="space-y-5 max-w-4xl">
    @forelse ($questions as $index => $question)
        <article class="glass-card rounded-3xl p-6 sm:p-8">
            <div class="flex items-center justify-between pb-4 mb-5 border-b border-slate-200/70">
                <span class="px-3 py-1 rounded-xl osia-hero-navy text-white text-xs font-bold">Soal #{{ $question->order_number }}</span>
                <span class="text-xs text-slate-400">Mode Pratinjau (Tanpa Attempt)</span>
            </div>

            @if ($question->image_path)
                <img src="{{ route('media.show', ['path' => $question->image_path]) }}" alt="Gambar soal" class="mb-5 max-h-80 rounded-2xl border border-slate-200 bg-white object-contain">
            @endif

            <div class="text-slate-900 text-base sm:text-lg leading-relaxed whitespace-pre-line mb-6">{{ $question->question_text }}</div>

            <div class="space-y-3">
                @foreach ($question->options as $opt)
                    @php($highlight = $showKey && $opt->is_correct)
                    <div class="w-full text-left rounded-2xl border p-3.5 sm:p-4 flex items-start gap-3.5 {{ $highlight ? 'bg-emerald-50 border-emerald-400' : 'bg-white border-slate-200' }}">
                        <span class="w-9 h-9 rounded-xl shrink-0 font-bold text-sm flex items-center justify-center {{ $highlight ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-[#041E4E]' }}">
                            {{ $opt->label }}
                        </span>
                        <div class="flex-1 min-w-0 pt-1">
                            <div class="text-slate-800 text-sm sm:text-base leading-relaxed whitespace-pre-line">{{ $opt->option_text }}</div>
                            @if ($opt->image_path)
                                <img src="{{ route('media.show', ['path' => $opt->image_path]) }}" alt="Opsi {{ $opt->label }}" class="mt-3 max-h-56 rounded-xl border border-slate-200 bg-white">
                            @endif
                            @if ($highlight)
                                <span class="inline-block mt-1 text-[11px] font-bold uppercase text-emerald-700">Kunci Jawaban</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </article>
    @empty
        <div class="glass-card rounded-3xl p-10 text-center text-slate-500">
            Tidak ada soal untuk dipratinjau.
        </div>
    @endforelse
</div>
@endsection
