<?php

namespace App\Console\Commands;

use App\Models\ExamSession;
use App\Services\ExamScoringService;
use Illuminate\Console\Command;

class FinalizeExpiredExamSessions extends Command
{
    protected $signature = 'exams:finalize-expired';

    protected $description = 'Menyelesaikan dan menilai otomatis sesi ujian yang telah melewati batas waktu.';

    public function handle(ExamScoringService $scoringService): int
    {
        $count = 0;

        ExamSession::query()
            ->where('status', 'in_progress')
            ->where('ends_at', '<', now())
            ->orderBy('id')
            ->chunkById(200, function ($sessions) use ($scoringService, &$count): void {
                foreach ($sessions as $session) {
                    $scoringService->finalizeSession($session, 'auto_submitted', enforceDeadline: false);
                    $count++;
                }
            });

        $this->info("Finalized {$count} expired exam session(s).");

        return self::SUCCESS;
    }
}
