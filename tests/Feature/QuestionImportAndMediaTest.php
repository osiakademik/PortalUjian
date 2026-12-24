<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Models\User;
use App\Services\ExamCacheService;
use App\Services\Import\SampleDocxBuilder;
use Dompdf\Dompdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QuestionImportAndMediaTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::query()->create([
            'name' => 'Admin Panitia',
            'email' => 'admin@osia.id',
            'role' => 'admin',
            'password' => Hash::make('AdminPass123!'),
        ]);
    }

    private function createExam(): Exam
    {
        return Exam::query()->create([
            'title' => 'Ujian Fisika Import Test',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 90,
            'start_at' => now()->subMinute(),
            'end_at' => now()->addHours(2),
            'score_correct' => 4,
            'score_wrong' => -1,
            'score_empty' => 0,
            'is_active' => true,
        ]);
    }

    public function test_sample_docx_download_returns_valid_zip_archive(): void
    {
        $admin = $this->createAdmin();
        $exam = $this->createExam();

        $res = $this->actingAs($admin, 'web')
            ->get(route('admin.exams.questions.import.sample-docx', $exam));

        $res->assertOk();
        $this->assertStringContainsString(
            'wordprocessingml.document',
            (string) $res->headers->get('Content-Type'),
        );
        $this->assertStringStartsWith('PK', (string) $res->getContent());
    }

    public function test_docx_import_extracts_embedded_graph_commits_and_serves_via_media_route(): void
    {
        Storage::fake('public');

        $admin = $this->createAdmin();
        $exam = $this->createExam();
        $cacheService = app(ExamCacheService::class);
        $cacheService->warm($exam);

        $docxBytes = app(SampleDocxBuilder::class)->build();
        $file = UploadedFile::fake()->createWithContent(
            'soal-fisika-grafik.docx',
            $docxBytes,
        );

        // Step 1: Preview
        $previewRes = $this->actingAs($admin, 'web')
            ->post(route('admin.exams.questions.import.preview', $exam), [
                'file' => $file,
            ]);

        $previewRes->assertOk()
            ->assertSee('grafik kecepatan terhadap waktu', false)
            ->assertSee('kecepatan tetap 15 m/s', false)
            ->assertSee('import-temp/', false);

        $html = $previewRes->getContent();
        preg_match('/name="token" value="([A-Za-z0-9]+)"/', $html, $tokenMatch);
        preg_match('/name="items\[0\]\[temp_image_path\]" value="([^"]+)"/', $html, $imgMatch);

        $this->assertNotEmpty($tokenMatch[1] ?? '');
        $this->assertNotEmpty($imgMatch[1] ?? '');

        $token = $tokenMatch[1];
        $tempImagePath = $imgMatch[1];

        // Step 2: Commit
        $commitRes = $this->actingAs($admin, 'web')
            ->post(route('admin.exams.questions.import.commit', $exam), [
                'token' => $token,
                'items' => [
                    0 => [
                        'include' => '1',
                        'question_text' => 'Perhatikan grafik v(t) berikut! Berapakah jarak total?',
                        'temp_image_path' => $tempImagePath,
                        'correct_label' => 'C',
                        'options' => [
                            ['label' => 'A', 'text' => '80 m'],
                            ['label' => 'B', 'text' => '100 m'],
                            ['label' => 'C', 'text' => '120 m'],
                            ['label' => 'D', 'text' => '160 m'],
                        ],
                    ],
                    1 => [
                        'include' => '1',
                        'question_text' => 'Benda bergerak 15 m/s selama 6 detik. Jarak?',
                        'correct_label' => 'C',
                        'options' => [
                            ['label' => 'A', 'text' => '45 m'],
                            ['label' => 'B', 'text' => '60 m'],
                            ['label' => 'C', 'text' => '90 m'],
                            ['label' => 'D', 'text' => '120 m'],
                        ],
                    ],
                ],
            ]);

        $commitRes->assertRedirect(route('admin.exams.questions.index', $exam));
        $this->assertFalse(Cache::has($cacheService->publicQuestionsKey($exam->id)));
        $this->assertSame(2, $exam->questions()->count());

        $firstQuestion = $exam->questions()->orderBy('order_number')->firstOrFail();
        $this->assertNotNull($firstQuestion->image_path);
        $this->assertStringStartsWith('questions/', $firstQuestion->image_path);
        Storage::disk('public')->assertExists($firstQuestion->image_path);

        // Media endpoint serves extracted PNG image
        $mediaRes = $this->get(route('media.show', ['path' => $firstQuestion->image_path]));
        $mediaRes->assertOk();
        $this->assertStringContainsString('image/png', (string) $mediaRes->headers->get('Content-Type'));

        // CBT Room includes /media/questions/... and never leaks is_correct
        $participant = Participant::query()->create([
            'external_id' => 777,
            'registration_code' => 'OSI-777',
            'username' => 'OSIA27000777',
            'password_hash' => password_hash('pass123', PASSWORD_BCRYPT, ['cost' => 4]),
            'name' => 'Peserta Grafik',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'asal_sekolah' => 'SMAN 1 Binjai',
            'kabupaten_kota' => 'Kota Binjai',
            'event_slug' => 'osia-2027',
        ]);

        $this->post('/login', ['username' => 'OSIA27000777', 'password' => 'pass123']);
        $session = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $participant->id,
            'started_at' => now(),
            'ends_at' => now()->addMinutes(90),
            'status' => 'in_progress',
            'seed' => 42,
        ]);

        $this->get(route('participant.exams.show', $session))
            ->assertOk()
            ->assertSee('/media/questions/', false)
            ->assertDontSee('is_correct');
    }

    public function test_pdf_import_parses_digital_pdf_questions(): void
    {
        Storage::fake('public');

        $admin = $this->createAdmin();
        $exam = $this->createExam();

        $dompdf = new Dompdf;
        $dompdf->loadHtml(<<<'HTML'
<!DOCTYPE html>
<html><body>
<p>1. Berapakah percepatan gravitasi standar di permukaan bumi?</p>
<p>A. 5,2 m/s2</p>
<p>B. 9,8 m/s2</p>
<p>C. 12,4 m/s2</p>
<p>D. 15,0 m/s2</p>
<p>Kunci: B</p>
<p>2. Satuan SI untuk gaya adalah?</p>
<p>A. Watt</p>
<p>B. Joule</p>
<p>C. Newton</p>
<p>D. Volt</p>
<p>Kunci: C</p>
</body></html>
HTML);
        $dompdf->render();
        $pdfBytes = $dompdf->output();

        $file = UploadedFile::fake()->createWithContent('bank-soal.pdf', $pdfBytes);

        $res = $this->actingAs($admin, 'web')
            ->post(route('admin.exams.questions.import.preview', $exam), [
                'file' => $file,
            ]);

        $res->assertOk()
            ->assertSee('percepatan gravitasi standar', false)
            ->assertSee('Satuan SI untuk gaya', false)
            ->assertSee('Terdeteksi <strong class="text-[#0077E6]">2 soal</strong>', false);
    }

    public function test_media_route_blocks_path_traversal(): void
    {
        $this->get('/media/../.env')->assertNotFound();
        $this->get('/media/questions/../../.env')->assertNotFound();
        $this->get('/media/other/secret.png')->assertNotFound();
    }
}
