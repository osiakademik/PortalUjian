@extends('layouts.admin')

@section('title', ($isEdit ? 'Edit Ujian' : 'Buat Ujian') . ' — Admin OSIA')
@section('header', $isEdit ? 'Edit Pengaturan Ujian' : 'Buat Ujian Baru')

@section('content')
<div class="max-w-3xl glass-card rounded-3xl p-6 sm:p-8">
    <form action="{{ $isEdit ? route('admin.exams.update', $exam) : route('admin.exams.store') }}" method="POST" class="space-y-5">
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        <div>
            <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Judul Ujian</label>
            <input type="text" name="title" value="{{ old('title', $exam->title) }}" required
                   placeholder="Contoh: Olimpiade Sains Binjai 2027 — Fisika SMA"
                   class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm">
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Event Slug</label>
                <input type="text" name="event_slug" value="{{ old('event_slug', $exam->event_slug) }}" required
                       placeholder="olimpiade-sains-binjai-2027"
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Jenjang</label>
                <input type="text" name="jenjang" value="{{ old('jenjang', $exam->jenjang) }}" required
                       placeholder="SMA / SMP / SD"
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Bidang Lomba</label>
                <input type="text" name="bidang_lomba" value="{{ old('bidang_lomba', $exam->bidang_lomba) }}" required
                       placeholder="Fisika"
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Durasi (Menit)</label>
                <input type="number" name="duration_minutes" value="{{ old('duration_minutes', $exam->duration_minutes) }}" min="1" max="600" required
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Mulai (WIB)</label>
                <input type="datetime-local" name="start_at"
                       value="{{ old('start_at', $exam->start_at?->timezone('Asia/Jakarta')->format('Y-m-d\TH:i')) }}" required
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Selesai (WIB)</label>
                <input type="datetime-local" name="end_at"
                       value="{{ old('end_at', $exam->end_at?->timezone('Asia/Jakarta')->format('Y-m-d\TH:i')) }}" required
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
            </div>
        </div>

        <div class="grid grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-bold uppercase text-emerald-700 mb-1.5">Skor Benar</label>
                <input type="number" step="0.01" name="score_correct" value="{{ old('score_correct', $exam->score_correct) }}" required
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-rose-700 mb-1.5">Skor Salah</label>
                <input type="number" step="0.01" name="score_wrong" value="{{ old('score_wrong', $exam->score_wrong) }}" required
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-slate-600 mb-1.5">Skor Kosong</label>
                <input type="number" step="0.01" name="score_empty" value="{{ old('score_empty', $exam->score_empty) }}" required
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
            </div>
        </div>

        <div>
            <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Deskripsi Singkat</label>
            <textarea name="description" rows="2" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm">{{ old('description', $exam->description) }}</textarea>
        </div>

        <div>
            <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Tata Tertib Ujian</label>
            <textarea name="instructions" rows="4" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm">{{ old('instructions', $exam->instructions) }}</textarea>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-2">
            <label class="flex items-center gap-2 rounded-xl bg-white/80 border border-slate-200 px-3 py-2.5 text-xs font-semibold text-slate-700">
                <input type="checkbox" name="shuffle_questions" value="1" {{ old('shuffle_questions', $exam->shuffle_questions) ? 'checked' : '' }} class="rounded text-[#0077E6]">
                Acak Soal
            </label>
            <label class="flex items-center gap-2 rounded-xl bg-white/80 border border-slate-200 px-3 py-2.5 text-xs font-semibold text-slate-700">
                <input type="checkbox" name="shuffle_options" value="1" {{ old('shuffle_options', $exam->shuffle_options) ? 'checked' : '' }} class="rounded text-[#0077E6]">
                Acak Opsi
            </label>
            <label class="flex items-center gap-2 rounded-xl bg-white/80 border border-slate-200 px-3 py-2.5 text-xs font-semibold text-slate-700">
                <input type="checkbox" name="show_score" value="1" {{ old('show_score', $exam->show_score) ? 'checked' : '' }} class="rounded text-[#0077E6]">
                Tampil Skor
            </label>
            <label class="flex items-center gap-2 rounded-xl bg-white/80 border border-slate-200 px-3 py-2.5 text-xs font-semibold text-slate-700">
                <input type="checkbox" name="is_active" value="1" {{ old('is_active', $exam->is_active) ? 'checked' : '' }} class="rounded text-[#0077E6]">
                Ujian Aktif
            </label>
        </div>

        <div class="pt-4 flex items-center gap-3">
            <button type="submit" class="btn-osia-primary px-6 py-3 rounded-2xl text-sm font-bold cursor-pointer">
                {{ $isEdit ? 'Simpan Perubahan' : 'Buat Ujian' }}
            </button>
            <a href="{{ route('admin.exams.index') }}" class="px-5 py-3 rounded-2xl bg-slate-100 text-slate-700 text-sm font-semibold hover:bg-slate-200">
                Batal
            </a>
        </div>
    </form>
</div>
@endsection
