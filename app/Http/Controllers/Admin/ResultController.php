<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ExportResultsPdfJob;
use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamSession;
use App\Models\ExportJob;
use App\Services\AuditLogger;
use App\Services\RankingService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResultController extends Controller
{
    public function __construct(
        private readonly RankingService $rankingService,
    ) {}

    public function index(Request $request): View
    {
        $exams = Exam::query()->orderBy('title')->get(['id', 'title', 'event_slug', 'jenjang', 'bidang_lomba', 'results_finalized_at', 'end_at']);
        $selectedExam = $request->filled('exam_id')
            ? $exams->firstWhere('id', $request->integer('exam_id'))
            : $exams->first();

        $tab = $request->string('tab', 'results')->toString();
        $perPage = in_array($request->integer('per_page'), [25, 50, 100], true) ? $request->integer('per_page') : 50;

        $rankMap = $selectedExam ? $this->rankingService->getRankMap($selectedExam) : [];
        $stats = $selectedExam ? $this->rankingService->getExamStatistics($selectedExam) : null;

        $sessions = null;
        $absentParticipants = null;

        if ($tab === 'absent' && $selectedExam) {
            $absentParticipants = $this->rankingService->getAbsentParticipantsQuery($selectedExam)
                ->orderBy('name')
                ->paginate($perPage)
                ->withQueryString();
        } else {
            $query = $this->filteredSessionsQuery($request, $selectedExam?->id);
            $sessions = $query->paginate($perPage)->withQueryString();
        }

        $exportJobs = ExportJob::query()
            ->where('user_id', Auth::guard('web')->id())
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $events = $exams->pluck('event_slug')->unique()->sort()->values();
        $jenjangs = $exams->pluck('jenjang')->unique()->sort()->values();
        $bidangs = $exams->pluck('bidang_lomba')->unique()->sort()->values();

        return view('admin.results', [
            'sessions' => $sessions,
            'absentParticipants' => $absentParticipants,
            'tab' => $tab,
            'exams' => $exams,
            'selectedExam' => $selectedExam,
            'rankMap' => $rankMap,
            'stats' => $stats,
            'awards' => config('osia.awards', []),
            'exportJobs' => $exportJobs,
            'events' => $events,
            'jenjangs' => $jenjangs,
            'bidangs' => $bidangs,
        ]);
    }

    public function show(ExamSession $session): View
    {
        Gate::authorize('manage-exams');

        $session->load([
            'participant',
            'exam.questions.options',
        ]);

        $answersByQuestion = ExamAnswer::query()
            ->where('exam_session_id', $session->id)
            ->get()
            ->keyBy('question_id');

        $rankMap = $this->rankingService->getRankMap($session->exam);
        $rankInfo = $rankMap[$session->id] ?? null;

        AuditLogger::log('result_detail_viewed', $session, [
            'exam_id' => $session->exam_id,
            'participant_id' => $session->participant_id,
        ]);

        return view('admin.results-detail', [
            'session' => $session,
            'answersByQuestion' => $answersByQuestion,
            'rankInfo' => $rankInfo,
        ]);
    }

    public function finalize(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');

        if (now()->lt($exam->end_at)) {
            return back()->withErrors([
                'finalize' => 'Finalisasi hanya dapat dilakukan setelah waktu ujian berakhir.',
            ]);
        }

        $inProgress = ExamSession::query()
            ->with('participant:id,name,username')
            ->where('exam_id', $exam->id)
            ->where('status', 'in_progress')
            ->get();

        if ($inProgress->isNotEmpty()) {
            $names = $inProgress->map(fn ($s) => "{$s->participant?->name} ({$s->participant?->username})")->implode(', ');

            return back()->withErrors([
                'finalize' => "Tidak dapat memfinalisasi karena masih ada {$inProgress->count()} peserta sedang mengerjakan: {$names}.",
            ]);
        }

        $this->rankingService->invalidateExam($exam->id);
        $rankMap = $this->rankingService->getRankMap($exam);

        DB::transaction(function () use ($exam, $rankMap): void {
            foreach ($rankMap as $sessionId => $info) {
                ExamSession::query()
                    ->whereKey($sessionId)
                    ->where('exam_id', $exam->id)
                    ->update(['final_rank' => $info['rank']]);
            }

            $exam->update([
                'results_finalized_at' => now(),
                'results_finalized_by' => Auth::guard('web')->id(),
            ]);
        });

        $this->rankingService->invalidateExam($exam->id);

        AuditLogger::log('results_finalized', $exam, [
            'exam_id' => $exam->id,
            'sessions_count' => count($rankMap),
        ]);

        return back()->with('status', 'Hasil ujian berhasil difinalisasi dan peringkat final telah disimpan.');
    }

    public function reopen(Request $request, Exam $exam): RedirectResponse
    {
        Gate::authorize('manage-exams');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => 'Alasan buka finalisasi wajib diisi.',
            'reason.min' => 'Alasan minimal 5 karakter.',
        ]);

        $exam->update([
            'results_finalized_at' => null,
            'results_finalized_by' => null,
        ]);

        $this->rankingService->invalidateExam($exam->id);

        AuditLogger::log('results_finalization_reopened', $exam, [
            'exam_id' => $exam->id,
            'reason' => $validated['reason'],
        ]);

        return back()->with('status', 'Finalisasi hasil ujian berhasil dibuka kembali.');
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        Gate::authorize('export-results');

        $exam = $request->filled('exam_id') ? Exam::query()->find($request->integer('exam_id')) : null;
        $isFinal = $exam ? $exam->isResultsFinalized() : false;
        $statusLabel = $isFinal ? 'final' : 'sementara';
        $filters = $request->only(['event_slug', 'jenjang', 'bidang_lomba', 'exam_id']);
        $awards = config('osia.awards', []);
        $hasAwards = ! empty($awards);

        $rankMap = $exam ? $this->rankingService->getRankMap($exam) : [];

        $count = $this->filteredSessionsQuery($request, $exam?->id)->count();
        AuditLogger::log('results_exported', $exam, [
            'format' => 'csv',
            'filters' => $filters,
            'count' => $count,
            'status' => $statusLabel,
        ]);

        $examSlug = $exam ? str($exam->title)->slug()->limit(40, '') : 'semua-ujian';
        $filename = "rekap-nilai-{$examSlug}-".now('Asia/Jakarta')->format('Ymd-His')."-{$statusLabel}.csv";

        return response()->streamDownload(function () use ($request, $exam, $rankMap, $hasAwards, $statusLabel): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            $headers = ['Peringkat', 'Peringkat Kab/Kota'];
            if ($hasAwards) {
                $headers[] = 'Predikat';
            }
            array_push($headers, 'Nama', 'Username', 'Sekolah', 'Kabupaten/Kota', 'Jenjang', 'Bidang', 'Benar', 'Salah', 'Kosong', 'Skor', 'Status', 'Waktu Mulai (WIB)', 'Waktu Submit (WIB)', 'Durasi', 'Status Hasil');
            fputcsv($handle, $headers);

            $this->filteredSessionsQuery($request, $exam?->id)
                ->chunk(200, function ($sessions) use ($handle, $rankMap, $hasAwards, $statusLabel): void {
                    foreach ($sessions as $session) {
                        $info = $rankMap[$session->id] ?? null;
                        $rank = $session->final_rank ?? $info['rank'] ?? '-';
                        $cityRank = $info['city_rank'] ?? '-';
                        $duration = isset($info['duration_seconds']) ? RankingService::formatDuration($info['duration_seconds']) : '-';

                        $row = [(string) $rank, (string) $cityRank];
                        if ($hasAwards) {
                            $row[] = $this->escapeCsvCell($info['award'] ?? '-');
                        }
                        array_push(
                            $row,
                            $this->escapeCsvCell($session->participant?->name),
                            $this->escapeCsvCell($session->participant?->username),
                            $this->escapeCsvCell($session->participant?->asal_sekolah),
                            $this->escapeCsvCell($session->participant?->kabupaten_kota),
                            $this->escapeCsvCell($session->exam?->jenjang),
                            $this->escapeCsvCell($session->exam?->bidang_lomba),
                            (string) $session->correct_count,
                            (string) $session->wrong_count,
                            (string) $session->empty_count,
                            number_format((float) $session->score, 2, '.', ''),
                            $this->escapeCsvCell($session->status),
                            $session->started_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? '-',
                            $session->submitted_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? '-',
                            $duration,
                            strtoupper($statusLabel),
                        );
                        fputcsv($handle, $row);
                    }
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportPdf(Request $request): Response|RedirectResponse
    {
        Gate::authorize('export-results');

        $filters = $request->only(['event_slug', 'jenjang', 'bidang_lomba', 'exam_id']);
        $exam = $request->filled('exam_id') ? Exam::query()->find($request->integer('exam_id')) : null;
        $isFinal = $exam ? $exam->isResultsFinalized() : false;
        $statusLabel = $isFinal ? 'final' : 'sementara';

        $query = $this->filteredSessionsQuery($request, $exam?->id);
        $count = (clone $query)->count();

        if ($count > 300) {
            $exportJob = ExportJob::query()->create([
                'user_id' => Auth::guard('web')->id(),
                'type' => 'results_pdf',
                'filters' => $filters,
                'status' => 'queued',
                'created_at' => now(),
            ]);

            ExportResultsPdfJob::dispatch($exportJob->id);

            AuditLogger::log('results_exported', $exam, [
                'format' => 'pdf',
                'mode' => 'queued',
                'filters' => $filters,
                'count' => $count,
                'export_job_id' => $exportJob->id,
            ]);

            return back()->with('status', "Ekspor PDF ({$count} baris) dijadwalkan di latar belakang. Silakan unduh pada daftar Ekspor PDF di bawah.");
        }

        $sessions = $query->get();
        $rankMap = $exam ? $this->rankingService->getRankMap($exam) : [];

        AuditLogger::log('results_exported', $exam, [
            'format' => 'pdf',
            'mode' => 'sync',
            'filters' => $filters,
            'count' => $sessions->count(),
            'status' => $statusLabel,
        ]);

        $html = view('admin.results-pdf', [
            'sessions' => $sessions,
            'filters' => $filters,
            'rankMap' => $rankMap,
            'isFinal' => $isFinal,
            'awards' => config('osia.awards', []),
            'generatedAt' => now('Asia/Jakarta')->format('d/m/Y H:i').' WIB',
        ])->render();

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $examSlug = $exam ? str($exam->title)->slug()->limit(40, '') : 'semua-ujian';
        $filename = "rekap-nilai-{$examSlug}-".now('Asia/Jakarta')->format('Ymd-His')."-{$statusLabel}.pdf";

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function downloadExport(ExportJob $exportJob): BinaryFileResponse
    {
        Gate::authorize('export-results');

        $user = Auth::guard('web')->user();
        if (! $user || ($exportJob->user_id !== $user->id && ! $user->isAdmin())) {
            abort(403, 'Anda tidak berhak mengunduh file ekspor ini.');
        }

        abort_unless($exportJob->status === 'done' && $exportJob->path && Storage::disk('local')->exists($exportJob->path), 404);

        AuditLogger::log('export_downloaded', $exportJob, [
            'export_job_id' => $exportJob->id,
            'type' => $exportJob->type,
        ]);

        return response()->download(Storage::disk('local')->path($exportJob->path));
    }

    private function filteredSessionsQuery(Request $request, ?int $defaultExamId = null): Builder
    {
        $query = ExamSession::query()
            ->with(['participant', 'exam'])
            ->whereIn('status', RankingService::FINALIZED_STATUSES);

        $examId = $request->filled('exam_id') ? $request->integer('exam_id') : $defaultExamId;
        if ($examId) {
            $query->where('exam_id', $examId);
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
            ->orderBy('submitted_at')
            ->orderBy('id');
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
