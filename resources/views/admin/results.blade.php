@extends('layouts.admin')

@section('title', 'Rekap Nilai & Peringkat — Admin OSIA')
@section('header', 'Rekap Nilai & Peringkat')

@section('content')
<div class="glass-card rounded-3xl p-5 mb-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
    <form method="GET" class="flex flex-wrap gap-2">
        <select name="event_slug" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Event</option>
            @foreach ($events as $ev)
                <option value="{{ $ev }}" {{ request('event_slug') === $ev ? 'selected' : '' }}>{{ $ev }}</option>
            @endforeach
        </select>

        <select name="jenjang" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Jenjang</option>
            @foreach ($jenjangs as $j)
                <option value="{{ $j }}" {{ request('jenjang') === $j ? 'selected' : '' }}>{{ $j }}</option>
            @endforeach
        </select>

        <select name="bidang_lomba" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Bidang</option>
            @foreach ($bidangs as $b)
                <option value="{{ $b }}" {{ request('bidang_lomba') === $b ? 'selected' : '' }}>{{ $b }}</option>
            @endforeach
        </select>

        <select name="exam_id" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="">Semua Ujian</option>
            @foreach ($exams as $exam)
                <option value="{{ $exam->id }}" {{ request('exam_id') == $exam->id ? 'selected' : '' }}>{{ $exam->title }}</option>
            @endforeach
        </select>

        <button type="submit" class="btn-osia-navy px-4 py-2 rounded-xl text-xs font-bold cursor-pointer">Filter</button>
    </form>

    <div class="flex items-center gap-2 shrink-0">
        <a href="{{ route('admin.results.export.csv', request()->query()) }}" class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
            Export CSV
        </a>
        <a href="{{ route('admin.results.export.pdf', request()->query()) }}" class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold">
            Export PDF
        </a>
    </div>
</div>

<div class="glass-card rounded-3xl overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead>
                <tr class="text-xs uppercase text-slate-500 bg-slate-50/70 border-b border-slate-200">
                    <th class="px-4 py-3.5 text-center w-16">Rank</th>
                    <th class="px-4 py-3.5">Peserta</th>
                    <th class="px-4 py-3.5">Ujian / Bidang</th>
                    <th class="px-3 py-3.5 text-center">B / S / K</th>
                    <th class="px-4 py-3.5 text-right">Skor</th>
                    <th class="px-4 py-3.5">Status</th>
                    <th class="px-4 py-3.5">Waktu Submit (WIB)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white/60">
                @forelse ($sessions as $index => $session)
                    <tr>
                        <td class="px-4 py-3 text-center">
                            <span class="inline-flex items-center justify-center w-8 h-8 rounded-xl text-xs font-extrabold {{ $index === 0 ? 'bg-amber-400 text-amber-950' : ($index === 1 ? 'bg-slate-200 text-slate-800' : ($index === 2 ? 'bg-orange-200 text-orange-900' : 'bg-slate-100 text-slate-600')) }}">
                                {{ $index + 1 }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-[#041E4E]">{{ $session->participant?->name }}</div>
                            <div class="text-xs text-slate-500">{{ $session->participant?->username }} &middot; {{ $session->participant?->asal_sekolah }}</div>
                        </td>
                        <td class="px-4 py-3 text-xs">
                            <div class="font-semibold text-slate-800">{{ $session->exam?->title }}</div>
                            <div class="text-slate-500">{{ $session->exam?->jenjang }} &middot; {{ $session->exam?->bidang_lomba }}</div>
                        </td>
                        <td class="px-3 py-3 text-center text-xs tabular-nums whitespace-nowrap">
                            <span class="text-emerald-700 font-bold">{{ $session->correct_count }}</span> /
                            <span class="text-rose-700 font-bold">{{ $session->wrong_count }}</span> /
                            <span class="text-slate-500 font-bold">{{ $session->empty_count }}</span>
                        </td>
                        <td class="px-4 py-3 text-right font-extrabold text-[#041E4E] tabular-nums">
                            {{ number_format((float) $session->score, 2) }}
                        </td>
                        <td class="px-4 py-3 text-xs">
                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-semibold">{{ $session->status }}</span>
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-600 whitespace-nowrap">
                            {{ $session->submitted_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-5 py-10 text-center text-slate-500">Belum ada hasil ujian yang selesai.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
