<?php

namespace Database\Seeders;

use App\Models\Exam;
use App\Services\ExamCacheService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class LoadTestSeeder extends Seeder
{
    public function run(): void
    {
        $eventSlug = 'load-test-2027';

        $exam = Exam::query()->updateOrCreate(
            [
                'event_slug' => $eventSlug,
                'jenjang' => 'SMA',
                'bidang_lomba' => 'Fisika',
            ],
            [
                'title' => 'Simulasi Load Test 1.500 Peserta — Fisika SMA',
                'description' => 'Ujian dummy untuk pengujian beban 1.500 peserta serentak.',
                'instructions' => 'Ujian simulasi beban. Semua jawaban diproses melalui Redis cache dan upsert ringan.',
                'duration_minutes' => 90,
                'start_at' => now()->subHour(),
                'end_at' => now()->addHours(12),
                'score_correct' => 4.00,
                'score_wrong' => -1.00,
                'score_empty' => 0.00,
                'shuffle_questions' => true,
                'shuffle_options' => true,
                'show_score' => true,
                'is_active' => true,
            ],
        );

        if (! $exam->questions()->exists()) {
            $now = now();
            for ($q = 1; $q <= 40; $q++) {
                $questionId = DB::table('questions')->insertGetId([
                    'exam_id' => $exam->id,
                    'order_number' => $q,
                    'question_text' => "Soal simulasi nomor {$q}: Sebuah sistem fisika ideal mengalami perubahan energi sebesar {$q}0 Joule. Pilih jawaban yang paling tepat.",
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $correctIdx = $q % 4;
                $labels = ['A', 'B', 'C', 'D'];
                $options = [];
                foreach ($labels as $idx => $label) {
                    $options[] = [
                        'question_id' => $questionId,
                        'label' => $label,
                        'option_text' => "Pilihan {$label} untuk soal nomor {$q}",
                        'is_correct' => $idx === $correctIdx,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                DB::table('question_options')->insert($options);
            }
        }

        // Precompute bcrypt hash ONCE so seeding 1,500 participants finishes in under a second.
        $sharedHash = Hash::make('LoadTest2027!');
        $now = now();
        $batch = [];

        for ($i = 1; $i <= 1500; $i++) {
            $batch[] = [
                'external_id' => 900000 + $i,
                'registration_code' => sprintf('OSI-LOAD-%06d', $i),
                'username' => sprintf('LOAD27%06d', $i),
                'password_hash' => $sharedHash,
                'name' => "Peserta Load Test {$i}",
                'jenjang' => 'SMA',
                'bidang_lomba' => 'Fisika',
                'asal_sekolah' => 'SMA Simulasi '.(($i % 30) + 1),
                'kabupaten_kota' => 'Kota Binjai',
                'event_slug' => $eventSlug,
                'event_exam_date' => now()->toDateString(),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (count($batch) === 250) {
                DB::table('participants')->upsert(
                    $batch,
                    ['external_id'],
                    ['username', 'password_hash', 'name', 'event_slug', 'updated_at'],
                );
                $batch = [];
            }
        }

        if (! empty($batch)) {
            DB::table('participants')->upsert(
                $batch,
                ['external_id'],
                ['username', 'password_hash', 'name', 'event_slug', 'updated_at'],
            );
        }

        app(ExamCacheService::class)->warm($exam);
        $this->command?->info("LoadTestSeeder selesai: Exam ID = {$exam->id}, 40 soal, 1.500 peserta.");
    }
}
