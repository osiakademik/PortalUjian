@extends('layouts.admin')

@section('title', 'Bank Soal — ' . $exam->title)
@section('header', 'Bank Soal: ' . $exam->title)

@section('content')
@if ($isLocked)
    <div class="mb-5 rounded-2xl border border-amber-300 bg-amber-50 px-5 py-3 text-xs text-amber-950">
        <strong>Ujian Terkunci:</strong> Tambah, edit, hapus, urutkan, dan import soal dinonaktifkan. Gunakan
        <a href="{{ route('admin.exams.corrections.index', $exam) }}" class="font-bold underline">Koreksi Kunci &amp; Anulir</a> jika ada soal bermasalah.
    </div>
@endif

<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 mb-5">
    <div class="text-sm text-slate-600">
        <a href="{{ route('admin.exams.index') }}" class="text-[#0077E6] font-semibold hover:underline">&larr; Semua Ujian</a>
        <span class="mx-2 text-slate-300">|</span>
        Total <strong>{{ $questions->total() }}</strong> soal &middot; Bobot: +{{ $exam->score_correct }} / {{ $exam->score_wrong }} / {{ $exam->score_empty }}
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <form method="GET" class="flex items-center gap-1.5">
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari teks soal..."
                   class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <button type="submit" class="px-3 py-2 rounded-xl bg-slate-800 text-white text-xs font-semibold cursor-pointer">Cari</button>
        </form>

        <a href="{{ route('admin.exams.questions.preview', $exam) }}" class="px-4 py-2.5 rounded-xl bg-indigo-50 text-indigo-700 border border-indigo-200 text-xs font-bold hover:bg-indigo-100">
            Pratinjau Seperti Peserta
        </a>

        <form action="{{ route('admin.exams.warm-cache', $exam) }}" method="POST">
            @csrf
            <button type="submit" class="px-4 py-2.5 rounded-xl bg-white border border-slate-200 text-[#041E4E] text-xs font-bold hover:bg-slate-50 cursor-pointer">
                Panaskan Ulang Cache
            </button>
        </form>

        @if (! $isLocked)
            <a href="{{ route('admin.exams.questions.import', $exam) }}" class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
                Import Docs / PDF
            </a>
            <a href="{{ route('admin.exams.questions.create', $exam) }}" class="btn-osia-primary px-5 py-2.5 rounded-xl text-xs font-bold">
                + Tambah Soal
            </a>
        @endif
    </div>
</div>

@if (! $isLocked && $questions->isNotEmpty())
    <form id="bulk-delete-form" action="{{ route('admin.exams.questions.bulk-destroy', $exam) }}" method="POST" onsubmit="return confirm('Hapus semua soal yang dipilih?')" class="mb-4 flex items-center gap-3">
        @csrf
        @method('DELETE')
        <button type="submit" class="px-4 py-2 rounded-xl bg-rose-50 text-rose-700 border border-rose-200 text-xs font-bold hover:bg-rose-100 cursor-pointer">
            Hapus Terpilih
        </button>
    </form>
@endif

<div class="space-y-4">
    @forelse ($questions as $question)
        @php($issues = $question->validationIssues())
        <article class="glass-card rounded-3xl p-5 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-4 pb-3 border-b border-slate-200/70">
                <div class="flex flex-wrap items-center gap-2">
                    @if (! $isLocked)
                        <input type="checkbox" form="bulk-delete-form" name="question_ids[]" value="{{ $question->id }}" class="w-4 h-4 rounded text-rose-600">
                    @endif
                    <span class="px-3 py-1 rounded-xl osia-hero-navy text-white text-xs font-bold">No. {{ $question->order_number }}</span>
                    @if ($question->annulment_mode)
                        <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 text-[11px] font-bold">Dianulir: {{ $question->annulment_mode }}</span>
                    @endif
                    @if ($issues !== [])
                        <span class="px-2.5 py-1 rounded-full bg-rose-100 text-rose-800 text-[11px] font-bold" title="{{ implode('; ', $issues) }}">
                            Bermasalah: {{ implode(', ', $issues) }}
                        </span>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-1.5 text-xs font-semibold">
                    <a href="{{ route('admin.exams.questions.preview', [$exam, 'question_id' => $question->id]) }}" class="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 hover:bg-indigo-100">Pratinjau</a>

                    @if (! $isLocked)
                        <form action="{{ route('admin.exams.questions.reorder', [$exam, $question]) }}" method="POST">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="direction" value="up">
                            <button type="submit" class="px-2 py-1 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 cursor-pointer" title="Naikkan">&uarr;</button>
                        </form>
                        <form action="{{ route('admin.exams.questions.reorder', [$exam, $question]) }}" method="POST">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="direction" value="down">
                            <button type="submit" class="px-2 py-1 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 cursor-pointer" title="Turunkan">&darr;</button>
                        </form>
                        <form action="{{ route('admin.exams.questions.duplicate', [$exam, $question]) }}" method="POST">
                            @csrf
                            <button type="submit" class="px-2.5 py-1 rounded-lg bg-sky-50 text-[#0077E6] hover:bg-sky-100 cursor-pointer">Duplikat</button>
                        </form>
                        <a href="{{ route('admin.exams.questions.edit', [$exam, $question]) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200">Edit</a>
                        <form action="{{ route('admin.exams.questions.destroy', [$exam, $question]) }}" method="POST" onsubmit="return confirm('Hapus soal ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 cursor-pointer">Hapus</button>
                        </form>
                    @endif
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
            Belum ada soal pada ujian ini.
        </div>
    @endforelse
</div>

@if ($questions->hasPages())
    <div class="mt-5">
        {{ $questions->links() }}
    </div>
@endif
@endsection
