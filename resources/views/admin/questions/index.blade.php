@extends('layouts.admin')

@section('title', 'Bank Soal — ' . $exam->title)
@section('header', 'Bank Soal: ' . $exam->title)

@section('content')
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
    <div class="text-sm text-slate-600">
        <a href="{{ route('admin.exams.index') }}" class="text-[#0077E6] font-semibold hover:underline">&larr; Semua Ujian</a>
        <span class="mx-2 text-slate-300">|</span>
        Total <strong>{{ $questions->count() }}</strong> soal &middot; Bobot: +{{ $exam->score_correct }} / {{ $exam->score_wrong }} / {{ $exam->score_empty }}
    </div>

    <div class="flex items-center gap-2">
        <form action="{{ route('admin.exams.warm-cache', $exam) }}" method="POST">
            @csrf
            <button type="submit" class="px-4 py-2.5 rounded-xl bg-white border border-slate-200 text-[#041E4E] text-xs font-bold hover:bg-slate-50 cursor-pointer">
                Refresh Cache Redis
            </button>
        </form>
        <a href="{{ route('admin.exams.questions.import', $exam) }}" class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
            Import Docs / PDF
        </a>
        <a href="{{ route('admin.exams.questions.create', $exam) }}" class="btn-osia-primary px-5 py-2.5 rounded-xl text-xs font-bold">
            + Tambah Soal
        </a>
    </div>
</div>

<div class="space-y-4">
    @forelse ($questions as $question)
        <article class="glass-card rounded-3xl p-5 sm:p-6">
            <div class="flex items-start justify-between gap-4 pb-3 border-b border-slate-200/70">
                <span class="px-3 py-1 rounded-xl osia-hero-navy text-white text-xs font-bold">No. {{ $question->order_number }}</span>
                <div class="flex items-center gap-2 text-xs font-semibold">
                    <a href="{{ route('admin.exams.questions.edit', [$exam, $question]) }}" class="px-3 py-1 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200">Edit</a>
                    <form action="{{ route('admin.exams.questions.destroy', [$exam, $question]) }}" method="POST" onsubmit="return confirm('Hapus soal ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="px-3 py-1 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 cursor-pointer">Hapus</button>
                    </form>
                </div>
            </div>

            @if ($question->image_path)
                <img src="{{ route('media.show', ['path' => $question->image_path]) }}" alt="Gambar soal" class="mt-4 max-h-64 rounded-xl border border-slate-200 bg-white">
            @endif

            <div class="mt-3 text-sm sm:text-base text-slate-900 whitespace-pre-line">{{ $question->question_text }}</div>

            <div class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                @foreach ($question->options as $opt)
                    <div class="rounded-xl border px-3.5 py-2.5 text-sm flex items-start gap-2.5 {{ $opt->is_correct ? 'bg-emerald-50 border-emerald-300 text-emerald-950' : 'bg-white border-slate-200 text-slate-700' }}">
                        <span class="font-bold shrink-0">{{ $opt->label }}.</span>
                        <div class="min-w-0">
                            <div class="whitespace-pre-line">{{ $opt->option_text }}</div>
                            @if ($opt->image_path)
                                <img src="{{ route('media.show', ['path' => $opt->image_path]) }}" alt="Opsi {{ $opt->label }}" class="mt-2 max-h-28 rounded-lg border border-slate-200">
                            @endif
                            @if ($opt->is_correct)
                                <span class="inline-block mt-1 text-[10px] font-bold uppercase text-emerald-700">Kunci Jawaban</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </article>
    @empty
        <div class="glass-card rounded-3xl p-10 text-center text-slate-500">
            Belum ada soal pada ujian ini. Klik <strong>+ Tambah Soal</strong> untuk mulai mengisi bank soal.
        </div>
    @endforelse
</div>
@endsection
