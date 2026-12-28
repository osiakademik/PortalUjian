<?php

namespace App\Console\Commands;

use App\Models\ExamSession;
use App\Services\ExamScoringService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class FinalizeExpiredExamSessions extends Command
{
    protected $signature = 'exams:finalize-expired';

    protected $description = 'Menyelesaikan dan menilai otomatis sesi ujian yang telah melewati batas waktu efektif.';

    public function handle(ExamScoringService $scoringService): int
    {
        $count = 0;
        $now = now();

        ExamSession::query()
            ->where('status', 'in_progress')
            ->where('ends_at', '<', $now)
            ->orderBy('id')
            ->chunkById(200, function ($sessions) use ($scoringService, $now, &$count): void {
                foreach ($sessions as $session) {
                    if ($now->lte($session->effectiveEndsAt())) {
                        continue;
                    }

                    $beforeStatus = $session->status;
                    $finalized = $scoringService->finalizeSession($session, 'auto_submitted', enforceDeadline: false);

                    if ($beforeStatus === 'in_progress' && $finalized->status === 'auto_submitted') {
                        $count++;
                    }
                }
            });

        Log::info('exams:finalize-expired completed', [
            'finalized_count' => $count,
        ]);

        $this->info("Finalized {$count} expired exam session(s).");

        return self::SUCCESS;
    }
}
