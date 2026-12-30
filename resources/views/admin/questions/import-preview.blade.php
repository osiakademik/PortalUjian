@extends('layouts.admin')

@section('title', 'Preview Import Soal — ' . $exam->title)
@section('header', 'Preview Hasil Import (' . $sourceType . ')')

@section('content')
@if ($sourceType === 'PDF')
    <div class="mb-5 rounded-2xl border border-amber-300 bg-amber-50 px-5 py-3.5 text-xs sm:text-sm text-amber-950">
        <strong>Peringatan Import PDF:</strong> Hasil parsing dari file <code>.pdf</code> bisa kurang akurat (terutama rumus, tabel, atau tata letak kolom). Harap periksa seluruh soal, opsi, dan kunci jawaban di preview ini dengan teliti sebelum menyimpan.
    </div>
@endif

<div class="glass-card rounded-3xl p-5 mb-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
    <div class="text-sm text-slate-700">
        File: <strong>{{ $sourceName }}</strong> &middot;
        Terdeteksi <strong class="text-[#0077E6]">{{ count($questions) }} soal</strong>.
        Periksa teks, grafik/gambar, dan kunci jawaban sebelum menyimpan ke bank soal.
    </div>
    <a href="{{ route('admin.exams.questions.import', $exam) }}" class="text-xs font-bold text-slate-600 hover:underline shrink-0">
        &larr; Ganti File
    </a>
</div>

<form action="{{ route('admin.exams.questions.import.commit', $exam) }}" method="POST" enctype="multipart/form-data" class="space-y-5">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">

    @foreach ($questions as $index => $q)
        <article class="glass-card rounded-3xl p-5 sm:p-6 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-slate-200/70">
                <label class="inline-flex items-center gap-2.5 cursor-pointer">
                    <input type="checkbox" name="items[{{ $index }}][include]" value="1" checked class="w-4 h-4 rounded text-[#0077E6]">
                    <span class="px-3 py-1 rounded-xl osia-hero-navy text-white text-xs font-bold">Soal #{{ $q['order_number'] }}</span>
                    <span class="text-xs text-slate-500 font-medium">Sertakan saat simpan</span>
                </label>

                <div class="flex items-center gap-2 text-xs">
                    <span class="font-semibold text-slate-600">Kunci:</span>
                    <select name="items[{{ $index }}][correct_label]" class="rounded-lg border border-emerald-300 bg-emerald-50 text-emerald-900 font-bold px-2.5 py-1 text-xs">
                        @foreach ($labels as $lbl)
                            <option value="{{ $lbl }}" {{ ($q['correct_label'] ?? 'A') === $lbl ? 'selected' : '' }}>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @if (!empty($q['errors']))
                <div class="rounded-xl bg-rose-50 border border-rose-200 px-3.5 py-2 text-xs text-rose-900 font-semibold">
                    @foreach ($q['errors'] as $err)
                        <div>&#10007; {{ $err }}</div>
                    @endforeach
                </div>
            @endif

            @if (!empty($q['warnings']))
                <div class="rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-2 text-xs text-amber-900">
                    @foreach ($q['warnings'] as $warning)
                        <div>&#9888; {{ $warning }}</div>
                    @endforeach
                </div>
            @endif

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
                <div class="lg:col-span-8">
                    <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Teks Pertanyaan</label>
                    <textarea name="items[{{ $index }}][question_text]" rows="4" required
                              class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm">{{ $q['question_text'] }}</textarea>
                </div>

                <div class="lg:col-span-4 space-y-2">
                    <label class="block text-[11px] font-bold uppercase text-slate-500">Gambar / Grafik Soal</label>
                    @if (!empty($q['image_path']))
                        <input type="hidden" name="items[{{ $index }}][temp_image_path]" value="{{ $q['image_path'] }}">
                        <img src="{{ route('media.show', ['path' => $q['image_path']]) }}" alt="Preview grafik soal"
                             class="max-h-40 rounded-xl border border-slate-200 bg-white object-contain">
                        <div class="text-[11px] text-emerald-700 font-semibold">&#10003; Grafik berhasil diekstrak dari dokumen</div>
                    @else
                        <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50/70 p-3 text-center text-[11px] text-slate-500">
                            Belum ada gambar terdeteksi
                        </div>
                    @endif
                    <input type="file" name="items[{{ $index }}][image]" accept="image/jpeg,image/png,image/webp,image/gif"
                           class="w-full text-[11px] text-slate-500">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                @foreach ($labels as $optIdx => $lbl)
                    @php
                        $optData = $q['options'][$lbl] ?? ['text' => '', 'image_path' => null];
                    @endphp
                    <div class="rounded-xl border border-slate-200 bg-white/85 p-3 space-y-1.5">
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-lg bg-slate-100 text-[#041E4E] font-bold text-xs flex items-center justify-center shrink-0">{{ $lbl }}</span>
                            <input type="hidden" name="items[{{ $index }}][options][{{ $optIdx }}][label]" value="{{ $lbl }}">
                            <input type="text" name="items[{{ $index }}][options][{{ $optIdx }}][text]"
                                   value="{{ $optData['text'] }}"
                                   placeholder="Opsi {{ $lbl }} (kosongkan jika tidak dipakai)"
                                   class="flex-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs">
                        </div>
                        @if (!empty($optData['image_path']))
                            <input type="hidden" name="items[{{ $index }}][options][{{ $optIdx }}][temp_image_path]" value="{{ $optData['image_path'] }}">
                            <img src="{{ route('media.show', ['path' => $optData['image_path']]) }}" alt="Opsi {{ $lbl }}" class="max-h-24 rounded-lg border border-slate-200">
                        @endif
                    </div>
                @endforeach
            </div>
        </article>
    @endforeach

    <div class="sticky bottom-4 glass-card rounded-2xl p-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3 text-xs text-slate-700">
            <label class="inline-flex items-center gap-1.5 font-semibold">
                <input type="radio" name="import_mode" value="valid_only" checked class="text-[#0077E6]">
                Impor hanya soal valid
            </label>
            <label class="inline-flex items-center gap-1.5 font-semibold">
                <input type="radio" name="import_mode" value="abort_on_error" class="text-rose-600">
                Batalkan semua jika ada yang bermasalah
            </label>
        </div>
        <div class="flex items-center gap-2">
            <button type="submit" form="cancel-import-form" class="px-4 py-3 rounded-2xl bg-slate-100 text-slate-700 text-xs font-bold hover:bg-slate-200 cursor-pointer">
                Batalkan Import
            </button>
            <button type="submit" class="btn-osia-primary px-6 py-3 rounded-2xl text-sm font-bold cursor-pointer">
                Simpan Semua Soal Terpilih
            </button>
        </div>
    </div>
</form>

<form id="cancel-import-form" action="{{ route('admin.exams.questions.import.cancel', $exam) }}" method="POST" class="hidden">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
</form>
@endsection
