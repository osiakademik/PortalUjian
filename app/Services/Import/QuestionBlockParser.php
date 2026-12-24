<?php

namespace App\Services\Import;

/**
 * Converts an ordered stream of text/image blocks into structured multiple-choice questions.
 */
class QuestionBlockParser
{
    /**
     * @param  array<int, array{type: 'text'|'image', text?: string, path?: string}>  $blocks
     * @return array<int, array{order_number: int, question_text: string, image_path: string|null, options: array<string, array{text: string, image_path: string|null}>, correct_label: string, has_detected_key: bool, warnings: array<int, string>}>
     */
    public function parse(array $blocks): array
    {
        $questions = [];
        $current = null;
        $lastOptionLabel = null;

        $flushCurrent = function () use (&$questions, &$current, &$lastOptionLabel): void {
            if ($current === null) {
                return;
            }

            $qText = trim(implode("\n", $current['question_lines']));
            if ($qText === '' && $current['image_path'] === null) {
                $current = null;
                $lastOptionLabel = null;

                return;
            }

            $warnings = [];
            if (count($current['options']) < 2) {
                $warnings[] = 'Opsi jawaban terdeteksi kurang dari 2; silakan lengkapi manual.';
            }
            if (! $current['has_detected_key']) {
                $warnings[] = 'Kunci jawaban belum terdeteksi — default diset ke A, silakan periksa.';
            }

            $correctLabel = $current['correct_label'] ?: 'A';
            if (! isset($current['options'][$correctLabel]) && ! empty($current['options'])) {
                $correctLabel = (string) array_key_first($current['options']);
            }

            $questions[] = [
                'order_number' => $current['order_number'] ?? (count($questions) + 1),
                'question_text' => $qText,
                'image_path' => $current['image_path'],
                'options' => $current['options'],
                'correct_label' => $correctLabel,
                'has_detected_key' => $current['has_detected_key'],
                'warnings' => $warnings,
            ];

            $current = null;
            $lastOptionLabel = null;
        };

        foreach ($blocks as $block) {
            if (($block['type'] ?? '') === 'image') {
                $imagePath = $block['path'] ?? null;
                if (! $imagePath || $current === null) {
                    continue;
                }

                if ($lastOptionLabel !== null && isset($current['options'][$lastOptionLabel]) && $current['options'][$lastOptionLabel]['image_path'] === null) {
                    $current['options'][$lastOptionLabel]['image_path'] = $imagePath;
                } elseif ($current['image_path'] === null) {
                    $current['image_path'] = $imagePath;
                }

                continue;
            }

            $rawText = (string) ($block['text'] ?? '');
            $lines = preg_split('/\R/u', $rawText) ?: [];

            foreach ($lines as $rawLine) {
                $line = trim(preg_replace('/[\x{00A0}\t]+/u', ' ', $rawLine) ?? $rawLine);
                if ($line === '') {
                    continue;
                }

                // 1. Answer key line: "Kunci: B", "Kunci Jawaban: C", "Jawaban: D", "Answer: A"
                if ($current !== null && preg_match('/^(?:kunci\s*jawaban|kunci|jawaban|answer)\s*[:=\-]\s*\*?([A-E])\*?(?:\b|$)/iu', $line, $m)) {
                    $current['correct_label'] = strtoupper($m[1]);
                    $current['has_detected_key'] = true;

                    continue;
                }

                // 2. Option line: "A. text", "A) text", "*B. text", "C. text *"
                if ($current !== null && preg_match('/^(\*)?\s*([A-Ea-e])\s*[.)]\s+(.+)$/u', $line, $m)) {
                    $label = strtoupper($m[2]);
                    $optText = trim($m[3]);
                    $isMarked = ($m[1] === '*') || str_ends_with($optText, '*');
                    if (str_ends_with($optText, '*')) {
                        $optText = trim(rtrim($optText, '*'));
                    }

                    // Avoid falsely matching a brand new question if it's lowercase "a."? Wait: uppercase A-E or existing option sequence
                    $isValidOpt = ctype_upper($m[2]) || isset($current['options']) && count($current['options']) >= 1 || in_array($label, ['A', 'B', 'C', 'D', 'E'], true);
                    if ($isValidOpt) {
                        $current['options'][$label] = [
                            'text' => $optText,
                            'image_path' => null,
                        ];
                        $lastOptionLabel = $label;
                        if ($isMarked) {
                            $current['correct_label'] = $label;
                            $current['has_detected_key'] = true;
                        }

                        continue;
                    }
                }

                // 3. New question header: "1. ...", "1) ...", "No. 1 ...", "Soal 1. ..."
                if (preg_match('/^(?:(?:no|soal)\.?\s*)?(\d{1,3})\s*[.)]\s*(.*)$/iu', $line, $m)) {
                    // Treat as a new question if none started yet, OR if previous question already has options/key, OR if number increments cleanly
                    $num = (int) $m[1];
                    $shouldStartNew = $current === null
                        || ! empty($current['options'])
                        || $current['has_detected_key']
                        || ($num > ($current['order_number'] ?? 0) && $num <= ($current['order_number'] ?? 0) + 5);

                    if ($shouldStartNew) {
                        $flushCurrent();
                        $current = [
                            'order_number' => $num,
                            'question_lines' => trim($m[2]) !== '' ? [trim($m[2])] : [],
                            'image_path' => null,
                            'options' => [],
                            'correct_label' => '',
                            'has_detected_key' => false,
                        ];
                        $lastOptionLabel = null;

                        continue;
                    }
                }

                // 4. Continuation text
                if ($current !== null) {
                    if ($lastOptionLabel !== null && isset($current['options'][$lastOptionLabel])) {
                        $current['options'][$lastOptionLabel]['text'] = trim($current['options'][$lastOptionLabel]['text'].' '.$line);
                    } else {
                        $current['question_lines'][] = $line;
                    }
                }
            }
        }

        $flushCurrent();

        return $questions;
    }
}
