<?php

namespace App\Services;

use Random\Engine\Mt19937;
use Random\Randomizer;

class ExamShuffleService
{
    /**
     * Deterministically shuffle questions and/or options using the session seed.
     *
     * @param  array<int, array{id: int, order_number: int, question_text: string, image_url: string|null, options: array<int, array{id: int, label: string, option_text: string, image_url: string|null}>}>  $publicQuestions
     * @return array<int, array{id: int, number: int, question_text: string, image_url: string|null, options: array<int, array{id: int, label: string, option_text: string, image_url: string|null}>}>
     */
    public function prepareForSession(
        array $publicQuestions,
        int $seed,
        bool $shuffleQuestions,
        bool $shuffleOptions,
    ): array {
        $randomizer = new Randomizer(new Mt19937($seed & 0x7FFFFFFF));
        $questions = array_values($publicQuestions);

        if ($shuffleQuestions && count($questions) > 1) {
            $questions = $randomizer->shuffleArray($questions);
        }

        $labels = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
        $prepared = [];

        foreach ($questions as $index => $question) {
            $options = array_values($question['options']);

            if ($shuffleOptions && count($options) > 1) {
                $options = $randomizer->shuffleArray($options);
            }

            $relabeled = [];
            foreach ($options as $optIndex => $option) {
                $relabeled[] = [
                    'id' => (int) $option['id'],
                    'label' => $labels[$optIndex] ?? (string) ($optIndex + 1),
                    'option_text' => (string) $option['option_text'],
                    'image_url' => $option['image_url'] ?? null,
                ];
            }

            $prepared[] = [
                'id' => (int) $question['id'],
                'number' => $index + 1,
                'question_text' => (string) $question['question_text'],
                'image_url' => $question['image_url'] ?? null,
                'options' => $relabeled,
            ];
        }

        return $prepared;
    }
}
