<?php

namespace App\Jobs;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\ExportJob;
use App\Services\RankingService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ExportResultsPdfJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $exportJobId,
    ) {}

    public function handle(RankingService $rankingService): void
    {
        $jobRecord = ExportJob::query()->find($this->exportJobId);
        if (! $jobRecord) {
            return;
        }

        $jobRecord->update(['status' => 'processing']);

        try {
            $filters = $jobRecord->filters ?? [];

            $query = ExamSession::query()
                ->with(['participant', 'exam'])
                ->whereIn('status', RankingService::FINALIZED_STATUSES);

            if (! empty($filters['exam_id'])) {
                $query->where('exam_id', (int) $filters['exam_id']);
            }
            if (! empty($filters['event_slug']) || ! empty($filters['jenjang']) || ! empty($filters['bidang_lomba'])) {
                $query->whereHas('exam', function (Builder $q) use ($filters): void {
                    if (! empty($filters['event_slug'])) {
                        $q->where('event_slug', $filters['event_slug']);
                    }
                    if (! empty($filters['jenjang'])) {
                        $q->where('jenjang', $filters['jenjang']);
                    }
                    if (! empty($filters['bidang_lomba'])) {
                        $q->where('bidang_lomba', $filters['bidang_lomba']);
                    }
                });
            }

            $sessions = $query
                ->orderByDesc('score')
                ->orderByDesc('correct_count')
                ->orderBy('submitted_at')
                ->get();

            $exam = ! empty($filters['exam_id']) ? Exam::query()->find((int) $filters['exam_id']) : null;
            $rankMap = $exam ? $rankingService->getRankMap($exam) : [];
            $isFinal = $exam ? $exam->isResultsFinalized() : false;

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

            $statusSlug = $isFinal ? 'final' : 'sementara';
            $path = "exports/rekap-nilai-{$statusSlug}-{$jobRecord->id}-".now('Asia/Jakarta')->format('Ymd-His').'.pdf';
            Storage::disk('local')->put($path, $dompdf->output());

            $jobRecord->update([
                'status' => 'done',
                'path' => $path,
                'finished_at' => now(),
            ]);
        } catch (Throwable $e) {
            $jobRecord->update([
                'status' => 'failed',
                'error' => mb_substr($e->getMessage(), 0, 500),
                'finished_at' => now(),
            ]);
        }
    }
}
