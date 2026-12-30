@extends('layouts.cbt')

@section('title', $exam->title . ' — Ruang Ujian OSIA')

@section('content')
<div id="osia-cbt-app" class="flex-1 flex flex-col min-h-screen">
    <!-- Top Exam Header -->
    <header class="sticky top-0 z-30 osia-luminous-hero text-white shadow-lg shadow-[#020D26]/25 border-b border-white/10">
        <div class="max-w-7xl mx-auto px-3 sm:px-6 h-16 flex items-center justify-between gap-2 sm:gap-4">
            <div class="flex items-center gap-2.5 min-w-0">
                <div class="px-2 py-1 rounded-lg bg-white/95 shrink-0">
                    <img src="{{ asset('images/osia-logo.png') }}" alt="Logo OSIA" class="h-6 w-auto object-contain">
                </div>
                <div class="min-w-0">
                    <div class="text-xs sm:text-sm font-bold truncate">{{ $exam->title }}</div>
                    <div class="text-[11px] text-sky-200/90 truncate">{{ $participant->name }} &middot; {{ $exam->bidang_lomba }}</div>
                </div>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <div class="hidden sm:flex items-center gap-1.5 rounded-full bg-white/10 border border-white/15 px-3 py-1 text-[11px] font-medium">
                    <span id="cbt-sync-dot" class="w-2 h-2 rounded-full bg-emerald-400"></span>
                    <span id="cbt-sync-text">Tersimpan</span>
                </div>

                <div id="cbt-timer-badge" class="flex items-center gap-1.5 rounded-xl bg-white/10 border border-white/20 px-3 py-1.5 text-white font-mono text-sm sm:text-base font-bold tabular-nums transition">
                    <svg class="w-4 h-4 shrink-0 opacity-85" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z"/>
                    </svg>
                    <span id="cbt-timer">--:--:--</span>
                </div>

                <button id="cbt-open-drawer" type="button" class="lg:hidden px-3 py-1.5 rounded-xl bg-white/15 border border-white/20 text-xs font-semibold">
                    Soal
                </button>
            </div>
        </div>
    </header>

    <!-- Offline Banner -->
    <div id="cbt-offline-banner" class="hidden bg-amber-100 border-b border-amber-300 text-amber-900 px-4 py-2 text-xs font-medium text-center">
        Koneksi terputus. Jawaban Anda tetap aman tersimpan di perangkat ini dan akan dikirim otomatis saat online kembali.
    </div>

    <!-- Main CBT Layout -->
    <div class="flex-1 max-w-7xl w-full mx-auto px-3 sm:px-6 py-4 sm:py-6 grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        <!-- Question Area -->
        <section class="lg:col-span-8 xl:col-span-9 space-y-4">
            <div id="cbt-question-card" style="--soal-scale: 1;" class="glass-card rounded-3xl p-5 sm:p-7">
                <div class="flex flex-wrap items-center justify-between gap-2.5 pb-4 mb-5 border-b border-slate-200/80">
                    <div class="order-1 flex items-center gap-2.5">
                        <span class="px-3.5 py-1.5 rounded-xl osia-hero-navy text-white text-xs sm:text-sm font-bold">
                            Soal No. <span id="cbt-question-number">1</span>
                        </span>
                        <span class="text-xs sm:text-sm text-slate-500 font-medium">dari <span id="cbt-question-total">0</span></span>
                    </div>

                    <div class="order-3 basis-full min-[480px]:order-2 min-[480px]:basis-auto flex items-center justify-start sm:justify-center gap-1 rounded-xl bg-slate-50 border border-slate-200 p-0.5 w-fit" role="group" aria-label="Pengaturan ukuran teks soal">
                        <button id="cbt-zoom-out" type="button" data-soal-zoom="down" aria-label="Perkecil ukuran teks soal"
                                class="min-w-[44px] min-h-[44px] sm:min-w-[36px] sm:min-h-[36px] inline-flex items-center justify-center rounded-lg text-sm sm:text-base font-bold text-[#041E4E] hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0077E6] disabled:opacity-40 disabled:cursor-not-allowed transition cursor-pointer">
                            -
                        </button>
                        <button id="cbt-zoom-reset" type="button" data-soal-zoom="reset" aria-label="Kembalikan ke ukuran normal"
                                class="min-w-[44px] min-h-[44px] sm:min-w-[48px] sm:min-h-[36px] px-2 inline-flex items-center justify-center rounded-lg text-xs font-bold text-slate-700 hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0077E6] tabular-nums transition cursor-pointer">
                            100%
                        </button>
                        <button id="cbt-zoom-in" type="button" data-soal-zoom="up" aria-label="Perbesar ukuran teks soal"
                                class="min-w-[44px] min-h-[44px] sm:min-w-[36px] sm:min-h-[36px] inline-flex items-center justify-center rounded-lg text-sm sm:text-base font-bold text-[#041E4E] hover:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0077E6] disabled:opacity-40 disabled:cursor-not-allowed transition cursor-pointer">
                            +
                        </button>
                        <span id="cbt-zoom-live" class="sr-only" aria-live="polite"></span>
                    </div>

                    <label class="order-2 min-[480px]:order-3 inline-flex items-center gap-2 rounded-xl bg-amber-50 border border-amber-200 px-3 py-1.5 min-h-[44px] sm:min-h-0 text-xs sm:text-sm font-semibold text-amber-900 cursor-pointer select-none">
                        <input id="cbt-doubtful-toggle" type="checkbox" class="rounded border-amber-400 text-amber-500 focus:ring-amber-400 w-4 h-4">
                        Ragu-ragu
                    </label>
                </div>

                <!-- Question Image -->
                <div id="cbt-question-image-wrap" class="hidden mb-5">
                    <img id="cbt-question-image" alt="Gambar soal" class="max-h-80 rounded-2xl border border-slate-200 bg-white object-contain mx-auto sm:mx-0">
                </div>

                <!-- Question Text -->
                <div id="cbt-question-text" class="text-slate-900 text-base sm:text-lg leading-relaxed whitespace-pre-line break-words mb-6">
                    Memuat soal...
                </div>

                <!-- Options -->
                <div id="cbt-options" class="space-y-3"></div>
            </div>

            <!-- Prev / Next Navigation -->
            <div class="flex items-center justify-between gap-3 pb-6">
                <button id="cbt-btn-prev" type="button" class="px-5 py-3 rounded-2xl bg-white border border-slate-200 text-[#041E4E] font-semibold text-sm hover:border-[#0077E6] disabled:opacity-40 disabled:cursor-not-allowed transition cursor-pointer">
                    &larr; Sebelumnya
                </button>
                <button type="button" data-open-submit class="lg:hidden px-5 py-3 rounded-2xl btn-osia-navy text-sm font-bold cursor-pointer">
                    Selesai
                </button>
                <button id="cbt-btn-next" type="button" class="min-w-[144px] inline-flex items-center justify-center px-5 py-3 rounded-2xl btn-osia-primary font-semibold text-sm disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer">
                    Selanjutnya &rarr;
                </button>
            </div>
        </section>

        <!-- Desktop Question Navigator Sidebar -->
        <aside class="hidden lg:block lg:col-span-4 xl:col-span-3 sticky top-20 space-y-4">
            <div class="glass-card rounded-3xl p-5">
                <h2 class="text-sm font-bold text-[#041E4E] mb-3">Navigasi Nomor Soal</h2>

                <div class="grid grid-cols-3 gap-2 mb-4 text-center text-[11px]">
                    <div class="rounded-xl bg-sky-50 border border-sky-200 p-2">
                        <div id="cbt-count-answered" class="text-base font-bold text-[#0077E6]">0</div>
                        <div class="text-slate-600">Dijawab</div>
                    </div>
                    <div class="rounded-xl bg-amber-50 border border-amber-200 p-2">
                        <div id="cbt-count-doubtful" class="text-base font-bold text-amber-600">0</div>
                        <div class="text-slate-600">Ragu</div>
                    </div>
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-2">
                        <div id="cbt-count-empty" class="text-base font-bold text-slate-700">0</div>
                        <div class="text-slate-600">Kosong</div>
                    </div>
                </div>

                <div id="cbt-nav-grid-desktop" class="grid grid-cols-5 gap-2.5 max-h-[50vh] overflow-y-auto p-1.5"></div>

                <div class="mt-4 pt-4 border-t border-slate-200/70 space-y-2 text-[11px] text-slate-500">
                    <div class="flex items-center gap-2"><span class="w-3.5 h-3.5 rounded bg-[#0077E6]"></span> Sudah dijawab</div>
                    <div class="flex items-center gap-2"><span class="w-3.5 h-3.5 rounded bg-amber-400"></span> Ragu-ragu</div>
                    <div class="flex items-center gap-2"><span class="w-3.5 h-3.5 rounded bg-white border border-slate-300"></span> Belum dijawab</div>
                </div>

                <button type="button" data-open-submit class="mt-5 w-full py-3 rounded-2xl btn-osia-navy text-sm font-bold cursor-pointer">
                    Selesai / Submit Ujian
                </button>
            </div>
        </aside>
    </div>

    <!-- Mobile Navigator Drawer -->
    <div id="cbt-mobile-drawer" class="hidden fixed inset-0 z-50 lg:hidden">
        <div class="absolute inset-0 bg-[#021436]/60 backdrop-blur-xs" onclick="document.getElementById('cbt-mobile-drawer').classList.add('hidden')"></div>
        <div class="relative ml-auto w-80 max-w-[90vw] h-full bg-white shadow-2xl p-5 flex flex-col">
            <div class="flex items-center justify-between pb-3 mb-4 border-b border-slate-200">
                <h2 class="text-sm font-bold text-[#041E4E]">Navigasi Nomor Soal</h2>
                <button id="cbt-close-drawer" type="button" class="px-2.5 py-1 rounded-lg bg-slate-100 text-xs font-semibold text-slate-700">Tutup</button>
            </div>
            <div id="cbt-nav-grid-mobile" class="grid grid-cols-5 gap-2.5 overflow-y-auto flex-1 content-start p-1.5"></div>
            <button type="button" data-open-submit class="mt-4 w-full py-3 rounded-2xl btn-osia-navy text-sm font-bold">
                Selesai / Submit Ujian
            </button>
        </div>
    </div>

    <!-- Submit Confirmation Modal -->
    <div id="cbt-submit-modal" class="hidden fixed inset-0 z-50 items-center justify-center p-4">
        <div class="absolute inset-0 bg-[#021436]/65 backdrop-blur-xs"></div>
        <div class="relative bg-white rounded-3xl shadow-2xl max-w-md w-full p-6 z-10">
            <h3 class="text-lg font-bold text-[#041E4E] text-center">Kumpulkan Ujian?</h3>
            <p class="text-sm text-slate-500 text-center mt-1 mb-4">Periksa kembali ringkasan jawaban Anda sebelum mengakhiri ujian.</p>
            <div id="cbt-submit-summary"></div>
            <div class="mt-6 flex flex-col sm:flex-row gap-2.5">
                <button id="cbt-cancel-submit" type="button" class="flex-1 py-3 rounded-2xl border border-slate-200 bg-slate-50 text-slate-700 font-semibold text-sm hover:bg-slate-100 cursor-pointer">
                    Kembali Mengerjakan
                </button>
                <button id="cbt-confirm-submit" type="button" class="flex-1 py-3 rounded-2xl btn-osia-primary font-bold text-sm cursor-pointer">
                    Ya, Selesai &amp; Kumpulkan
                </button>
            </div>
        </div>
    </div>

    <!-- Image Fullscreen Lightbox -->
    <div id="cbt-image-lightbox" class="hidden fixed inset-0 z-50 items-center justify-center p-4 bg-[#020D26]/85 backdrop-blur-xs" role="dialog" aria-modal="true" aria-label="Tampilan penuh gambar soal">
        <button id="cbt-lightbox-close" type="button" aria-label="Tutup tampilan gambar"
                class="absolute top-4 right-4 min-w-[44px] min-h-[44px] px-4 py-2 rounded-xl bg-white text-[#041E4E] text-sm font-bold shadow-lg hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-white cursor-pointer">
            Tutup &times;
        </button>
        <img id="cbt-lightbox-img" alt="Tampilan penuh gambar soal" class="max-w-full max-h-[85vh] rounded-2xl bg-white object-contain shadow-2xl">
    </div>
</div>

<script id="osia-cbt-bootstrap" type="application/json">{!! json_encode($bootstrap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
@endsection
