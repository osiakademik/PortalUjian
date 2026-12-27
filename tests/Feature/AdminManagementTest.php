<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Models\User;
use App\Services\ExamCacheService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminManagementTest extends TestCase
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

    public function test_admin_can_create_exam_manage_questions_and_invalidate_cache(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin, 'web')
            ->post(route('admin.exams.store'), [
                'title' => 'OSIA Fisika 2027',
                'event_slug' => 'osia-2027',
                'jenjang' => 'SMA',
                'bidang_lomba' => 'Fisika',
                'duration_minutes' => 90,
                'start_at' => now()->addHour()->format('Y-m-d\TH:i'),
                'end_at' => now()->addHours(3)->format('Y-m-d\TH:i'),
                'score_correct' => 4,
                'score_wrong' => -1,
                'score_empty' => 0,
                'shuffle_questions' => 1,
                'shuffle_options' => 1,
                'is_active' => 1,
            ])
            ->assertRedirect();

        $exam = Exam::query()->firstOrFail();

        // Warm cache first
        $cacheService = app(ExamCacheService::class);
        $cacheService->warm($exam);
        $this->assertTrue(Cache::has($cacheService->publicQuestionsKey($exam->id)));

        // Adding a question invalidates cache
        $this->actingAs($admin, 'web')
            ->post(route('admin.exams.questions.store', $exam), [
                'order_number' => 1,
                'question_text' => 'Siapa penemu hukum gravitasi?',
                'correct_label' => 'B',
                'options' => [
                    ['label' => 'A', 'option_text' => 'Einstein'],
                    ['label' => 'B', 'option_text' => 'Newton'],
                    ['label' => 'C', 'option_text' => 'Tesla'],
                    ['label' => 'D', 'option_text' => 'Faraday'],
                ],
            ])
            ->assertRedirect(route('admin.exams.questions.index', $exam));

        $this->assertFalse(Cache::has($cacheService->publicQuestionsKey($exam->id)));
        $this->assertSame(1, $exam->questions()->count());
        $this->assertSame(4, $exam->questions()->first()->options()->count());
    }

    public function test_admin_force_finish_and_export_csv_and_pdf(): void
    {
        $admin = $this->createAdmin();

        $exam = Exam::query()->create([
            'title' => 'Ujian Export Test',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now()->subMinute(),
            'end_at' => now()->addHour(),
            'score_correct' => 4,
            'score_wrong' => -1,
            'score_empty' => 0,
            'is_active' => true,
        ]);

        $q = $exam->questions()->create(['order_number' => 1, 'question_text' => 'Q1']);
        $correct = $q->options()->create(['label' => 'A', 'option_text' => 'Benar', 'is_correct' => true]);
        $wrong = $q->options()->create(['label' => 'B', 'option_text' => 'Salah', 'is_correct' => false]);

        $p1 = Participant::query()->create([
            'external_id' => 1, 'registration_code' => 'R1', 'username' => 'U1',
            'password_hash' => Hash::make('x'), 'name' => 'Juara Satu',
            'jenjang' => 'SMA', 'bidang_lomba' => 'Fisika', 'asal_sekolah' => 'SMA 1',
            'kabupaten_kota' => 'Binjai', 'event_slug' => 'osia-2027',
        ]);
        $p2 = Participant::query()->create([
            'external_id' => 2, 'registration_code' => 'R2', 'username' => 'U2',
            'password_hash' => Hash::make('x'), 'name' => 'Juara Dua',
            'jenjang' => 'SMA', 'bidang_lomba' => 'Fisika', 'asal_sekolah' => 'SMA 2',
            'kabupaten_kota' => 'Binjai', 'event_slug' => 'osia-2027',
        ]);

        $s1 = ExamSession::query()->create([
            'exam_id' => $exam->id, 'participant_id' => $p1->id,
            'started_at' => now(), 'ends_at' => now()->addHour(),
            'status' => 'in_progress', 'seed' => 1,
        ]);
        $s1->answers()->create([
            'question_id' => $q->id, 'question_option_id' => $correct->id, 'is_doubtful' => false, 'updated_at' => now(),
        ]);

        $s2 = ExamSession::query()->create([
            'exam_id' => $exam->id, 'participant_id' => $p2->id,
            'started_at' => now(), 'ends_at' => now()->addHour(),
            'submitted_at' => now(), 'correct_count' => 0, 'wrong_count' => 1, 'empty_count' => 0,
            'score' => -1.00, 'status' => 'submitted', 'seed' => 2,
        ]);

        // Force finish s1
        $this->actingAs($admin, 'web')
            ->post(route('admin.sessions.force-finish', $s1), [
                'reason' => 'Selesaikan paksa untuk uji rekap',
                'confirm_username' => $p1->username,
            ])
            ->assertRedirect();

        $this->assertSame('force_finished', $s1->fresh()->status);
        $this->assertEquals(4.00, $s1->fresh()->score);

        // Ranking page shows Juara Satu before Juara Dua
        $this->actingAs($admin, 'web')
            ->get(route('admin.results'))
            ->assertOk()
            ->assertSeeInOrder(['Juara Satu', 'Juara Dua']);

        // CSV Export
        $csvRes = $this->actingAs($admin, 'web')->get(route('admin.results.export.csv'));
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));
        $this->assertStringContainsString('Juara Satu', $csvRes->streamedContent());

        // PDF Export
        $pdfRes = $this->actingAs($admin, 'web')->get(route('admin.results.export.pdf'));
        $pdfRes->assertOk();
        $this->assertSame('application/pdf', $pdfRes->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', (string) $pdfRes->getContent());
    }
}
