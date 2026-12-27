<?php

namespace App\Jobs;

use App\Models\Exam;
use App\Services\ExamScoringService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class RecalculateExamScores implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $examId,
    ) {}

    public function handle(ExamScoringService $scoringService): void
    {
        $exam = Exam::query()->find($this->examId);
        if (! $exam) {
            return;
        }

        $statusKey = "exam:{$this->examId}:recalculation_status";
        Cache::put($statusKey, [
            'status' => 'processing',
            'updated_at' => now()->toIso8601String(),
        ], 3600);

        $count = $scoringService->recalculateExam($exam);

        Cache::put($statusKey, [
            'status' => 'completed',
            'recalculated_count' => $count,
            'updated_at' => now()->toIso8601String(),
        ], 3600);
    }
}
