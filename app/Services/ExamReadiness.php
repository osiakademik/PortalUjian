<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\Participant;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class ExamReadiness
{
    /**
     * @return array{overall: string, counts: array{pass: int, warn: int, fail: int}, checks: array<int, array{key: string, label: string, status: string, message: string, fix_url: string|null, fix_label: string|null}>}
     */
    public function evaluate(Exam $exam): array
    {
        return Cache::remember("exam:{$exam->id}:readiness", 30, function () use ($exam): array {
            $checks = [];
            $questions = $exam->questions()->with('options')->get();
            $disk = Storage::disk('public');

            // 1. Publikasi
            $checks[] = [
                'key' => 'published',
                'label' => 'Publikasi Ujian',
                'status' => $exam->isPublished() ? 'pass' : 'fail',
                'message' => $exam->isPublished()
                    ? 'Ujian sudah dipublikasikan.'
                    : 'Ujian masih berstatus draft dan belum terlihat peserta.',
                'fix_url' => route('admin.exams.index'),
                'fix_label' => 'Publikasikan',
            ];

            // 2. Soal & Validasi
            $invalidQuestions = [];
            foreach ($questions as $q) {
                $issues = $q->validationIssues();
                if ($issues !== []) {
                    $invalidQuestions[] = "#{$q->order_number}";
                }
            }

            if ($questions->isEmpty()) {
                $checks[] = [
                    'key' => 'questions',
                    'label' => 'Kelengkapan & Validasi Soal',
                    'status' => 'fail',
                    'message' => 'Belum ada soal pada ujian ini.',
                    'fix_url' => route('admin.exams.questions.index', $exam),
                    'fix_label' => 'Tambah Soal',
                ];
            } elseif ($invalidQuestions !== []) {
                $checks[] = [
                    'key' => 'questions',
                    'label' => 'Kelengkapan & Validasi Soal',
                    'status' => 'fail',
                    'message' => 'Ada soal bermasalah: '.implode(', ', $invalidQuestions),
                    'fix_url' => route('admin.exams.questions.index', $exam),
                    'fix_label' => 'Perbaiki Soal',
                ];
            } else {
                $checks[] = [
                    'key' => 'questions',
                    'label' => 'Kelengkapan & Validasi Soal',
                    'status' => 'pass',
                    'message' => "{$questions->count()} soal valid.",
                    'fix_url' => null,
                    'fix_label' => null,
                ];
            }

            // 3. Jadwal
            $scheduleValid = $exam->start_at
                && $exam->end_at
                && $exam->end_at->gt($exam->start_at)
                && $exam->duration_minutes > 0
                && $exam->start_at->diffInMinutes($exam->end_at) >= $exam->duration_minutes
                && $exam->end_at->gt(now());

            $checks[] = [
                'key' => 'schedule',
                'label' => 'Jadwal & Durasi',
                'status' => $scheduleValid ? 'pass' : 'fail',
                'message' => $scheduleValid
                    ? 'Jadwal dan durasi valid.'
                    : 'Jadwal tidak valid atau waktu selesai sudah lewat.',
                'fix_url' => route('admin.exams.edit', $exam),
                'fix_label' => 'Atur Jadwal',
            ];

            // 4. Bobot skor
            $weightValid = (float) $exam->score_correct > 0;
            $checks[] = [
                'key' => 'weights',
                'label' => 'Bobot Penilaian',
                'status' => $weightValid ? 'pass' : 'fail',
                'message' => $weightValid
                    ? "Benar +{$exam->score_correct}, Salah {$exam->score_wrong}, Kosong {$exam->score_empty}."
                    : 'Bobot skor benar harus lebih besar dari 0.',
                'fix_url' => route('admin.exams.edit', $exam),
                'fix_label' => 'Ubah Bobot',
            ];

            // 5. Warm cache
            $latestQuestionChange = $questions->max('updated_at');
            $latestChangeCarbon = $latestQuestionChange ? Carbon::parse($latestQuestionChange) : null;
            $cacheOk = $exam->cache_warmed_at !== null
                && ($latestChangeCarbon === null || $exam->cache_warmed_at->gte($latestChangeCarbon));

            $checks[] = [
                'key' => 'warm_cache',
                'label' => 'Status Warm Cache',
                'status' => $cacheOk ? 'pass' : 'warn',
                'message' => $cacheOk
                    ? 'Cache soal sudah hangat ('.$exam->cache_warmed_at->timezone('Asia/Jakarta')->format('d/m H:i').' WIB).'
                    : 'Cache belum dipanaskan atau lebih tua dari perubahan soal terakhir.',
                'fix_url' => route('admin.exams.questions.index', $exam),
                'fix_label' => 'Panaskan Cache',
            ];

            // 6. Peserta cocok
            $matchingParticipants = Participant::query()
                ->where('event_slug', $exam->event_slug)
                ->whereRaw('LOWER(TRIM(jenjang)) = ?', [mb_strtolower(trim((string) $exam->jenjang))])
                ->whereRaw('LOWER(TRIM(bidang_lomba)) = ?', [mb_strtolower(trim((string) $exam->bidang_lomba))])
                ->count();

            $checks[] = [
                'key' => 'participants',
                'label' => 'Peserta Terdaftar Cocok',
                'status' => $matchingParticipants > 0 ? 'pass' : 'warn',
                'message' => $matchingParticipants > 0
                    ? "{$matchingParticipants} peserta cocok dengan kategori ujian ini."
                    : 'Belum ada peserta tersinkron untuk jenjang & bidang ujian ini.',
                'fix_url' => route('admin.participants.unmatched'),
                'fix_label' => 'Cek Peserta',
            ];

            // 7. Soal teranulir tanpa penjelasan
            $unexplainedAnnul = $questions
                ->filter(fn ($q) => $q->annulment_mode !== null && trim((string) $q->annulment_reason) === '')
                ->count();

            $checks[] = [
                'key' => 'annulment',
                'label' => 'Catatan Soal Teranulir',
                'status' => $unexplainedAnnul === 0 ? 'pass' : 'warn',
                'message' => $unexplainedAnnul === 0
                    ? 'Tidak ada soal teranulir tanpa alasan.'
                    : "{$unexplainedAnnul} soal teranulir belum memiliki alasan.",
                'fix_url' => route('admin.exams.corrections.index', $exam),
                'fix_label' => 'Cek Koreksi',
            ];

            // 8. Gambar di storage
            $missingImages = 0;
            foreach ($questions as $q) {
                if ($q->image_path && ! $disk->exists($q->image_path)) {
                    $missingImages++;
                }
                foreach ($q->options as $opt) {
                    if ($opt->image_path && ! $disk->exists($opt->image_path)) {
                        $missingImages++;
                    }
                }
            }

            $checks[] = [
                'key' => 'images',
                'label' => 'Integritas Gambar Soal',
                'status' => $missingImages === 0 ? 'pass' : 'fail',
                'message' => $missingImages === 0
                    ? 'Semua gambar yang dirujuk tersedia di storage.'
                    : "{$missingImages} file gambar tidak ditemukan di storage.",
                'fix_url' => route('admin.exams.questions.index', $exam),
                'fix_label' => 'Periksa Bank Soal',
            ];

            $counts = ['pass' => 0, 'warn' => 0, 'fail' => 0];
            foreach ($checks as $c) {
                $counts[$c['status']]++;
            }

            $overall = $counts['fail'] > 0 ? 'fail' : ($counts['warn'] > 0 ? 'warn' : 'pass');

            return [
                'overall' => $overall,
                'counts' => $counts,
                'checks' => $checks,
            ];
        });
    }

    public function invalidate(int $examId): void
    {
        Cache::forget("exam:{$examId}:readiness");
    }
}
