<?php

namespace App\Console\Commands;

use App\Models\Exam;
use App\Models\Participant;
use App\Services\ExamCacheService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class LoadTestSeedCommand extends Command
{
    protected $signature = 'osia:loadtest:seed
        {count=100 : Jumlah peserta uji beban yang akan dibuat}
        {--exam= : ID ujian yang sudah ada (opsional)}
        {--password=LoadTest2027! : Password untuk semua peserta uji}';

    protected $description = 'Membuat peserta uji beban (LT0001, ...) dan menulis kredensial ke storage/app/loadtest/credentials.csv';

    public function handle(ExamCacheService $cacheService): int
    {
        if (app()->environment('production')) {
            $this->error('Perintah osia:loadtest:seed DILARANG dijalankan di environment production.');

            return self::FAILURE;
        }

        $count = max(1, (int) $this->argument('count'));
        $password = (string) ($this->option('password') ?: 'LoadTest2027!');
        $passwordHash = Hash::make($password);

        $exam = $this->option('exam')
            ? Exam::query()->findOrFail((int) $this->option('exam'))
            : $this->ensureLoadTestExam($cacheService);

        $csvLines = ['username,password,exam_id'];

        for ($i = 1; $i <= $count; $i++) {
            $username = sprintf('LT%04d', $i);
            Participant::query()->updateOrCreate(
                ['username' => $username],
                [
                    'external_id' => 900000 + $i,
                    'registration_code' => sprintf('LT-REG-%04d', $i),
                    'password_hash' => $passwordHash,
                    'name' => "Peserta LoadTest {$i}",
                    'jenjang' => $exam->jenjang,
                    'bidang_lomba' => $exam->bidang_lomba,
                    'asal_sekolah' => 'SMAN Uji Beban',
                    'kabupaten_kota' => 'Kota Uji Beban',
                    'event_slug' => $exam->event_slug,
                    'event_exam_date' => now('Asia/Jakarta')->toDateString(),
                    'active_session_id' => null,
                    'session_expires_at' => null,
                ],
            );

            $csvLines[] = "{$username},{$password},{$exam->id}";
        }

        Storage::disk('local')->put('loadtest/credentials.csv', implode("\n", $csvLines)."\n");

        $this->info("Berhasil membuat {$count} peserta uji beban (LT0001..".sprintf('LT%04d', $count).") untuk ujian #{$exam->id}.");
        $this->info('Kredensial disimpan di: storage/app/loadtest/credentials.csv');

        return self::SUCCESS;
    }

    private function ensureLoadTestExam(ExamCacheService $cacheService): Exam
    {
        $exam = Exam::query()->updateOrCreate(
            [
                'event_slug' => 'osia-loadtest-2027',
                'jenjang' => 'SMA',
                'bidang_lomba' => 'Fisika',
            ],
            [
                'title' => 'Ujian Uji Beban OSIA 2027',
                'description' => 'Ujian sementara untuk pengujian beban k6.',
                'duration_minutes' => 90,
                'start_at' => now('Asia/Jakarta')->subMinutes(10),
                'end_at' => now('Asia/Jakarta')->addHours(4),
                'score_correct' => 4,
                'score_wrong' => -1,
                'score_empty' => 0,
                'shuffle_questions' => true,
                'shuffle_options' => true,
                'show_score' => false,
                'is_active' => true,
                'published_at' => now('Asia/Jakarta')->subMinutes(15),
            ],
        );

        if ($exam->questions()->count() === 0) {
            for ($qNum = 1; $qNum <= 10; $qNum++) {
                $q = $exam->questions()->create([
                    'order_number' => $qNum,
                    'question_text' => "Soal uji beban nomor {$qNum}: pilih jawaban yang paling tepat.",
                ]);
                foreach (['A', 'B', 'C', 'D'] as $label) {
                    $q->options()->create([
                        'label' => $label,
                        'option_text' => "Pilihan {$label} untuk soal {$qNum}",
                        'is_correct' => $label === 'A',
                    ]);
                }
            }
        }

        $cacheService->warm($exam);

        return $exam;
    }
}
