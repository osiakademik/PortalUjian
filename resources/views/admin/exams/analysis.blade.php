@extends('layouts.admin')

@section('title', 'Analisis Butir Soal — ' . $exam->title)
@section('header', 'Analisis Butir Soal: ' . $exam->title)

@section('content')
<div class="mb-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
    <div class="text-sm text-slate-600">
        <a href="{{ route('admin.exams.index') }}" class="text-[#0077E6] font-semibold hover:underline">&larr; Semua Ujian</a>
        <span class="mx-2 text-slate-300">|</span>
        Total peserta selesai: <strong>{{ $totalSubmitted }}</strong>
    </div>

    <form method="GET" class="flex items-center gap-2">
        <select name="sort" onchange="this.form.submit()" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
            <option value="order" {{ $sort === 'order' ? 'selected' : '' }}>Urutan Soal</option>
            <option value="percent_asc" {{ $sort === 'percent_asc' ? 'selected' : '' }}>Persentase Benar (Tersulit dulu)</option>
            <option value="percent_desc" {{ $sort === 'percent_desc' ? 'selected' : '' }}>Persentase Benar (Termudah dulu)</option>
        </select>
    </form>
</div>

<div class="glass-card rounded-3xl overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead>
                <tr class="text-xs uppercase text-slate-500 bg-slate-50/70 border-b border-slate-200">
                    <th class="px-4 py-3.5 text-center">No</th>
                    <th class="px-4 py-3.5">Soal</th>
                    <th class="px-4 py-3.5 text-center">Benar</th>
                    <th class="px-4 py-3.5 text-center">Salah</th>
                    <th class="px-4 py-3.5 text-center">Kosong</th>
                    <th class="px-4 py-3.5 text-right">% Benar</th>
                    <th class="px-4 py-3.5 text-center">Catatan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white/60">
                @forelse ($items as $item)
                    <tr>
                        <td class="px-4 py-3 text-center font-bold text-[#041E4E]">{{ $item['order_number'] }}</td>
                        <td class="px-4 py-3 text-xs text-slate-700 max-w-md">
                            {{ \Illuminate\Support\Str::limit($item['question_text'], 100) }}
                            @if ($item['annulment_mode'])
                                <span class="ml-1 px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold">Dianulir: {{ $item['annulment_mode'] }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center font-bold text-emerald-700 tabular-nums">{{ $item['correct_count'] }}</td>
                        <td class="px-4 py-3 text-center font-bold text-rose-700 tabular-nums">{{ $item['wrong_count'] }}</td>
                        <td class="px-4 py-3 text-center font-bold text-slate-500 tabular-nums">{{ $item['empty_count'] }}</td>
                        <td class="px-4 py-3 text-right font-extrabold text-[#041E4E] tabular-nums">{{ number_format($item['correct_percent'], 1) }}%</td>
                        <td class="px-4 py-3 text-center text-xs">
                            @if ($item['flag'] === 'too_hard')
                                <span class="px-2.5 py-1 rounded-full bg-rose-100 text-rose-800 font-bold">Terlalu Sulit (&lt;20%)</span>
                            @elseif ($item['flag'] === 'too_easy')
                                <span class="px-2.5 py-1 rounded-full bg-sky-100 text-[#0077E6] font-bold">Terlalu Mudah (&gt;90%)</span>
                            @else
                                <span class="text-slate-400">Normal</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-5 py-10 text-center text-slate-500">Belum ada soal pada ujian ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
