<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap Nilai &amp; Peringkat OSIA ({{ !empty($isFinal) ? 'FINAL' : 'HASIL SEMENTARA' }})</title>
    <style>
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #0F172A; }
        h1 { font-size: 16px; color: #041E4E; margin: 0 0 4px; }
        .badge { display: inline-block; padding: 2px 6px; font-size: 9px; font-weight: bold; color: #FFFFFF; background: {{ !empty($isFinal) ? '#059669' : '#D97706' }}; }
        .meta { font-size: 9px; color: #475569; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #041E4E; color: #FFFFFF; padding: 6px 5px; text-align: left; font-size: 9px; }
        td { border-bottom: 1px solid #CBD5E1; padding: 5px; font-size: 9px; }
        tr:nth-child(even) td { background: #F8FAFC; }
        .right { text-align: right; }
        .center { text-align: center; }
    </style>
</head>
<body>
    <h1>Rekap Nilai &amp; Peringkat — Portal Ujian OSIA <span class="badge">{{ !empty($isFinal) ? 'FINAL' : 'HASIL SEMENTARA' }}</span></h1>
    <div class="meta">
        Dicetak: {{ $generatedAt }}
        @if (!empty($filters['event_slug'])) | Event: {{ $filters['event_slug'] }} @endif
        @if (!empty($filters['jenjang'])) | Jenjang: {{ $filters['jenjang'] }} @endif
        @if (!empty($filters['bidang_lomba'])) | Bidang: {{ $filters['bidang_lomba'] }} @endif
    </div>

    <table>
        <thead>
            <tr>
                <th class="center">Rank</th>
                <th class="center">Rank Kab/Kota</th>
                @if (!empty($awards))
                    <th>Predikat</th>
                @endif
                <th>Username</th>
                <th>Nama Peserta</th>
                <th>Asal Sekolah</th>
                <th>Kab/Kota</th>
                <th class="center">B / S / K</th>
                <th class="right">Skor</th>
                <th>Status</th>
                <th>Waktu Submit (WIB)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($sessions as $index => $session)
                @php
                    $info = $rankMap[$session->id] ?? null;
                    $rank = $session->final_rank ?? $info['rank'] ?? ($index + 1);
                    $cityRank = $info['city_rank'] ?? '-';
                @endphp
                <tr>
                    <td class="center">{{ $rank }}</td>
                    <td class="center">{{ $cityRank }}</td>
                    @if (!empty($awards))
                        <td>{{ $info['award'] ?? '-' }}</td>
                    @endif
                    <td>{{ $session->participant?->username }}</td>
                    <td>{{ $session->participant?->name }}</td>
                    <td>{{ $session->participant?->asal_sekolah }}</td>
                    <td>{{ $session->participant?->kabupaten_kota }}</td>
                    <td class="center">{{ $session->correct_count }} / {{ $session->wrong_count }} / {{ $session->empty_count }}</td>
                    <td class="right"><strong>{{ number_format((float) $session->score, 2) }}</strong></td>
                    <td>{{ $session->status }}</td>
                    <td>{{ $session->submitted_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ !empty($awards) ? 11 : 10 }}" class="center">Belum ada data hasil ujian.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
