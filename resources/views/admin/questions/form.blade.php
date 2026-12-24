@extends('layouts.admin')

@section('title', ($isEdit ? 'Edit Soal' : 'Tambah Soal') . ' — Admin OSIA')
@section('header', ($isEdit ? 'Edit Soal' : 'Tambah Soal') . ': ' . $exam->title)

@section('content')
@php
    $existingByLabel = $isEdit ? $question->options->keyBy('label') : collect();
    $defaultCorrect = old('correct_label', $isEdit ? ($question->options->firstWhere('is_correct', true)?->label ?? 'A') : 'A');
@endphp

<div class="max-w-3xl glass-card rounded-3xl p-6 sm:p-8">
    <form action="{{ $isEdit ? route('admin.exams.questions.update', [$exam, $question]) : route('admin.exams.questions.store', $exam) }}"
          method="POST" enctype="multipart/form-data" class="space-y-5">
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Nomor Urut</label>
                <input type="number" name="order_number" value="{{ old('order_number', $question->order_number) }}" min="1" required
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
            </div>
            <div class="sm:col-span-3">
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Gambar Soal (Opsional, max 2MB)</label>
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp"
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                @if ($isEdit && $question->image_path)
                    <div class="mt-2 flex items-center gap-3">
                        <img src="{{ route('media.show', ['path' => $question->image_path]) }}" alt="Gambar soal" class="h-16 rounded-lg border border-slate-200">
                        <label class="text-xs text-rose-600 flex items-center gap-1.5">
                            <input type="checkbox" name="remove_image" value="1"> Hapus gambar
                        </label>
                    </div>
                @endif
            </div>
        </div>

        <div>
            <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Pertanyaan</label>
            <textarea name="question_text" rows="4" required
                      class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm">{{ old('question_text', $question->question_text) }}</textarea>
        </div>

        <div class="space-y-3">
            <div class="flex items-center justify-between">
                <h3 class="text-xs font-bold uppercase text-[#041E4E]">Pilihan Jawaban (Pilih 1 Kunci Benar)</h3>
                <span class="text-[11px] text-slate-500">Kosongkan opsi E jika hanya 4 pilihan (A–D)</span>
            </div>

            @foreach ($labels as $idx => $label)
                @php
                    $opt = $existingByLabel->get($label);
                @endphp
                <div class="rounded-2xl bg-white/85 border border-slate-200 p-4 space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <label class="inline-flex items-center gap-2 text-sm font-bold text-[#041E4E] cursor-pointer">
                            <input type="radio" name="correct_label" value="{{ $label }}" {{ $defaultCorrect === $label ? 'checked' : '' }} required class="text-emerald-600">
                            Opsi {{ $label }}
                            <span class="text-[11px] font-medium text-emerald-700">(tandai jika benar)</span>
                        </label>
                        <input type="hidden" name="options[{{ $idx }}][label]" value="{{ $label }}">
                    </div>
                    <input type="text" name="options[{{ $idx }}][option_text]"
                           value="{{ old("options.{$idx}.option_text", $opt?->option_text) }}"
                           placeholder="Teks opsi {{ $label }}"
                           class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-sm">
                    <input type="file" name="options[{{ $idx }}][image]" accept="image/jpeg,image/png,image/webp"
                           class="w-full text-[11px] text-slate-500">
                </div>
            @endforeach
        </div>

        <div class="pt-3 flex items-center gap-3">
            <button type="submit" class="btn-osia-primary px-6 py-3 rounded-2xl text-sm font-bold cursor-pointer">
                {{ $isEdit ? 'Simpan Perubahan Soal' : 'Simpan Soal' }}
            </button>
            <a href="{{ route('admin.exams.questions.index', $exam) }}" class="px-5 py-3 rounded-2xl bg-slate-100 text-slate-700 text-sm font-semibold hover:bg-slate-200">
                Batal
            </a>
        </div>
    </form>
</div>
@endsection
