<?php

namespace App\Services;

use App\Exceptions\ExamExpiredException;
use App\Models\Exam;
use App\Models\ExamSession;
use Illuminate\Support\Facades\DB;

class ExamScoringService
{
    public function __construct(
        private readonly ExamCacheService $cacheService,
    ) {}

    /**
     * Atomically finalize and grade an exam session inside a database transaction.
     */
    public function finalizeSession(
        ExamSession $session,
        string $status = 'submitted',
        bool $enforceDeadline = true,
    ): ExamSession {
        return DB::transaction(function () use ($session, $status, $enforceDeadline): ExamSession {
            /** @var ExamSession $locked */
            $locked = ExamSession::query()
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== 'in_progress') {
                return $locked;
            }

            $now = now();
            if ($enforceDeadline && $now->greaterThan($locked->effectiveEndsAt())) {
                throw new ExamExpiredException('Waktu ujian telah habis.');
            }

            /** @var Exam $exam */
            $exam = Exam::query()->findOrFail($locked->exam_id);
            $counts = $this->calculateCountsForSession($exam, $locked->id);

            $locked->update([
                'submitted_at' => $now,
                'correct_count' => $counts['correct'],
                'wrong_count' => $counts['wrong'],
                'empty_count' => $counts['empty'],
                'score' => $counts['score'],
                'status' => $status,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Idempotently recalculate all finalized sessions for an exam (used after key correction / annulment).
     * Never alters submitted_at or status.
     */
    public function recalculateExam(Exam $exam): int
    {
        if ($exam->isResultsFinalized()) {
            return 0;
        }

        $this->cacheService->invalidate($exam->id);
        app(RankingService::class)->invalidateExam($exam->id);
        $rules = $this->cacheService->getScoringRules($exam);

        $sessions = ExamSession::query()
            ->where('exam_id', $exam->id)
            ->whereIn('status', ['submitted', 'auto_submitted', 'force_finished'])
            ->get();

        $updated = 0;
        foreach ($sessions as $session) {
            DB::transaction(function () use ($exam, $session, $rules, &$updated): void {
                $locked = ExamSession::query()->whereKey($session->id)->lockForUpdate()->first();
                if (! $locked || $locked->status === 'in_progress') {
                    return;
                }

                $counts = $this->calculateCountsForSession($exam, $locked->id, $rules);

                $locked->update([
                    'correct_count' => $counts['correct'],
                    'wrong_count' => $counts['wrong'],
                    'empty_count' => $counts['empty'],
                    'score' => $counts['score'],
                ]);

                $updated++;
            });
        }

        return $updated;
    }

    /**
     * @param  array<int, array{correct_option_id: int|null, annulment_mode: string|null}>|null  $rules
     * @return array{correct: int, wrong: int, empty: int, score: float}
     */
    private function calculateCountsForSession(Exam $exam, int $sessionId, ?array $rules = null): array
    {
        $rules ??= $this->cacheService->getScoringRules($exam);

        $answers = DB::table('exam_answers')
            ->where('exam_session_id', $sessionId)
            ->pluck('question_option_id', 'question_id');

        $correct = 0;
        $wrong = 0;
        $empty = 0;

        foreach ($rules as $questionId => $rule) {
            $annulMode = $rule['annulment_mode'] ?? null;

            if ($annulMode === 'exclude') {
                continue;
            }

            if ($annulMode === 'all_correct') {
                $correct++;
                continue;
            }

            $selectedOptionId = $answers->get($questionId);
            $correctOptionId = $rule['correct_option_id'] ?? null;

            if ($selectedOptionId === null) {
                $empty++;
            } elseif ($correctOptionId !== null && (int) $selectedOptionId === (int) $correctOptionId) {
                $correct++;
            } else {
                $wrong++;
            }
        }

        $score = ($correct * (float) $exam->score_correct)
            + ($wrong * (float) $exam->score_wrong)
            + ($empty * (float) $exam->score_empty);

        return [
            'correct' => $correct,
            'wrong' => $wrong,
            'empty' => $empty,
            'score' => round($score, 2),
        ];
    }
}
