<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Services\AuditLogger;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResultController extends Controller
{
    public function index(Request $request): View
    {
        $sessions = $this->filteredSessionsQuery($request)->get();

        $exams = Exam::query()->orderBy('title')->get(['id', 'title', 'event_slug', 'jenjang', 'bidang_lomba']);
        $events = Exam::query()->distinct()->orderBy('event_slug')->pluck('event_slug');
        $jenjangs = Exam::query()->distinct()->orderBy('jenjang')->pluck('jenjang');
        $bidangs = Exam::query()->distinct()->orderBy('bidang_lomba')->pluck('bidang_lomba');

        return view('admin.results', [
            'sessions' => $sessions,
            'exams' => $exams,
            'events' => $events,
            'jenjangs' => $jenjangs,
            'bidangs' => $bidangs,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        Gate::authorize('export-results');

        $sessions = $this->filteredSessionsQuery($request)->get();
        $filters = $request->only(['event_slug', 'jenjang', 'bidang_lomba', 'exam_id']);
        $filename = 'rekap-nilai-osia-'.now()->format('Ymd-His').'.csv';

        AuditLogger::log('results_exported', null, [
            'format' => 'csv',
            'filters' => $filters,
            'count' => $sessions->count(),
        ]);

        return response()->streamDownload(function () use ($sessions): void {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for Microsoft Excel compatibility.
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Peringkat',
                'Username',
                'Kode Pendaftaran',
                'Nama Peserta',
                'Asal Sekolah',
                'Kabupaten/Kota',
                'Jenjang',
                'Bidang Lomba',
                'Ujian',
                'Status',
                'Benar',
                'Salah',
                'Kosong',
                'Skor Akhir',
                'Waktu Submit (WIB)',
            ]);

            foreach ($sessions as $index => $session) {
                fputcsv($handle, [
                    $index + 1,
                    $session->participant?->username,
                    $session->participant?->registration_code,
                    $session->participant?->name,
                    $session->participant?->asal_sekolah,
                    $session->participant?->kabupaten_kota,
                    $session->exam?->jenjang,
                    $session->exam?->bidang_lomba,
                    $session->exam?->title,
                    $session->status,
                    $session->correct_count,
                    $session->wrong_count,
                    $session->empty_count,
                    number_format((float) $session->score, 2, '.', ''),
                    $session->submitted_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'),
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportPdf(Request $request): Response
    {
        Gate::authorize('export-results');

        $sessions = $this->filteredSessionsQuery($request)->get();
        $filters = $request->only(['event_slug', 'jenjang', 'bidang_lomba', 'exam_id']);

        AuditLogger::log('results_exported', null, [
            'format' => 'pdf',
            'filters' => $filters,
            'count' => $sessions->count(),
        ]);

        $html = view('admin.results-pdf', [
            'sessions' => $sessions,
            'filters' => $filters,
            'generatedAt' => now()->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
        ])->render();

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $filename = 'rekap-nilai-osia-'.now()->format('Ymd-His').'.pdf';

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    private function filteredSessionsQuery(Request $request): Builder
    {
        $query = ExamSession::query()
            ->with(['participant', 'exam'])
            ->whereIn('status', ['submitted', 'auto_submitted', 'force_finished']);

        if ($request->filled('exam_id')) {
            $query->where('exam_id', $request->integer('exam_id'));
        }

        if ($request->filled('event_slug') || $request->filled('jenjang') || $request->filled('bidang_lomba')) {
            $query->whereHas('exam', function (Builder $examQuery) use ($request): void {
                if ($request->filled('event_slug')) {
                    $examQuery->where('event_slug', $request->string('event_slug')->toString());
                }
                if ($request->filled('jenjang')) {
                    $examQuery->where('jenjang', $request->string('jenjang')->toString());
                }
                if ($request->filled('bidang_lomba')) {
                    $examQuery->where('bidang_lomba', $request->string('bidang_lomba')->toString());
                }
            });
        }

        return $query
            ->orderByDesc('score')
            ->orderByDesc('correct_count')
            ->orderBy('submitted_at');
    }
}
