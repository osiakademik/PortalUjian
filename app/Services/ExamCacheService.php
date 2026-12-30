<?php

namespace App\Services;

use App\Models\Exam;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class ExamCacheService
{
    public function publicQuestionsKey(int $examId): string
    {
        return "exam:{$examId}:questions:public";
    }

    public function answerKeyCacheKey(int $examId): string
    {
        return "exam:{$examId}:answer_key";
    }

    public function validOptionMapKey(int $examId): string
    {
        return "exam:{$examId}:valid_map";
    }

    /**
     * Cached public question bank for CBT room.
     * STRICT: never includes is_correct.
     *
     * @return array<int, array{id: int, order_number: int, question_text: string, image_url: string|null, options: array<int, array{id: int, label: string, option_text: string, image_url: string|null}>}>
     */
    public function getPublicQuestions(Exam $exam): array
    {
        $ttl = max(60, (int) config('osia.exam.cache_ttl', 3600));

        return Cache::remember($this->publicQuestionsKey($exam->id), $ttl, function () use ($exam): array {
            $questions = $exam->questions()
                ->with(['options' => fn ($query) => $query->select(['id', 'question_id', 'label', 'option_text', 'image_path'])->orderBy('label')->orderBy('id')])
                ->get(['id', 'exam_id', 'order_number', 'question_text', 'image_path']);

            return $questions->map(function ($question): array {
                return [
                    'id' => (int) $question->id,
                    'order_number' => (int) $question->order_number,
                    'question_text' => (string) $question->question_text,
                    'image_url' => $question->image_path ? route('media.show', ['path' => $question->image_path]) : null,
                    'options' => $question->options->map(function ($option): array {
                        return [
                            'id' => (int) $option->id,
                            'label' => (string) $option->label,
                            'option_text' => (string) $option->option_text,
                            'image_url' => $option->image_path ? route('media.show', ['path' => $option->image_path]) : null,
                        ];
                    })->values()->all(),
                ];
            })->values()->all();
        });
    }

    /**
     * Cached answer key map: [question_id => correct_option_id|null].
     *
     * @return array<int, int|null>
     */
    public function getAnswerKey(Exam $exam): array
    {
        $ttl = max(60, (int) config('osia.exam.cache_ttl', 3600));

        return Cache::remember($this->answerKeyCacheKey($exam->id), $ttl, function () use ($exam): array {
            $questions = $exam->questions()
                ->with(['options' => fn ($query) => $query->select(['id', 'question_id', 'is_correct'])])
                ->get(['id', 'exam_id']);

            $map = [];
            foreach ($questions as $question) {
                $correctOption = $question->options->first(fn ($opt) => (bool) $opt->is_correct);
                $map[(int) $question->id] = $correctOption ? (int) $correctOption->id : null;
            }

            return $map;
        });
    }

    /**
     * Cached scoring rules: [question_id => ['correct_option_id' => int|null, 'annulment_mode' => string|null]].
     *
     * @return array<int, array{correct_option_id: int|null, annulment_mode: string|null}>
     */
    public function getScoringRules(Exam $exam): array
    {
        $ttl = max(60, (int) config('osia.exam.cache_ttl', 3600));

        return Cache::remember("exam:{$exam->id}:scoring_rules", $ttl, function () use ($exam): array {
            $questions = $exam->questions()
                ->with(['options' => fn ($query) => $query->select(['id', 'question_id', 'is_correct'])])
                ->get(['id', 'exam_id', 'annulment_mode']);

            $map = [];
            foreach ($questions as $question) {
                $correctOption = $question->options->first(fn ($opt) => (bool) $opt->is_correct);
                $map[(int) $question->id] = [
                    'correct_option_id' => $correctOption ? (int) $correctOption->id : null,
                    'annulment_mode' => $question->annulment_mode,
                ];
            }

            return $map;
        });
    }

    /**
     * Cached valid option map: [question_id => [option_id => true]] for zero-SQL autosave validation.
     *
     * @return array<int, array<int, bool>>
     */
    public function getValidOptionMap(Exam $exam): array
    {
        $ttl = max(60, (int) config('osia.exam.cache_ttl', 3600));

        return Cache::remember($this->validOptionMapKey($exam->id), $ttl, function () use ($exam): array {
            $map = [];
            foreach ($this->getPublicQuestions($exam) as $question) {
                $validOptions = [];
                foreach ($question['options'] as $option) {
                    $validOptions[(int) $option['id']] = true;
                }
                $map[(int) $question['id']] = $validOptions;
            }

            return $map;
        });
    }

    public function warm(Exam $exam): void
    {
        $this->invalidate($exam->id);
        $public = $this->getPublicQuestions($exam);
        $this->getAnswerKey($exam);
        $this->getScoringRules($exam);
        $this->getValidOptionMap($exam);

        $exam->forceFill([
            'cache_warmed_at' => now(),
            'cache_questions_count' => count($public),
        ])->saveQuietly();
        Cache::forget("exam:{$exam->id}:readiness");
    }

    public function invalidate(int $examId): void
    {
        Cache::forget($this->publicQuestionsKey($examId));
        Cache::forget($this->answerKeyCacheKey($examId));
        Cache::forget("exam:{$examId}:scoring_rules");
        Cache::forget($this->validOptionMapKey($examId));
        Cache::forget("exam:{$examId}:readiness");

        Exam::query()->whereKey($examId)->update([
            'cache_warmed_at' => null,
            'cache_questions_count' => null,
        ]);
    }
}
