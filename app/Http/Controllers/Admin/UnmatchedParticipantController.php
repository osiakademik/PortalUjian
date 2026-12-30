<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UnmatchedParticipantController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('manage-exams');

        $participants = $this->unmatchedQuery()
            ->select(['p.id', 'p.name', 'p.username', 'p.asal_sekolah', 'p.kabupaten_kota', 'p.jenjang', 'p.bidang_lomba', 'p.event_slug'])
            ->orderBy('p.name')
            ->paginate(50)
            ->withQueryString();

        return view('admin.participants.unmatched', [
            'participants' => $participants,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        Gate::authorize('manage-exams');

        $count = $this->unmatchedQuery()->count();
        AuditLogger::log('unmatched_participants_exported', null, [
            'format' => 'csv',
            'count' => $count,
        ]);

        $filename = 'peserta-tidak-cocok-'.now('Asia/Jakarta')->format('Ymd-His').'.csv';

        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Nama', 'Username', 'Sekolah', 'Jenjang', 'Bidang', 'Event', 'Alasan']);

            $this->unmatchedQuery()
                ->select(['p.id', 'p.name', 'p.username', 'p.asal_sekolah', 'p.jenjang', 'p.bidang_lomba', 'p.event_slug'])
                ->orderBy('p.id')
                ->chunk(200, function ($rows) use ($handle): void {
                    foreach ($rows as $row) {
                        fputcsv($handle, [
                            $this->escapeCsvCell($row->name),
                            $this->escapeCsvCell($row->username),
                            $this->escapeCsvCell($row->asal_sekolah),
                            $this->escapeCsvCell($row->jenjang),
                            $this->escapeCsvCell($row->bidang_lomba),
                            $this->escapeCsvCell($row->event_slug),
                            'Tidak ada ujian terpublikasi yang cocok dengan event, jenjang, dan bidang lomba.',
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function unmatchedQuery(): Builder
    {
        return DB::table('participants as p')
            ->whereNotExists(function ($q): void {
                $q->selectRaw('1')
                    ->from('exams as e')
                    ->whereNotNull('e.published_at')
                    ->whereColumn('e.event_slug', 'p.event_slug')
                    ->whereRaw('LOWER(TRIM(e.jenjang)) = LOWER(TRIM(p.jenjang))')
                    ->whereRaw('LOWER(TRIM(e.bidang_lomba)) = LOWER(TRIM(p.bidang_lomba))');
            });
    }

    private function escapeCsvCell(?string $value): string
    {
        $val = (string) ($value ?? '');
        if ($val !== '' && in_array($val[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$val;
        }

        return $val;
    }
}
