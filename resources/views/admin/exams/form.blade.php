@extends('layouts.admin')

@section('title', ($isEdit ? 'Edit Ujian' : 'Buat Ujian') . ' — Admin OSIA')
@section('header', $isEdit ? 'Edit Pengaturan Ujian' : 'Buat Ujian Baru')

@section('content')
@if ($isEdit && $isLocked)
    <div class="max-w-3xl mb-5 rounded-2xl border border-amber-300 bg-amber-50 px-5 py-4 text-sm text-amber-950">
        <div class="font-bold mb-1">Ujian Terkunci</div>
        <p class="text-xs leading-relaxed">
            Ujian ini sudah dipublikasikan dan waktu mulai sudah lewat atau sudah ada peserta yang memulai.
            Bobot skor, acak soal/opsi, durasi, waktu mulai, jenjang/bidang, dan isi soal tidak dapat diubah dari sini.
            Anda masih dapat mengubah judul, catatan, tampilan nilai, memperpanjang waktu selesai (wajib alasan), atau melakukan
            <a href="{{ route('admin.exams.corrections.index', $exam) }}" class="font-bold underline text-amber-900">Koreksi Kunci &amp; Anulir Soal &rarr;</a>
        </p>
    </div>
@endif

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
                <input type="text" name="event_slug" value="{{ old('event_slug', $exam->event_slug) }}" required {{ $isLocked ? 'disabled' : '' }}
                       placeholder="olimpiade-sains-binjai-2027"
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm disabled:bg-slate-100 disabled:text-slate-500">
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Jenjang</label>
                <select name="jenjang" required {{ $isLocked ? 'disabled' : '' }}
                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm disabled:bg-slate-100 disabled:text-slate-500">
                    @foreach (config('osia.exam.valid_jenjang', ['SD', 'SMP', 'SMA']) as $j)
                        <option value="{{ $j }}" {{ old('jenjang', $exam->jenjang) === $j ? 'selected' : '' }}>{{ $j }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Bidang Lomba</label>
                <select name="bidang_lomba" required {{ $isLocked ? 'disabled' : '' }}
                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm disabled:bg-slate-100 disabled:text-slate-500">
                    @foreach (config('osia.exam.valid_bidang', ['Matematika', 'Fisika']) as $b)
                        <option value="{{ $b }}" {{ old('bidang_lomba', $exam->bidang_lomba) === $b ? 'selected' : '' }}>{{ $b }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Durasi (Menit)</label>
                <input type="number" name="duration_minutes" value="{{ old('duration_minutes', $exam->duration_minutes) }}" min="1" max="600" required {{ $isLocked ? 'disabled' : '' }}
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm disabled:bg-slate-100 disabled:text-slate-500">
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Mulai (WIB)</label>
                <input type="datetime-local" name="start_at"
                       value="{{ old('start_at', $exam->start_at?->timezone('Asia/Jakarta')->format('Y-m-d\TH:i')) }}" required {{ $isLocked ? 'disabled' : '' }}
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm disabled:bg-slate-100 disabled:text-slate-500">
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Selesai (WIB)</label>
                <input type="datetime-local" name="end_at"
                       value="{{ old('end_at', $exam->end_at?->timezone('Asia/Jakarta')->format('Y-m-d\TH:i')) }}" required
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
            </div>
        </div>

        @if ($isLocked)
            <div>
                <label class="block text-xs font-bold uppercase text-amber-800 mb-1.5">Alasan Perpanjangan Waktu Selesai (wajib jika waktu selesai diubah)</label>
                <input type="text" name="extend_reason" value="{{ old('extend_reason') }}" placeholder="Contoh: Perpanjangan karena gangguan jaringan"
                       class="w-full rounded-xl border border-amber-200 bg-amber-50/50 px-4 py-2.5 text-sm">
            </div>
        @endif

        <div class="grid grid-cols-3 gap-4">
            <div>
                <label class="block text-xs font-bold uppercase text-emerald-700 mb-1.5">Skor Benar</label>
                <input type="number" step="0.01" name="score_correct" value="{{ old('score_correct', $exam->score_correct) }}" required {{ $isLocked ? 'disabled' : '' }}
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm disabled:bg-slate-100 disabled:text-slate-500">
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-rose-700 mb-1.5">Skor Salah</label>
                <input type="number" step="0.01" name="score_wrong" value="{{ old('score_wrong', $exam->score_wrong) }}" required {{ $isLocked ? 'disabled' : '' }}
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm disabled:bg-slate-100 disabled:text-slate-500">
            </div>
            <div>
                <label class="block text-xs font-bold uppercase text-slate-600 mb-1.5">Skor Kosong</label>
                <input type="number" step="0.01" name="score_empty" value="{{ old('score_empty', $exam->score_empty) }}" required {{ $isLocked ? 'disabled' : '' }}
                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm disabled:bg-slate-100 disabled:text-slate-500">
            </div>
        </div>

        <div>
            <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Deskripsi Singkat / Catatan</label>
            <textarea name="description" rows="2" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm">{{ old('description', $exam->description) }}</textarea>
        </div>

        <div>
            <label class="block text-xs font-bold uppercase text-[#041E4E] mb-1.5">Tata Tertib Ujian</label>
            <textarea name="instructions" rows="4" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm">{{ old('instructions', $exam->instructions) }}</textarea>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-2">
            <label class="flex items-center gap-2 rounded-xl bg-white/80 border border-slate-200 px-3 py-2.5 text-xs font-semibold text-slate-700">
                <input type="checkbox" name="shuffle_questions" value="1" {{ old('shuffle_questions', $exam->shuffle_questions) ? 'checked' : '' }} {{ $isLocked ? 'disabled' : '' }} class="rounded text-[#0077E6]">
                Acak Soal
            </label>
            <label class="flex items-center gap-2 rounded-xl bg-white/80 border border-slate-200 px-3 py-2.5 text-xs font-semibold text-slate-700">
                <input type="checkbox" name="shuffle_options" value="1" {{ old('shuffle_options', $exam->shuffle_options) ? 'checked' : '' }} {{ $isLocked ? 'disabled' : '' }} class="rounded text-[#0077E6]">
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
