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
            if ($enforceDeadline && $now->greaterThan($locked->ends_at)) {
                throw new ExamExpiredException('Waktu ujian telah habis.');
            }

            /** @var Exam $exam */
            $exam = Exam::query()->findOrFail($locked->exam_id);
            $answerKey = $this->cacheService->getAnswerKey($exam);

            $answers = DB::table('exam_answers')
                ->where('exam_session_id', $locked->id)
                ->pluck('question_option_id', 'question_id');

            $correct = 0;
            $wrong = 0;
            $empty = 0;

            foreach ($answerKey as $questionId => $correctOptionId) {
                $selectedOptionId = $answers->get($questionId);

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

            $locked->update([
                'submitted_at' => $now,
                'correct_count' => $correct,
                'wrong_count' => $wrong,
                'empty_count' => $empty,
                'score' => round($score, 2),
                'status' => $status,
            ]);

            return $locked->fresh();
        });
    }
}
