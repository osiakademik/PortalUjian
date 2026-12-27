<?php

namespace Tests\Feature;

use App\Jobs\RecalculateExamScores;
use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Models\Question;
use App\Models\User;
use App\Services\ExamCacheService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExamHardeningAndBankTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role = User::ROLE_ADMIN, string $email = 'admin@osia.id'): User
    {
        return User::query()->create([
            'name' => ucfirst($role).' User',
            'email' => $email,
            'role' => $role,
            'is_active' => true,
            'password' => Hash::make('StrongPass123'),
        ]);
    }

    private function createParticipant(int $ext = 801): Participant
    {
        return Participant::query()->create([
            'external_id' => $ext,
            'registration_code' => "OSI-{$ext}",
            'username' => "OSIA27000{$ext}",
            'password_hash' => Hash::make('PesertaPass123'),
            'name' => "Peserta {$ext}",
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'asal_sekolah' => 'SMAN 1 Binjai',
            'kabupaten_kota' => 'Kota Binjai',
            'event_slug' => 'osia-2027',
        ]);
    }

    private function createExamWithQuestion(array $overrides = []): Exam
    {
        $exam = Exam::query()->create(array_merge([
            'title' => 'Ujian Fisika Test',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now('Asia/Jakarta')->addHour(),
            'end_at' => now('Asia/Jakarta')->addHours(3),
            'score_correct' => 4,
            'score_wrong' => -1,
            'score_empty' => 0,
            'shuffle_questions' => false,
            'shuffle_options' => false,
            'show_score' => false,
            'is_active' => true,
            'published_at' => null,
        ], $overrides));

        $q = $exam->questions()->create([
            'order_number' => 1,
            'question_text' => 'Berapa 2 + 2?',
        ]);
        $q->options()->create(['label' => 'A', 'option_text' => '3', 'is_correct' => false]);
        $q->options()->create(['label' => 'B', 'option_text' => '4', 'is_correct' => true]);

        return $exam;
    }

    public function test_exam_lifecycle_statuses_and_participant_visibility(): void
    {
        $participant = $this->createParticipant();

        $draft = Exam::query()->create([
            'title' => 'Draft Exam',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now('Asia/Jakarta')->subMinutes(10),
            'end_at' => now('Asia/Jakarta')->addHour(),
            'is_active' => true,
            'published_at' => null,
        ]);

        $scheduled = Exam::query()->create([
            'title' => 'Scheduled Exam',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now('Asia/Jakarta')->addHour(),
            'end_at' => now('Asia/Jakarta')->addHours(3),
            'is_active' => true,
            'published_at' => now(),
        ]);

        $ongoing = Exam::query()->create([
            'title' => 'Ongoing Exam',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now('Asia/Jakarta')->subMinutes(10),
            'end_at' => now('Asia/Jakarta')->addHour(),
            'is_active' => true,
            'published_at' => now(),
        ]);

        $finished = Exam::query()->create([
            'title' => 'Finished Exam',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now('Asia/Jakarta')->subHours(3),
            'end_at' => now('Asia/Jakarta')->subHour(),
            'is_active' => true,
            'published_at' => now(),
        ]);

        $this->assertSame('draft', $draft->lifecycleStatus());
        $this->assertSame('terjadwal', $scheduled->lifecycleStatus());
        $this->assertSame('berlangsung', $ongoing->lifecycleStatus());
        $this->assertSame('selesai', $finished->lifecycleStatus());

        // Participant cannot see or start draft exam
        $this->post('/login', [
            'username' => $participant->username,
            'password' => 'PesertaPass123',
        ])->assertRedirect('/dashboard');

        $this->get(route('participant.dashboard'))
            ->assertOk()
            ->assertDontSee('Draft Exam')
            ->assertSee('Ongoing Exam');

        $this->post(route('participant.exams.start', $draft))
            ->assertForbidden();
    }

    public function test_exam_locking_enforced_server_side_and_allows_title_and_time_extension(): void
    {
        $admin = $this->createUser();
        $exam = $this->createExamWithQuestion([
            'start_at' => now('Asia/Jakarta')->subMinutes(15),
            'end_at' => now('Asia/Jakarta')->addHour(),
            'published_at' => now()->subMinutes(20),
        ]);
        $q = $exam->questions()->firstOrFail();

        $this->assertTrue($exam->isLocked());

        // Mutating locked exam settings -> 403
        $this->actingAs($admin, 'web')->put(route('admin.exams.update', $exam), [
            'title' => $exam->title,
            'score_correct' => 10,
        ])->assertForbidden();

        // Adding, editing, deleting, importing questions -> 403
        $this->actingAs($admin, 'web')->post(route('admin.exams.questions.store', $exam), [
            'order_number' => 2,
            'question_text' => 'Baru',
            'correct_label' => 'A',
            'options' => [['label' => 'A', 'option_text' => '1'], ['label' => 'B', 'option_text' => '2']],
        ])->assertForbidden();

        $this->actingAs($admin, 'web')->put(route('admin.exams.questions.update', [$exam, $q]), [
            'order_number' => 1,
            'question_text' => 'Diubah',
            'correct_label' => 'A',
            'options' => [['label' => 'A', 'option_text' => '1'], ['label' => 'B', 'option_text' => '2']],
        ])->assertForbidden();

        $this->actingAs($admin, 'web')->delete(route('admin.exams.questions.destroy', [$exam, $q]))->assertForbidden();
        $this->actingAs($admin, 'web')->get(route('admin.exams.questions.import', $exam))->assertForbidden();

        // Extending end_at requires reason
        $newEnd = $exam->end_at->copy()->addMinutes(30)->timezone('Asia/Jakarta')->format('Y-m-d\TH:i');
        $this->actingAs($admin, 'web')->put(route('admin.exams.update', $exam), [
            'title' => 'Judul Diubah',
            'end_at' => $newEnd,
        ])->assertSessionHasErrors('extend_reason');

        // Title + extend_reason succeeds and logs audit
        $this->actingAs($admin, 'web')->put(route('admin.exams.update', $exam), [
            'title' => 'Judul Diubah',
            'end_at' => $newEnd,
            'extend_reason' => 'Gangguan server',
        ])->assertRedirect(route('admin.exams.index'));

        $this->assertSame('Judul Diubah', $exam->fresh()->title);
        $this->assertDatabaseHas('audit_logs', ['action' => 'exam_time_extended', 'auditable_id' => $exam->id]);
    }

    public function test_publish_validation_and_exam_schedule_weight_validation(): void
    {
        $admin = $this->createUser();

        // Invalid duration > window & score_correct <= 0
        $this->actingAs($admin, 'web')->post(route('admin.exams.store'), [
            'title' => 'Invalid Exam',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 180,
            'start_at' => now('Asia/Jakarta')->addHour()->format('Y-m-d\TH:i'),
            'end_at' => now('Asia/Jakarta')->addHours(2)->format('Y-m-d\TH:i'),
            'score_correct' => 0,
            'score_wrong' => -1,
            'score_empty' => 0,
        ])->assertSessionHasErrors(['duration_minutes', 'score_correct']);

        // Empty exam cannot be published
        $emptyExam = Exam::query()->create([
            'title' => 'Empty Exam',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now('Asia/Jakarta')->addHour(),
            'end_at' => now('Asia/Jakarta')->addHours(3),
            'score_correct' => 4,
            'score_wrong' => -1,
            'score_empty' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'web')
            ->post(route('admin.exams.publish', $emptyExam))
            ->assertSessionHasErrors('publish');

        $this->assertNull($emptyExam->fresh()->published_at);
    }

    public function test_question_validation_xss_sanitization_and_image_security(): void
    {
        Storage::fake('public');
        $admin = $this->createUser();
        $exam = $this->createExamWithQuestion();

        // XSS sanitization
        $this->actingAs($admin, 'web')->post(route('admin.exams.questions.store', $exam), [
            'order_number' => 2,
            'question_text' => '<p onclick="alert(1)">Hitung <b>2+2</b></p><script>alert("xss")</script>',
            'correct_label' => 'A',
            'options' => [
                ['label' => 'A', 'option_text' => '<i onmouseover="evil()">4</i>'],
                ['label' => 'B', 'option_text' => 'javascript:alert(1) 5'],
            ],
        ])->assertRedirect();

        $q = $exam->questions()->where('order_number', 2)->firstOrFail();
        $this->assertStringNotContainsString('<script>', $q->question_text);
        $this->assertStringNotContainsString('onclick', $q->question_text);
        $this->assertStringContainsString('<b>2+2</b>', $q->question_text);
        $this->assertStringNotContainsString('onmouseover', $q->options()->where('label', 'A')->first()->option_text);

        // Duplicate option text rejected
        $this->actingAs($admin, 'web')->post(route('admin.exams.questions.store', $exam), [
            'order_number' => 3,
            'question_text' => 'Soal duplikat opsi',
            'correct_label' => 'A',
            'options' => [
                ['label' => 'A', 'option_text' => 'Sama'],
                ['label' => 'B', 'option_text' => 'sama'],
            ],
        ])->assertSessionHasErrors('options');

        // Fake MIME (SVG disguised as PNG) rejected
        $svgFake = UploadedFile::fake()->createWithContent('evil.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->actingAs($admin, 'web')->post(route('admin.exams.questions.store', $exam), [
            'order_number' => 4,
            'question_text' => 'Soal SVG palsu',
            'image' => $svgFake,
            'correct_label' => 'A',
            'options' => [
                ['label' => 'A', 'option_text' => 'Opsi 1'],
                ['label' => 'B', 'option_text' => 'Opsi 2'],
            ],
        ])->assertSessionHasErrors('image');

        // Oversized (> 2MB) rejected
        $tooBig = UploadedFile::fake()->image('big.png', 100, 100)->size(2500);
        $this->actingAs($admin, 'web')->post(route('admin.exams.questions.store', $exam), [
            'order_number' => 5,
            'question_text' => 'Soal gambar besar',
            'image' => $tooBig,
            'correct_label' => 'A',
            'options' => [
                ['label' => 'A', 'option_text' => 'Opsi 1'],
                ['label' => 'B', 'option_text' => 'Opsi 2'],
            ],
        ])->assertSessionHasErrors('image');
    }

    public function test_answered_question_cannot_be_permanently_deleted(): void
    {
        $admin = $this->createUser();
        $participant = $this->createParticipant();
        $exam = $this->createExamWithQuestion();
        $q = $exam->questions()->firstOrFail();
        $opt = $q->options()->firstOrFail();

        $session = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $participant->id,
            'started_at' => now()->subMinutes(5),
            'ends_at' => now()->addMinutes(55),
            'status' => 'in_progress',
            'seed' => 1,
        ]);

        ExamAnswer::query()->create([
            'exam_session_id' => $session->id,
            'question_id' => $q->id,
            'question_option_id' => $opt->id,
        ]);

        $this->actingAs($admin, 'web')
            ->delete(route('admin.exams.questions.force-destroy', [$exam, $q->id]))
            ->assertForbidden();

        $this->assertDatabaseHas('questions', ['id' => $q->id]);
    }

    public function test_sample_docx_template_can_be_reimported_and_import_respects_limits(): void
    {
        Storage::fake('public');
        $admin = $this->createUser();
        $exam = $this->createExamWithQuestion();

        $dl = $this->actingAs($admin, 'web')->get(route('admin.exams.questions.import.sample-docx', $exam));
        $dl->assertOk();

        $tmpFile = tempnam(sys_get_temp_dir(), 'sample_').'.docx';
        file_put_contents($tmpFile, $dl->getContent());
        $uploaded = new UploadedFile($tmpFile, 'sample.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);

        $preview = $this->actingAs($admin, 'web')->post(route('admin.exams.questions.import.preview', $exam), [
            'file' => $uploaded,
        ]);
        $preview->assertOk()->assertSee('Preview Hasil Import');

        // Over 5 MB .docx rejected
        $bigDocx = UploadedFile::fake()->create('huge.docx', 5500, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $this->actingAs($admin, 'web')->post(route('admin.exams.questions.import.preview', $exam), [
            'file' => $bigDocx,
        ])->assertSessionHasErrors('file');

        @unlink($tmpFile);
    }

    public function test_key_correction_and_annulment_recalculate_scores_idempotently(): void
    {
        $admin = $this->createUser();
        $participant = $this->createParticipant();
        $exam = $this->createExamWithQuestion([
            'start_at' => now('Asia/Jakarta')->subMinutes(30),
            'end_at' => now('Asia/Jakarta')->addHour(),
            'published_at' => now()->subHour(),
        ]);
        $q = $exam->questions()->with('options')->firstOrFail();
        $optA = $q->options->firstWhere('label', 'A');
        $optB = $q->options->firstWhere('label', 'B');

        $submittedAt = now()->subMinutes(5);
        $session = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $participant->id,
            'started_at' => now()->subMinutes(20),
            'ends_at' => now()->addMinutes(40),
            'submitted_at' => $submittedAt,
            'correct_count' => 0,
            'wrong_count' => 1,
            'empty_count' => 0,
            'score' => -1.00,
            'status' => 'submitted',
            'seed' => 1,
        ]);

        ExamAnswer::query()->create([
            'exam_session_id' => $session->id,
            'question_id' => $q->id,
            'question_option_id' => $optA->id,
        ]);

        // Correct key from B to A
        $this->actingAs($admin, 'web')->post(route('admin.exams.corrections.key', $exam), [
            'question_id' => $q->id,
            'correct_option_id' => $optA->id,
            'reason' => 'Revisi kunci resmi',
        ])->assertRedirect();

        $session->refresh();
        $this->assertSame(1, $session->correct_count);
        $this->assertSame(0, $session->wrong_count);
        $this->assertEquals(4.00, $session->score);
        $this->assertSame($submittedAt->timestamp, $session->submitted_at->timestamp);

        // Idempotent check
        RecalculateExamScores::dispatchSync($exam->id);
        $this->assertEquals(4.00, $session->fresh()->score);

        // Audit log contains old/new option IDs and reason
        $log = AuditLog::query()->where('action', 'exam_key_corrected')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($optB->id, $log->details['old_correct_option_id']);
        $this->assertSame($optA->id, $log->details['new_correct_option_id']);

        // Annul mode: exclude
        $this->actingAs($admin, 'web')->post(route('admin.exams.corrections.annul', $exam), [
            'question_id' => $q->id,
            'annulment_mode' => Question::ANNUL_EXCLUDE,
            'reason' => 'Soal ambigu',
        ])->assertRedirect();

        $session->refresh();
        $this->assertSame(0, $session->correct_count);
        $this->assertSame(0, $session->wrong_count);
        $this->assertEquals(0.00, $session->score);

        // Annul mode: all_correct
        $this->actingAs($admin, 'web')->post(route('admin.exams.corrections.annul', $exam), [
            'question_id' => $q->id,
            'annulment_mode' => Question::ANNUL_ALL_CORRECT,
            'reason' => 'Bonus semua peserta',
        ])->assertRedirect();

        $this->assertEquals(4.00, $session->fresh()->score);
    }

    public function test_participant_payload_never_leaks_answer_keys(): void
    {
        $participant = $this->createParticipant();
        $exam = $this->createExamWithQuestion([
            'start_at' => now('Asia/Jakarta')->subMinutes(10),
            'end_at' => now('Asia/Jakarta')->addHour(),
            'published_at' => now()->subMinutes(15),
        ]);

        $publicQuestions = app(ExamCacheService::class)->getPublicQuestions($exam);
        $json = json_encode($publicQuestions);
        $this->assertStringNotContainsString('is_correct', $json);
        $this->assertStringNotContainsString('correct_option_id', $json);
        $this->assertStringNotContainsString('annulment_mode', $json);

        $this->post('/login', [
            'username' => $participant->username,
            'password' => 'PesertaPass123',
        ])->assertRedirect('/dashboard');

        $this->post(route('participant.exams.start', $exam))
            ->assertRedirect();

        $session = ExamSession::query()->firstOrFail();
        $response = $this->get(route('participant.exams.show', $session));

        $response->assertOk()
            ->assertDontSee('is_correct')
            ->assertDontSee('correct_option_id');
    }

    public function test_exam_duplication_and_item_analysis_and_panitia_403(): void
    {
        Storage::fake('public');
        $admin = $this->createUser();
        $panitia = $this->createUser(User::ROLE_PANITIA, 'panitia@osia.id');
        $participant = $this->createParticipant();

        Storage::disk('public')->put('questions/orig.png', 'fake-png-bytes');
        $exam = $this->createExamWithQuestion([
            'start_at' => now('Asia/Jakarta')->subMinutes(30),
            'end_at' => now('Asia/Jakarta')->addHour(),
            'published_at' => now()->subHour(),
        ]);
        $q = $exam->questions()->with('options')->firstOrFail();
        $q->update(['image_path' => 'questions/orig.png']);
        $optA = $q->options->firstWhere('label', 'A');

        // Duplicate exam
        $this->actingAs($admin, 'web')->post(route('admin.exams.duplicate', $exam))->assertRedirect();
        $copy = Exam::query()->where('title', $exam->title.' (Salinan)')->firstOrFail();
        $this->assertNull($copy->published_at);
        $copiedImg = $copy->questions()->firstOrFail()->image_path;
        $this->assertNotNull($copiedImg);
        $this->assertNotSame('questions/orig.png', $copiedImg);
        Storage::disk('public')->assertExists($copiedImg);

        // Create 1 submitted wrong answer -> 0% correct (< 20% = too_hard)
        $session = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $participant->id,
            'started_at' => now()->subMinutes(10),
            'ends_at' => now()->addMinutes(50),
            'submitted_at' => now(),
            'status' => 'submitted',
            'seed' => 1,
        ]);
        ExamAnswer::query()->create([
            'exam_session_id' => $session->id,
            'question_id' => $q->id,
            'question_option_id' => $optA->id,
        ]);

        $this->actingAs($admin, 'web')
            ->get(route('admin.exams.analysis', $exam))
            ->assertOk()
            ->assertSee('0.0%')
            ->assertSee('Terlalu Sulit');

        // Panitia rejected (403) on all new admin routes
        $this->actingAs($panitia, 'web')->post(route('admin.exams.publish', $copy))->assertForbidden();
        $this->actingAs($panitia, 'web')->post(route('admin.exams.duplicate', $exam))->assertForbidden();
        $this->actingAs($panitia, 'web')->get(route('admin.exams.analysis', $exam))->assertForbidden();
        $this->actingAs($panitia, 'web')->get(route('admin.exams.corrections.index', $exam))->assertForbidden();
        $this->actingAs($panitia, 'web')->get(route('admin.exams.questions.preview', $exam))->assertForbidden();
        $this->actingAs($panitia, 'web')->post(route('admin.exams.questions.duplicate', [$exam, $q]))->assertForbidden();
    }
}
