<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MonitoringHardeningTest extends TestCase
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

    private function createExam(array $overrides = []): Exam
    {
        $exam = Exam::query()->create(array_merge([
            'title' => 'Ujian Monitoring Test',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now()->subMinutes(10),
            'end_at' => now()->addHours(2),
            'score_correct' => 4,
            'score_wrong' => -1,
            'score_empty' => 0,
            'is_active' => true,
            'published_at' => now()->subMinutes(15),
        ], $overrides));

        $q = $exam->questions()->create(['order_number' => 1, 'question_text' => 'Q1']);
        $q->options()->create(['label' => 'A', 'option_text' => 'Opsi A', 'is_correct' => true]);
        $q->options()->create(['label' => 'B', 'option_text' => 'Opsi B', 'is_correct' => false]);

        return $exam;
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

    public function test_access_matrix_for_monitoring_routes_and_actions(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN, 'admin@osia.id');
        $panitia = $this->createUser(User::ROLE_PANITIA, 'panitia@osia.id');
        $exam = $this->createExam();
        $participant = $this->createParticipant(901, ['active_session_id' => 'lock-901']);
        $session = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $participant->id,
            'started_at' => now()->subMinutes(5),
            'ends_at' => now()->addMinutes(55),
            'status' => 'in_progress',
            'seed' => 1,
        ]);

        // Guest -> redirect to admin login
        $this->get(route('admin.monitoring'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.monitoring.data'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.monitoring.export.csv'))->assertRedirect(route('admin.login'));

        // Participant -> rejected
        $this->actingAs($participant, 'participant')
            ->get(route('admin.monitoring'))
            ->assertRedirect(route('admin.login'));

        // Panitia -> GET allowed, all mutations 403
        $this->actingAs($panitia, 'web')->get(route('admin.monitoring'))->assertOk();
        $this->actingAs($panitia, 'web')->get(route('admin.monitoring.data'))->assertOk();
        $this->actingAs($panitia, 'web')->get(route('admin.monitoring.detail', $participant))->assertOk();
        $this->actingAs($panitia, 'web')->get(route('admin.monitoring.export.csv'))->assertOk();

        $this->actingAs($panitia, 'web')->post(route('admin.participants.reset-session', $participant), ['reason' => 'Alasan panitia'])->assertForbidden();
        $this->actingAs($panitia, 'web')->post(route('admin.sessions.force-finish', $session), ['reason' => 'Alasan panitia', 'confirm_username' => $participant->username])->assertForbidden();
        $this->actingAs($panitia, 'web')->post(route('admin.sessions.add-time', $session), ['minutes' => 10, 'reason' => 'Alasan panitia'])->assertForbidden();
        $this->actingAs($panitia, 'web')->post(route('admin.monitoring.bulk-add-time'), ['exam_id' => $exam->id, 'minutes' => 10, 'reason' => 'Alasan panitia'])->assertForbidden();

        // Admin -> allowed
        $this->actingAs($admin, 'web')->get(route('admin.monitoring'))->assertOk();
    }

    public function test_connection_status_thresholds_and_json_security_and_no_n_plus_one(): void
    {
        $now = Carbon::create(2027, 1, 30, 10, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($now);

        $admin = $this->createUser();
        $exam = $this->createExam([
            'start_at' => $now->copy()->subMinutes(10),
            'end_at' => $now->copy()->addHours(2),
        ]);

        // Online (< 30s), Unstable (30-90s), Offline (> 90s), Locked
        $pOnline = $this->createParticipant(1, ['name' => 'A Online', 'asal_sekolah' => 'SMA A']);
        $pUnstable = $this->createParticipant(2, ['name' => 'B Unstable', 'asal_sekolah' => 'SMA B']);
        $pOffline = $this->createParticipant(3, ['name' => 'C Offline', 'asal_sekolah' => 'SMA C']);
        $pLocked = $this->createParticipant(4, ['name' => 'D Locked', 'active_session_id' => 'lock-4']);

        ExamSession::query()->create(['exam_id' => $exam->id, 'participant_id' => $pOnline->id, 'started_at' => $now->copy()->subMinutes(5), 'ends_at' => $now->copy()->addMinutes(55), 'last_seen_at' => $now->copy()->subSeconds(10), 'status' => 'in_progress', 'seed' => 1]);
        ExamSession::query()->create(['exam_id' => $exam->id, 'participant_id' => $pUnstable->id, 'started_at' => $now->copy()->subMinutes(5), 'ends_at' => $now->copy()->addMinutes(55), 'last_seen_at' => $now->copy()->subSeconds(45), 'status' => 'in_progress', 'seed' => 2]);
        ExamSession::query()->create(['exam_id' => $exam->id, 'participant_id' => $pOffline->id, 'started_at' => $now->copy()->subMinutes(5), 'ends_at' => $now->copy()->addMinutes(55), 'last_seen_at' => $now->copy()->subSeconds(120), 'status' => 'in_progress', 'seed' => 3]);

        // Create 46 more participants -> 50 rows total to verify query count (no N+1)
        for ($i = 5; $i <= 50; $i++) {
            $p = $this->createParticipant(100 + $i, ['name' => "Peserta {$i}"]);
            ExamSession::query()->create(['exam_id' => $exam->id, 'participant_id' => $p->id, 'started_at' => $now->copy()->subMinutes(5), 'ends_at' => $now->copy()->addMinutes(55), 'last_seen_at' => $now->copy()->subSeconds(5), 'status' => 'in_progress', 'seed' => $i]);
        }

        DB::enableQueryLog();
        $res = $this->actingAs($admin, 'web')->getJson(route('admin.monitoring.data', ['per_page' => 50]));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $res->assertOk();
        $this->assertLessThanOrEqual(15, count($queries), 'Too many queries: '.count($queries));

        $json = $res->getContent();
        $this->assertStringNotContainsString('password_hash', $json);
        $this->assertStringNotContainsString('is_correct', $json);

        $rows = collect($res->json('rows'))->keyBy('username');
        $this->assertSame('online', $rows[$pOnline->username]['connection_status']);
        $this->assertSame('unstable', $rows[$pUnstable->username]['connection_status']);
        $this->assertSame('offline', $rows[$pOffline->username]['connection_status']);
        $this->assertSame('locked', $rows[$pLocked->username]['connection_status']);

        $summary = $res->json('summary');
        $this->assertSame(50, $summary['total']);
        $this->assertSame(1, $summary['not_started']);
        $this->assertSame(49, $summary['in_progress']);
        $this->assertSame(47, $summary['online']);
        $this->assertSame(1, $summary['offline']);
        $this->assertSame(1, $summary['locked']);

        // Wildcard escape in search (% should not match everything)
        $wildcardRes = $this->actingAs($admin, 'web')->getJson(route('admin.monitoring.data', ['q' => '%']));
        $wildcardRes->assertOk();
        $this->assertSame(0, $wildcardRes->json('summary.total'));
    }

    public function test_reset_session_and_force_finish_safeguards(): void
    {
        $admin = $this->createUser();
        $exam = $this->createExam();
        $participant = $this->createParticipant(501, ['active_session_id' => 'lock-501']);
        $session = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $participant->id,
            'started_at' => now()->subMinutes(10),
            'ends_at' => now()->addMinutes(50),
            'status' => 'in_progress',
            'seed' => 1,
        ]);

        // Reset requires reason
        $this->actingAs($admin, 'web')->post(route('admin.participants.reset-session', $participant), ['reason' => 'abc'])->assertSessionHasErrors('reason');
        $this->actingAs($admin, 'web')->post(route('admin.participants.reset-session', $participant), ['reason' => 'Perangkat hang'])->assertRedirect();
        $this->assertNull($participant->fresh()->active_session_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'participant_session_reset', 'auditable_id' => $participant->id]);

        // Idempotent second call
        $this->actingAs($admin, 'web')->post(route('admin.participants.reset-session', $participant), ['reason' => 'Ulang'])->assertRedirect();

        // Force finish requires confirm_username and reason
        $this->actingAs($admin, 'web')->post(route('admin.sessions.force-finish', $session), [
            'reason' => 'Waktu habis',
            'confirm_username' => 'SALAH',
        ])->assertSessionHasErrors('confirm_username');

        $this->actingAs($admin, 'web')->post(route('admin.sessions.force-finish', $session), [
            'reason' => 'Pelanggaran aturan',
            'confirm_username' => $participant->username,
        ])->assertRedirect();

        $this->assertSame('force_finished', $session->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'session_force_finished', 'auditable_id' => $session->id]);

        // Second force finish rejected because already finished
        $this->actingAs($admin, 'web')->post(route('admin.sessions.force-finish', $session), [
            'reason' => 'Ulang lagi',
            'confirm_username' => $participant->username,
        ])->assertSessionHasErrors('session');
    }

    public function test_add_time_and_bulk_add_time_extend_server_deadline(): void
    {
        $now = Carbon::create(2027, 1, 30, 10, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($now);

        $admin = $this->createUser();
        $exam = $this->createExam([
            'start_at' => $now->copy()->subMinutes(60),
            'end_at' => $now->copy()->addHours(2),
        ]);
        $q = $exam->questions()->with('options')->firstOrFail();
        $optA = $q->options->firstWhere('label', 'A');

        $p1 = $this->createParticipant(601, ['asal_sekolah' => 'SMA Alpha']);
        $p2 = $this->createParticipant(602, ['asal_sekolah' => 'SMA Beta']);

        // p1 session ends in 5 minutes
        $s1 = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $p1->id,
            'started_at' => $now->copy()->subMinutes(55),
            'ends_at' => $now->copy()->addMinutes(5),
            'status' => 'in_progress',
            'seed' => 1,
        ]);
        $s2 = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $p2->id,
            'started_at' => $now->copy()->subMinutes(55),
            'ends_at' => $now->copy()->addMinutes(5),
            'status' => 'submitted',
            'seed' => 2,
        ]);

        // Reject > 60 minutes
        $this->actingAs($admin, 'web')->post(route('admin.sessions.add-time', $s1), [
            'minutes' => 61,
            'reason' => 'Terlalu lama',
        ])->assertSessionHasErrors('minutes');

        // Reject for already submitted session
        $this->actingAs($admin, 'web')->post(route('admin.sessions.add-time', $s2), [
            'minutes' => 10,
            'reason' => 'Sudah selesai',
        ])->assertSessionHasErrors('session');

        // Add 10 minutes to s1 -> effective deadline = +15 minutes from $now
        $this->actingAs($admin, 'web')->post(route('admin.sessions.add-time', $s1), [
            'minutes' => 10,
            'reason' => 'Gangguan listrik',
        ])->assertRedirect();

        $this->assertSame(600, $s1->fresh()->extra_seconds);
        $this->assertDatabaseHas('audit_logs', ['action' => 'session_time_added', 'auditable_id' => $s1->id]);

        // Login as p1 and advance time to +8 minutes (past normal +5m, before effective +15m)
        $this->post('/login', ['username' => $p1->username, 'password' => 'PesertaPass123']);
        Carbon::setTestNow($now->copy()->addMinutes(8));

        $this->postJson(route('participant.exams.answers', $s1), [
            'question_id' => $q->id,
            'question_option_id' => $optA->id,
        ])->assertOk();

        // Advance past effective +15m -> rejected!
        Carbon::setTestNow($now->copy()->addMinutes(16));
        $this->postJson(route('participant.exams.answers', $s1), [
            'question_id' => $q->id,
            'question_option_id' => $optA->id,
        ])->assertStatus(422);

        // Bulk add time only affects in_progress sessions in matching school
        Carbon::setTestNow($now);
        $this->actingAs($admin, 'web')->post(route('admin.monitoring.bulk-add-time'), [
            'exam_id' => $exam->id,
            'asal_sekolah' => 'SMA Alpha',
            'minutes' => 5,
            'reason' => 'Kompensasi massal',
        ])->assertRedirect();

        $this->assertSame(900, $s1->fresh()->extra_seconds);
        $this->assertSame(0, $s2->fresh()->extra_seconds);
        $this->assertDatabaseHas('audit_logs', ['action' => 'bulk_time_added']);
    }

    public function test_csv_export_formula_injection_protection_and_throttle_and_guru_informatika(): void
    {
        $admin = $this->createUser();
        $this->createParticipant(701, [
            'name' => '=CMD|calc',
            'asal_sekolah' => '+Malicious',
            'jenjang' => 'Guru',
            'bidang_lomba' => 'Informatika / Komputer',
        ]);

        // Create exam with Guru & Informatika / Komputer
        $this->actingAs($admin, 'web')->post(route('admin.exams.store'), [
            'title' => 'Ujian Guru Informatika',
            'event_slug' => 'osia-2027',
            'jenjang' => 'Guru',
            'bidang_lomba' => 'Informatika / Komputer',
            'duration_minutes' => 60,
            'start_at' => now('Asia/Jakarta')->addHour()->format('Y-m-d\TH:i'),
            'end_at' => now('Asia/Jakarta')->addHours(3)->format('Y-m-d\TH:i'),
            'score_correct' => 4,
            'score_wrong' => -1,
            'score_empty' => 0,
        ])->assertRedirect();

        $this->assertDatabaseHas('exams', [
            'jenjang' => 'Guru',
            'bidang_lomba' => 'Informatika / Komputer',
        ]);

        // CSV Export formula injection guard
        $csvRes = $this->actingAs($admin, 'web')->get(route('admin.monitoring.export.csv'));
        $csvRes->assertOk();
        $content = $csvRes->streamedContent();
        $this->assertStringContainsString("'=CMD|calc", $content);
        $this->assertStringContainsString("'+Malicious", $content);
        $this->assertDatabaseHas('audit_logs', ['action' => 'monitoring_exported']);

        // Throttle 30/min on monitoring.data
        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($admin, 'web')->getJson(route('admin.monitoring.data'))->assertOk();
        }
        $this->actingAs($admin, 'web')->getJson(route('admin.monitoring.data'))->assertStatus(429);
    }
}
