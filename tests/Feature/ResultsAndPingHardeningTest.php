<?php

namespace Tests\Feature;

use App\Jobs\ExportResultsPdfJob;
use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamSession;
use App\Models\ExportJob;
use App\Models\Participant;
use App\Models\User;
use App\Services\RankingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResultsAndPingHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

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

    private function createParticipant(int $ext, array $overrides = []): Participant
    {
        return Participant::query()->create(array_merge([
            'external_id' => $ext,
            'registration_code' => "OSI-{$ext}",
            'username' => "OSIA2700{$ext}",
            'password_hash' => Hash::make('PesertaPass123'),
            'name' => "Peserta {$ext}",
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'asal_sekolah' => 'SMAN 1 Binjai',
            'kabupaten_kota' => 'Kota Binjai',
            'event_slug' => 'osia-2027',
        ], $overrides));
    }

    private function createExam(array $overrides = []): Exam
    {
        $exam = Exam::query()->create(array_merge([
            'title' => 'Ujian Fisika Rekap',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now()->subHours(2),
            'end_at' => now()->subMinute(),
            'score_correct' => 4,
            'score_wrong' => -1,
            'score_empty' => 0,
            'is_active' => true,
            'published_at' => now()->subHours(3),
        ], $overrides));

        $q = $exam->questions()->create(['order_number' => 1, 'question_text' => 'Q1']);
        $q->options()->create(['label' => 'A', 'option_text' => 'Benar', 'is_correct' => true]);
        $q->options()->create(['label' => 'B', 'option_text' => 'Salah', 'is_correct' => false]);

        return $exam;
    }

    public function test_participant_ping_syncs_extra_time_enforces_ownership_and_login_ip(): void
    {
        $now = Carbon::create(2027, 1, 30, 10, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($now);

        $admin = $this->createUser(User::ROLE_ADMIN, 'admin@osia.id');
        $panitia = $this->createUser(User::ROLE_PANITIA, 'panitia@osia.id');
        $exam = $this->createExam([
            'start_at' => $now->copy()->subMinutes(10),
            'end_at' => $now->copy()->addHours(2),
        ]);

        $p1 = $this->createParticipant(101);
        $p2 = $this->createParticipant(102);

        $s1 = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $p1->id,
            'started_at' => $now->copy()->subMinutes(5),
            'ends_at' => $now->copy()->addMinutes(55),
            'status' => 'in_progress',
            'seed' => 1,
        ]);
        $s2 = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $p2->id,
            'started_at' => $now->copy()->subMinutes(5),
            'ends_at' => $now->copy()->addMinutes(55),
            'status' => 'submitted',
            'submitted_at' => $now,
            'seed' => 2,
        ]);

        // Login p1 records IP and User-Agent
        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40', 'HTTP_USER_AGENT' => 'OSIA-Browser/1.0'])
            ->post('/login', ['username' => $p1->username, 'password' => 'PesertaPass123'])
            ->assertRedirect('/dashboard');

        $p1->refresh();
        $this->assertSame('10.20.30.40', $p1->last_login_ip);
        $this->assertSame('OSIA-Browser/1.0', $p1->last_login_user_agent);

        // Ping s1: <= 3 queries, no keys
        DB::enableQueryLog();
        $pingRes = $this->postJson(route('participant.exams.ping', $s1));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $pingRes->assertOk()
            ->assertJson(['status' => 'in_progress', 'is_finished' => false]);
        $this->assertLessThanOrEqual(3, count($queries), 'Ping queries: '.count($queries));
        $this->assertStringNotContainsString('is_correct', $pingRes->getContent());
        $oldEndsAtMs = $pingRes->json('ends_at_ms');

        // Another participant cannot ping s2 -> 404
        $this->postJson(route('participant.exams.ping', $s2))->assertNotFound();

        // Admin adds 10 minutes -> next ping returns updated ends_at_ms
        $s1->update(['extra_seconds' => 600]);
        $pingAfter = $this->postJson(route('participant.exams.ping', $s1))->assertOk();
        $this->assertSame($oldEndsAtMs + 600000, $pingAfter->json('ends_at_ms'));

        // Ping on finished session returns is_finished=true
        $this->post('/logout');
        $this->post('/login', ['username' => $p2->username, 'password' => 'PesertaPass123']);
        $this->postJson(route('participant.exams.ping', $s2))
            ->assertOk()
            ->assertJson(['status' => 'submitted', 'is_finished' => true]);

        // Monitoring detail: IP visible to admin, hidden from panitia
        $this->actingAs($admin, 'web')
            ->getJson(route('admin.monitoring.detail', $p1))
            ->assertOk()
            ->assertJsonPath('participant.last_login_ip', '10.20.30.40');

        $panitiaDetail = $this->actingAs($panitia, 'web')
            ->getJson(route('admin.monitoring.detail', $p1))
            ->assertOk();
        $this->assertArrayNotHasKey('last_login_ip', $panitiaDetail->json('participant'));
    }

    public function test_ranking_tie_breaks_city_rank_and_absent_tab(): void
    {
        $exam = $this->createExam();
        $base = now()->subHour();

        // Three tied on score=40, correct=10, duration=600s, submitted=base+10m -> all rank 1! Next is rank 4!
        $p1 = $this->createParticipant(201, ['name' => 'Satu A', 'kabupaten_kota' => 'Medan']);
        $p2 = $this->createParticipant(202, ['name' => 'Satu B', 'kabupaten_kota' => 'Medan']);
        $p3 = $this->createParticipant(203, ['name' => 'Satu C', 'kabupaten_kota' => 'Binjai']);
        $p4 = $this->createParticipant(204, ['name' => 'Empat D', 'kabupaten_kota' => 'Medan']);
        $pAbsent = $this->createParticipant(205, ['name' => 'Tidak Hadir']);
        $pInProg = $this->createParticipant(206, ['name' => 'Masih Mengerjakan']);

        $s1 = ExamSession::query()->create(['exam_id' => $exam->id, 'participant_id' => $p1->id, 'started_at' => $base, 'ends_at' => $base->copy()->addHour(), 'submitted_at' => $base->copy()->addMinutes(10), 'correct_count' => 10, 'wrong_count' => 0, 'empty_count' => 0, 'score' => 40, 'status' => 'submitted', 'seed' => 1]);
        $s2 = ExamSession::query()->create(['exam_id' => $exam->id, 'participant_id' => $p2->id, 'started_at' => $base, 'ends_at' => $base->copy()->addHour(), 'submitted_at' => $base->copy()->addMinutes(10), 'correct_count' => 10, 'wrong_count' => 0, 'empty_count' => 0, 'score' => 40, 'status' => 'submitted', 'seed' => 2]);
        $s3 = ExamSession::query()->create(['exam_id' => $exam->id, 'participant_id' => $p3->id, 'started_at' => $base, 'ends_at' => $base->copy()->addHour(), 'submitted_at' => $base->copy()->addMinutes(10), 'correct_count' => 10, 'wrong_count' => 0, 'empty_count' => 0, 'score' => 40, 'status' => 'submitted', 'seed' => 3]);
        // Same score=40, correct=10, but slower duration (20m) -> rank 4 overall, rank 3 in Medan
        $s4 = ExamSession::query()->create(['exam_id' => $exam->id, 'participant_id' => $p4->id, 'started_at' => $base, 'ends_at' => $base->copy()->addHour(), 'submitted_at' => $base->copy()->addMinutes(20), 'correct_count' => 10, 'wrong_count' => 0, 'empty_count' => 0, 'score' => 40, 'status' => 'submitted', 'seed' => 4]);
        // In progress -> not ranked
        $sInProg = ExamSession::query()->create(['exam_id' => $exam->id, 'participant_id' => $pInProg->id, 'started_at' => $base, 'ends_at' => $base->copy()->addHour(), 'status' => 'in_progress', 'seed' => 5]);

        $rankMap = app(RankingService::class)->getRankMap($exam);

        $this->assertSame(1, $rankMap[$s1->id]['rank']);
        $this->assertSame(1, $rankMap[$s2->id]['rank']);
        $this->assertSame(1, $rankMap[$s3->id]['rank']);
        $this->assertSame(4, $rankMap[$s4->id]['rank']);
        $this->assertSame(3, $rankMap[$s4->id]['city_rank']); // Medan: p1=1, p2=1, p4=3
        $this->assertSame(1, $rankMap[$s3->id]['city_rank']); // Binjai: p3=1
        $this->assertArrayNotHasKey($sInProg->id, $rankMap);

        $admin = $this->createUser();
        $this->actingAs($admin, 'web')
            ->get(route('admin.results', ['exam_id' => $exam->id, 'tab' => 'absent']))
            ->assertOk()
            ->assertSee('Tidak Hadir')
            ->assertDontSee('Satu A');
    }

    public function test_finalization_locks_corrections_and_toggle_score_and_reopen_works(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN, 'admin@osia.id');
        $panitia = $this->createUser(User::ROLE_PANITIA, 'panitia@osia.id');
        $exam = $this->createExam();
        $q = $exam->questions()->with('options')->firstOrFail();
        $optB = $q->options->firstWhere('label', 'B');

        $p1 = $this->createParticipant(301);
        $s1 = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $p1->id,
            'started_at' => now()->subMinutes(30),
            'ends_at' => now()->subMinutes(5),
            'submitted_at' => now()->subMinutes(10),
            'correct_count' => 1,
            'wrong_count' => 0,
            'empty_count' => 0,
            'score' => 4,
            'status' => 'submitted',
            'seed' => 1,
        ]);

        // Toggle score rejected before finalization
        $this->actingAs($admin, 'web')
            ->post(route('admin.exams.toggle-score', $exam))
            ->assertSessionHasErrors('show_score');

        // Panitia cannot view detail or finalize
        $this->actingAs($panitia, 'web')->get(route('admin.results.show', $s1))->assertForbidden();
        $this->actingAs($panitia, 'web')->post(route('admin.exams.finalize', $exam))->assertForbidden();

        // Finalize succeeds
        $this->actingAs($admin, 'web')->post(route('admin.exams.finalize', $exam))->assertRedirect();
        $this->assertTrue($exam->fresh()->isResultsFinalized());
        $this->assertSame(1, $s1->fresh()->final_rank);

        // Toggle score allowed after finalization
        $this->actingAs($admin, 'web')->post(route('admin.exams.toggle-score', $exam))->assertRedirect();
        $this->assertTrue($exam->fresh()->show_score);

        // Key correction blocked (403) while finalized
        $this->actingAs($admin, 'web')->post(route('admin.exams.corrections.key', $exam), [
            'question_id' => $q->id,
            'correct_option_id' => $optB->id,
            'reason' => 'Coba ubah saat final',
        ])->assertForbidden();

        // Reopen finalization requires reason
        $this->actingAs($admin, 'web')->post(route('admin.exams.reopen-finalization', $exam), ['reason' => 'x'])
            ->assertSessionHasErrors('reason');

        $this->actingAs($admin, 'web')->post(route('admin.exams.reopen-finalization', $exam), [
            'reason' => 'Perlu koreksi kunci soal #1',
        ])->assertRedirect();

        $this->assertFalse($exam->fresh()->isResultsFinalized());

        // Now key correction works
        $this->actingAs($admin, 'web')->post(route('admin.exams.corrections.key', $exam), [
            'question_id' => $q->id,
            'correct_option_id' => $optB->id,
            'reason' => 'Koreksi resmi',
        ])->assertRedirect();

        // Detail page accessible by admin & logged in audit log
        $this->actingAs($admin, 'web')->get(route('admin.results.show', $s1))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'result_detail_viewed', 'auditable_id' => $s1->id]);
    }

    public function test_csv_formula_guard_pdf_queue_over_300_cleanup_and_query_budget(): void
    {
        Queue::fake();
        Storage::fake('local');

        $admin = $this->createUser(User::ROLE_ADMIN, 'admin@osia.id');
        $otherPanitia = $this->createUser(User::ROLE_PANITIA, 'other@osia.id');
        $exam = $this->createExam();

        // Create 305 finalized sessions to trigger queued PDF export & test query budget
        $now = now()->subMinutes(10);
        for ($i = 1; $i <= 305; $i++) {
            $p = $this->createParticipant(1000 + $i, [
                'name' => $i === 1 ? '=HYPERLINK("evil")' : "Peserta {$i}",
            ]);
            ExamSession::query()->create([
                'exam_id' => $exam->id,
                'participant_id' => $p->id,
                'started_at' => $now->copy()->subMinutes(30),
                'ends_at' => $now->copy()->addMinutes(30),
                'submitted_at' => $now,
                'correct_count' => $i % 5,
                'wrong_count' => 1,
                'empty_count' => 0,
                'score' => ($i % 5) * 4 - 1,
                'status' => 'submitted',
                'seed' => $i,
            ]);
        }

        // Page query count <= 10 for 50 rows
        DB::enableQueryLog();
        $this->actingAs($admin, 'web')->get(route('admin.results', ['exam_id' => $exam->id, 'per_page' => 50]))->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertLessThanOrEqual(10, count($queries), 'Results page queries: '.count($queries));

        // CSV export formula injection guard + filename includes sementara
        $csvRes = $this->actingAs($admin, 'web')->get(route('admin.results.export.csv', ['exam_id' => $exam->id]));
        $csvRes->assertOk();
        $this->assertStringContainsString('sementara.csv', (string) $csvRes->headers->get('content-disposition'));
        $this->assertStringContainsString("'=HYPERLINK(\"\"evil\"\")", $csvRes->streamedContent());

        // PDF > 300 rows dispatches ExportResultsPdfJob
        $this->actingAs($admin, 'web')->get(route('admin.results.export.pdf', ['exam_id' => $exam->id]))->assertRedirect();
        Queue::assertPushed(ExportResultsPdfJob::class);

        // Only owner/admin can download export job
        $ej = ExportJob::query()->firstOrFail();
        Storage::disk('local')->put('exports/test.pdf', '%PDF-1.4 test');
        $ej->update(['status' => 'done', 'path' => 'exports/test.pdf', 'finished_at' => now()]);

        $this->actingAs($otherPanitia, 'web')->get(route('admin.results.exports.download', $ej))->assertForbidden();
        $this->actingAs($admin, 'web')->get(route('admin.results.exports.download', $ej))->assertOk();

        // Cleanup > 24h old export files
        $ej->update(['created_at' => now()->subHours(25)]);
        $this->artisan('exports:clean')->assertExitCode(0);
        Storage::disk('local')->assertMissing('exports/test.pdf');
        $this->assertDatabaseMissing('export_jobs', ['id' => $ej->id]);
    }
}
