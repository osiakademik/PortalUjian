<?php

namespace Database\Seeders;

use App\Models\Exam;
use App\Models\Participant;
use App\Services\ExamCacheService;
use App\Services\GraphGeneratorService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class DemoExamSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $cacheService = app(ExamCacheService::class);
        $graphs = app(GraphGeneratorService::class);
        $eventSlug = 'olimpiade-sains-binjai-2027';

        // Generate & store scientific graphs/diagrams
        $vtGraphPath = 'questions/demo-grafik-vt.png';
        $circuitPath = 'questions/demo-rangkaian-listrik.png';
        $parabolaPath = 'questions/demo-grafik-parabola.png';

        Storage::disk('public')->put($vtGraphPath, $graphs->generateVelocityTimeGraph());
        Storage::disk('public')->put($circuitPath, $graphs->generateCircuitDiagram());
        Storage::disk('public')->put($parabolaPath, $graphs->generateParabolaGraph());

        $physics = Exam::query()->updateOrCreate(
            [
                'event_slug' => $eventSlug,
                'jenjang' => 'SMA',
                'bidang_lomba' => 'Fisika',
            ],
            [
                'title' => 'Olimpiade Sains Binjai 2027 — Fisika SMA',
                'description' => 'Babak Penyisihan Nasional bidang Fisika jenjang SMA/MA.',
                'instructions' => "1. Bacalah setiap soal dengan teliti sebelum memilih jawaban.\n2. Benar bernilai +4, salah -1, tidak diisi 0.\n3. Jawaban tersimpan otomatis ke server.\n4. Waktu ujian disinkronkan dengan waktu server (WIB).",
                'duration_minutes' => 90,
                'start_at' => now()->subMinutes(10),
                'end_at' => now()->addHours(4),
                'score_correct' => 4.00,
                'score_wrong' => -1.00,
                'score_empty' => 0.00,
                'shuffle_questions' => true,
                'shuffle_options' => true,
                'show_score' => true,
                'is_active' => true,
                'published_at' => now(),
            ],
        );

        $physicsQuestions = [
            [
                'order' => 1,
                'text' => 'Sebuah benda bermassa 2 kg bergerak lurus beraturan dengan kecepatan 5 m/s. Berapa energi kinetik benda tersebut?',
                'image' => null,
                'options' => [
                    ['A', '10 J', false],
                    ['B', '25 J', true],
                    ['C', '50 J', false],
                    ['D', '5 J', false],
                ],
            ],
            [
                'order' => 2,
                'text' => 'Hukum II Newton menyatakan bahwa percepatan suatu benda sebanding dengan resultan gaya yang bekerja padanya dan berbanding terbalik dengan...',
                'image' => null,
                'options' => [
                    ['A', 'Kecepatan', false],
                    ['B', 'Waktu tempuh', false],
                    ['C', 'Massa benda', true],
                    ['D', 'Energi potensial', false],
                ],
            ],
            [
                'order' => 3,
                'text' => 'Jika hambatan listrik sebesar 10 Ohm diberi tegangan 20 Volt, maka kuat arus yang mengalir adalah...',
                'image' => null,
                'options' => [
                    ['A', '0,5 A', false],
                    ['B', '2 A', true],
                    ['C', '10 A', false],
                    ['D', '200 A', false],
                ],
            ],
            [
                'order' => 4,
                'text' => 'Satuan SI untuk daya listrik adalah...',
                'image' => null,
                'options' => [
                    ['A', 'Joule', false],
                    ['B', 'Newton', false],
                    ['C', 'Watt', true],
                    ['D', 'Pascal', false],
                ],
            ],
            [
                'order' => 5,
                'text' => 'Cahaya merambat paling cepat di medium...',
                'image' => null,
                'options' => [
                    ['A', 'Kaca', false],
                    ['B', 'Air', false],
                    ['C', 'Ruang hampa', true],
                    ['D', 'Intan', false],
                ],
            ],
            [
                'order' => 6,
                'text' => 'Perhatikan grafik kecepatan terhadap waktu v(t) berikut! Berapakah jarak total yang ditempuh benda dari t = 0 hingga t = 8 detik?',
                'image' => $vtGraphPath,
                'options' => [
                    ['A', '80 m', false],
                    ['B', '100 m', false],
                    ['C', '120 m', true],
                    ['D', '160 m', false],
                ],
            ],
            [
                'order' => 7,
                'text' => 'Perhatikan gambar rangkaian listrik seri-paralel berikut! Diketahui R1 = 6 Ohm, R2 = 6 Ohm, R3 = 3 Ohm, dan tegangan sumber V = 12 V. Berapakah kuat arus total (I) yang keluar dari sumber?',
                'image' => $circuitPath,
                'options' => [
                    ['A', '1 A', false],
                    ['B', '2 A', true],
                    ['C', '3 A', false],
                    ['D', '4 A', false],
                ],
            ],
        ];

        $this->seedQuestionsIdempotent($physics, $physicsQuestions);
        $cacheService->warm($physics);

        $math = Exam::query()->updateOrCreate(
            [
                'event_slug' => $eventSlug,
                'jenjang' => 'SMA',
                'bidang_lomba' => 'Matematika',
            ],
            [
                'title' => 'Olimpiade Sains Binjai 2027 — Matematika SMA',
                'description' => 'Babak Penyisihan Nasional bidang Matematika jenjang SMA/MA.',
                'instructions' => "1. Dilarang menggunakan kalkulator.\n2. Benar bernilai +4, salah -1, tidak diisi 0.\n3. Periksa kembali jawaban sebelum menekan tombol selesai.",
                'duration_minutes' => 90,
                'start_at' => now()->subMinutes(10),
                'end_at' => now()->addHours(4),
                'score_correct' => 4.00,
                'score_wrong' => -1.00,
                'score_empty' => 0.00,
                'shuffle_questions' => true,
                'shuffle_options' => true,
                'show_score' => false,
                'is_active' => true,
                'published_at' => now(),
            ],
        );

        $mathQuestions = [
            [
                'order' => 1,
                'text' => 'Nilai dari 2^5 + 3^2 adalah...',
                'image' => null,
                'options' => [
                    ['A', '35', false],
                    ['B', '41', true],
                    ['C', '38', false],
                    ['D', '49', false],
                ],
            ],
            [
                'order' => 2,
                'text' => 'Jika f(x) = 3x - 4, maka nilai f(6) adalah...',
                'image' => null,
                'options' => [
                    ['A', '10', false],
                    ['B', '14', true],
                    ['C', '18', false],
                    ['D', '22', false],
                ],
            ],
            [
                'order' => 3,
                'text' => 'Jumlah sudut dalam sebuah segitiga pada bidang datar adalah...',
                'image' => null,
                'options' => [
                    ['A', '90 derajat', false],
                    ['B', '180 derajat', true],
                    ['C', '270 derajat', false],
                    ['D', '360 derajat', false],
                ],
            ],
            [
                'order' => 4,
                'text' => 'Perhatikan grafik fungsi kuadrat berikut! Grafik memotong sumbu-x di (1, 0) dan (3, 0) serta memiliki titik puncak di (2, -1). Persamaan fungsi kuadrat yang sesuai adalah...',
                'image' => $parabolaPath,
                'options' => [
                    ['A', 'y = x^2 - 4x + 3', true],
                    ['B', 'y = x^2 + 4x + 3', false],
                    ['C', 'y = -x^2 + 4x - 3', false],
                    ['D', 'y = x^2 - 2x - 3', false],
                ],
            ],
        ];

        $this->seedQuestionsIdempotent($math, $mathQuestions);
        $cacheService->warm($math);

        $passwordHash = Hash::make('password123');
        $names = [
            'Budi Santoso', 'Siti Rahma', 'Andi Pratama', 'Dewi Lestari', 'Rizky Hidayat',
            'Nadia Putri', 'Fajar Nugroho', 'Aulia Rahman', 'Dimas Saputra', 'Intan Permata',
        ];

        foreach ($names as $index => $name) {
            $num = $index + 1;
            $bidang = $num <= 5 ? 'Fisika' : 'Matematika';

            Participant::query()->updateOrCreate(
                ['external_id' => $num],
                [
                    'registration_code' => sprintf('OSI-20261220-DM%03d', $num),
                    'username' => sprintf('OSIA27%06d', $num),
                    'password_hash' => $passwordHash,
                    'name' => $name,
                    'jenjang' => 'SMA',
                    'bidang_lomba' => $bidang,
                    'asal_sekolah' => 'SMAN 1 Binjai',
                    'kabupaten_kota' => 'Kota Binjai',
                    'event_slug' => $eventSlug,
                    'event_exam_date' => '2027-01-30',
                ],
            );
        }
    }

    /**
     * @param  array<int, array{order: int, text: string, image: string|null, options: array<int, array{0: string, 1: string, 2: bool}>}>  $items
     */
    private function seedQuestionsIdempotent(Exam $exam, array $items): void
    {
        foreach ($items as $item) {
            $existing = $exam->questions()->where('order_number', $item['order'])->first();
            if ($existing) {
                if ($item['image'] !== null && $existing->image_path !== $item['image']) {
                    $existing->update(['image_path' => $item['image'], 'question_text' => $item['text']]);
                }

                continue;
            }

            $question = $exam->questions()->create([
                'order_number' => $item['order'],
                'question_text' => $item['text'],
                'image_path' => $item['image'],
            ]);

            foreach ($item['options'] as [$label, $text, $isCorrect]) {
                $question->options()->create([
                    'label' => $label,
                    'option_text' => $text,
                    'is_correct' => $isCorrect,
                ]);
            }
        }
    }
}
