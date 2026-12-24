@extends('layouts.admin')

@section('title', 'Import Soal Docs/PDF — ' . $exam->title)
@section('header', 'Import Soal dari Docs (.docx) / PDF')

@section('content')
<div class="mb-4 text-sm text-slate-600">
    <a href="{{ route('admin.exams.questions.index', $exam) }}" class="text-[#0077E6] font-semibold hover:underline">&larr; Kembali ke Bank Soal</a>
    <span class="mx-2 text-slate-300">|</span>
    Ujian: <strong>{{ $exam->title }}</strong>
</div>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    <!-- Upload Form -->
    <div class="lg:col-span-7 glass-card rounded-3xl p-6 sm:p-8">
        <h2 class="text-base font-bold text-[#041E4E] mb-1">Unggah File Soal dari Google Drive</h2>
        <p class="text-xs text-slate-500 mb-5">Unduh dokumen dari Google Docs sebagai <strong>.docx</strong> (direkomendasikan agar gambar &amp; grafik ikut terekstrak otomatis) atau <strong>.pdf</strong>.</p>

        <form action="{{ route('admin.exams.questions.import.preview', $exam) }}" method="POST" enctype="multipart/form-data" class="space-y-5">
            @csrf

            <label class="block rounded-3xl border-2 border-dashed border-[#0077E6]/40 bg-sky-50/40 hover:bg-sky-50/80 transition p-8 text-center cursor-pointer">
                <div class="w-12 h-12 rounded-2xl bg-[#0077E6]/10 text-[#0077E6] flex items-center justify-center mx-auto mb-3">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 12V4m0 0l-3.5 3.5M12 4l3.5 3.5"/>
                    </svg>
                </div>
                <div class="text-sm font-bold text-[#041E4E]">Pilih File .docx atau .pdf</div>
                <div class="text-xs text-slate-500 mt-1">Maksimal 10 MB &middot; Anda akan melihat preview sebelum soal disimpan</div>
                <input type="file" name="file" accept=".docx,.pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/pdf" required
                       class="mt-4 block mx-auto text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-[#041E4E] file:text-white hover:file:bg-[#0077E6]">
            </label>

            <div class="flex flex-col sm:flex-row gap-3">
                <button type="submit" class="btn-osia-primary flex-1 py-3 rounded-2xl text-sm font-bold cursor-pointer">
                    Baca &amp; Preview Soal &rarr;
                </button>
                <a href="{{ route('admin.exams.questions.import.sample-docx', $exam) }}" class="px-5 py-3 rounded-2xl bg-white border border-slate-200 text-[#041E4E] text-sm font-bold text-center hover:bg-slate-50">
                    Download Contoh .docx (dengan Grafik)
                </a>
            </div>
        </form>
    </div>

    <!-- Format Guide -->
    <aside class="lg:col-span-5 glass-card rounded-3xl p-6 space-y-4">
        <h3 class="text-sm font-bold text-[#041E4E]">Panduan Format Soal yang Didukung</h3>

        <pre class="rounded-2xl bg-[#021436] text-sky-100 p-4 text-xs leading-relaxed overflow-x-auto">1. Perhatikan grafik v(t) berikut!
[Tempel gambar / grafik di sini]
A. 80 m
B. 100 m
C. 120 m
D. 160 m
Kunci: C

2. Nilai dari 2^5 + 3^2 adalah...
A. 35
*B. 41
C. 38
D. 49</pre>

        <ul class="text-xs text-slate-600 space-y-2 list-disc pl-4">
            <li>Nomor soal bisa diawali <code>1.</code>, <code>1)</code>, <code>No. 1</code>, atau <code>Soal 1.</code>.</li>
            <li>Kunci jawaban bisa ditulis <code>Kunci: C</code>, <code>Jawaban: C</code>, atau beri tanda bintang <code>*B.</code> di opsi benar.</li>
            <li>Untuk file <strong>.docx</strong>, semua gambar/grafik PNG/JPG di dalam soal akan otomatis diekstrak dan ditampilkan di halaman preview.</li>
            <li>Untuk file <strong>.pdf</strong>, teks soal terbaca otomatis; jika PDF memakai format grafik vektor yang tidak tertanam sebagai JPEG, panitia bisa langsung melampirkan/mengganti gambar pada halaman preview.</li>
        </ul>
    </aside>
</div>
@endsection
