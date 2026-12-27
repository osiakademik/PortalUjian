<?php

namespace Tests\Feature;

use App\Models\AuditLog;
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
            'published_at' => now()->subMinutes(20),
        ], $overrides));

        $q = $exam->questions()->create(['order_number' => 1, 'question_text' => 'Q1']);
        $q->options()->create(['label' => 'A', 'option_text' => '1', 'is_correct' => true]);
        $q->options()->create(['label' => 'B', 'option_text' => '2', 'is_correct' => false]);

        return $exam;
    }

    private function createParticipant(int $ext, array $overrides = []): Participant
    {
        return Participant::query()->create(array_merge([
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
        ], $overrides));
    }

    public function test_guru_jenjang_and_informatika_komputer_bidang_are_valid(): void
    {
        $admin = $this->createUser();

        $this->assertSame(['SD', 'SMP', 'SMA', 'Guru'], config('osia.exam.valid_jenjang'));
        $this->assertSame([
            'Matematika',
            'IPA / Sains',
            'IPS',
            'Bahasa Inggris',
            'Bahasa Indonesia',
            'Fisika',
            'Kimia',
            'Biologi',
            'Informatika / Komputer',
        ], config('osia.exam.valid_bidang'));

        $this->actingAs($admin, 'web')->post(route('admin.exams.store'), [
            'title' => 'OSIA Guru Informatika',
            'event_slug' => 'osia-2027',
            'jenjang' => 'Guru',
            'bidang_lomba' => 'Informatika / Komputer',
            'duration_minutes' => 90,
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
    }

    public function test_access_matrix_and_panitia_403_on_monitoring_mutations(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN, 'admin@osia.id');
        $panitia = $this->createUser(User::ROLE_PANITIA, 'panitia@osia.id');
        $participant = $this->createParticipant(601, ['active_session_id' => 'lock-1']);
        $exam = $this->createExam();
        $session = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $participant->id,
            'started_at' => now()->subMinutes(5),
            'ends_at' => now()->addMinutes(55),
            'status' => 'in_progress',
            'seed' => 1,
        ]);

        // Guest redirected
        $this->get(route('admin.monitoring'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.monitoring.data'))->assertRedirect(route('admin.login'));

        // Participant redirected
        $this->actingAs($participant, 'participant')
            ->get(route('admin.monitoring'))
            ->assertRedirect(route('admin.login'));

        // Panitia allowed GET monitoring, data, detail, export CSV; 403 on all mutations
        $this->actingAs($panitia, 'web')->get(route('admin.monitoring'))->assertOk();
        $this->actingAs($panitia, 'web')->get(route('admin.monitoring.data'))->assertOk();
        $this->actingAs($panitia, 'web')->get(route('admin.monitoring.detail', $participant))->assertOk();
        $this->actingAs($panitia, 'web')->get(route('admin.monitoring.export.csv'))->assertOk();

        $this->actingAs($panitia, 'web')->post(route('admin.participants.reset-session', $participant), ['reason' => 'Alasan panitia'])->assertForbidden();
        $this->actingAs($panitia, 'web')->post(route('admin.sessions.force-finish', $session), ['reason' => 'Alasan panitia', 'confirm_username' => $participant->username])->assertForbidden();
        $this->actingAs($panitia, 'web')->post(route('admin.sessions.extend-time', $session), ['minutes' => 10, 'reason' => 'Alasan panitia'])->assertForbidden();
        $this->actingAs($panitia, 'web')->post(route('admin.monitoring.bulk-extend-time'), ['exam_id' => $exam->id, 'minutes' => 10, 'reason' => 'Alasan panitia'])->assertForbidden();

        // Admin allowed
        $this->actingAs($admin, 'web')->get(route('admin.monitoring'))->assertOk();
    }

    public function test_connection_statuses_summary_and_json_payload_safety(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-30 10:00:00', 'Asia/Jakarta'));

        $admin = $this->createUser();
        $exam = $this->createExam([
            'start_at' => now()->subMinutes(20),
            'end_at' => now()->addHours(2),
        ]);

        // Online (< 30s)
        $p1 = $this->createParticipant(611, ['asal_sekolah' => 'SMAN 1', 'kabupaten_kota' => 'Medan', 'active_session_id' => 's1']);
        ExamSession::query()->create([
            'exam_id' => $exam->id, 'participant_id' => $p1->id,
            'started_at' => now()->subMinutes(10), 'ends_at' => now()->addMinutes(50),
            'last_seen_at' => now()->subSeconds(10), 'status' => 'in_progress', 'seed' => 1,
        ]);

        // Unstable (30..90s)
        $p2 = $this->createParticipant(612, ['asal_sekolah' => 'SMAN 2', 'kabupaten_kota' => 'Binjai']);
        ExamSession::query()->create([
            'exam_id' => $exam->id, 'participant_id' => $p2->id,
            'started_at' => now()->subMinutes(10), 'ends_at' => now()->addMinutes(50),
            'last_seen_at' => now()->subSeconds(60), 'status' => 'in_progress', 'seed' => 2,
        ]);

        // Offline (> 90s)
        $p3 = $this->createParticipant(613, ['asal_sekolah' => 'SMAN 3', 'kabupaten_kota' => 'Binjai']);
        ExamSession::query()->create([
            'exam_id' => $exam->id, 'participant_id' => $p3->id,
            'started_at' => now()->subMinutes(10), 'ends_at' => now()->addMinutes(50),
            'last_seen_at' => now()->subSeconds(120), 'status' => 'in_progress', 'seed' => 3,
        ]);

        // Submitted
        $p4 = $this->createParticipant(614);
        ExamSession::query()->create([
            'exam_id' => $exam->id, 'participant_id' => $p4->id,
            'started_at' => now()->subMinutes(15), 'ends_at' => now()->addMinutes(45),
            'submitted_at' => now()->subMinute(), 'status' => 'submitted', 'seed' => 4,
        ]);

        // Not started
        $this->createParticipant(615);

        $res = $this->actingAs($admin, 'web')->getJson(route('admin.monitoring.data'));
        $res->assertOk()
            ->assertJsonPath('summary.total', 5)
            ->assertJsonPath('summary.not_started', 1)
            ->assertJsonPath('summary.in_progress', 3)
            ->assertJsonPath('summary.finished', 1)
            ->assertJsonPath('summary.online', 1)
            ->assertJsonPath('summary.offline', 1)
            ->assertJsonPath('summary.locked', 1);

        $rawJson = $res->getContent();
        $this->assertStringNotContainsString('password_hash', $rawJson);
        $this->assertStringNotContainsString('is_correct', $rawJson);

        // Filter by connection=unstable
        $this->actingAs($admin, 'web')
            ->getJson(route('admin.monitoring.data', ['connection' => 'unstable']))
            ->assertOk()
            ->assertJsonCount(1, 'rows')
            ->assertJsonPath('rows.0.username', $p2->username);

        Carbon::setTestNow();
    }

    public function test_monitoring_query_count_has_no_n_plus_one_for_50_rows(): void
    {
        $admin = $this->createUser();
        $exam = $this->createExam();

        for ($i = 1; $i <= 50; $i++) {
            $p = $this->createParticipant(700 + $i);
            ExamSession::query()->create([
                'exam_id' => $exam->id,
                'participant_id' => $p->id,
                'started_at' => now()->subMinutes(5),
                'ends_at' => now()->addMinutes(55),
                'last_seen_at' => now()->subSeconds(5),
                'status' => 'in_progress',
                'seed' => $i,
            ]);
        }

        $this->actingAs($admin, 'web');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(route('admin.monitoring.data', ['per_page' => 50]))->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(10, $queries, "Expected <= 10 queries for 50 rows, got {$queries}");
    }

    public function test_reset_session_force_finish_extend_time_and_bulk_extend_time(): void
    {
        $admin = $this->createUser();
        $exam = $this->createExam([
            'start_at' => now()->subMinutes(30),
            'end_at' => now()->addHours(2),
        ]);
        $q = $exam->questions()->firstOrFail();
        $optA = $q->options()->where('label', 'A')->firstOrFail();

        $p1 = $this->createParticipant(801, ['asal_sekolah' => 'SMA Alpha', 'active_session_id' => 'lock-1']);
        $p2 = $this->createParticipant(802, ['asal_sekolah' => 'SMA Beta']);

        $s1 = ExamSession::query()->create([
            'exam_id' => $exam->id, 'participant_id' => $p1->id,
            'started_at' => now()->subMinutes(10), 'ends_at' => now()->addMinutes(2),
            'status' => 'in_progress', 'seed' => 1,
        ]);
        $s2 = ExamSession::query()->create([
            'exam_id' => $exam->id, 'participant_id' => $p2->id,
            'started_at' => now()->subMinutes(10), 'ends_at' => now()->addMinutes(20),
            'status' => 'submitted', 'submitted_at' => now(), 'seed' => 2,
        ]);

        // Reset session requires reason >= 5 chars
        $this->actingAs($admin, 'web')->post(route('admin.participants.reset-session', $p1), ['reason' => 'abc'])
            ->assertSessionHasErrors('reason');
        $this->actingAs($admin, 'web')->post(route('admin.participants.reset-session', $p1), ['reason' => 'Perangkat peserta mati'])
            ->assertRedirect();
        $this->assertNull($p1->fresh()->active_session_id);

        // Extend time > max (60) rejected; extend on submitted rejected
        $this->actingAs($admin, 'web')->post(route('admin.sessions.extend-time', $s1), ['minutes' => 90, 'reason' => 'Alasan valid'])
            ->assertSessionHasErrors('minutes');
        $this->actingAs($admin, 'web')->post(route('admin.sessions.extend-time', $s2), ['minutes' => 10, 'reason' => 'Alasan valid'])
            ->assertSessionHasErrors('extend_time');

        // Extend time 10 minutes on s1
        $this->actingAs($admin, 'web')->post(route('admin.sessions.extend-time', $s1), ['minutes' => 10, 'reason' => 'Gangguan jaringan'])
            ->assertRedirect();
        $this->assertSame(600, $s1->fresh()->extra_seconds);

        // Travel past original ends_at (+2m) -> +5m: still accepted because extra_seconds = +10m!
        $this->travel(5)->minutes();
        $this->post('/login', ['username' => $p1->username, 'password' => 'PesertaPass123'])->assertRedirect('/dashboard');
        $this->postJson(route('participant.exams.answers', $s1), [
            'question_id' => $q->id,
            'question_option_id' => $optA->id,
        ])->assertOk();

        // Travel past effective_ends_at (+12m total) -> rejected!
        $this->travel(10)->minutes();
        $this->postJson(route('participant.exams.answers', $s1), [
            'question_id' => $q->id,
            'question_option_id' => $optA->id,
        ])->assertStatus(422);
        $this->travelBack();

        // Bulk extend time only affects in_progress sessions matching filter
        $this->actingAs($admin, 'web')->post(route('admin.monitoring.bulk-extend-time'), [
            'exam_id' => $exam->id,
            'asal_sekolah' => 'SMA Alpha',
            'minutes' => 5,
            'reason' => 'Kendala listrik sekolah',
        ])->assertRedirect();

        $this->assertSame(900, $s1->fresh()->extra_seconds);
        $this->assertSame(0, $s2->fresh()->extra_seconds);
        $this->assertDatabaseHas('audit_logs', ['action' => 'monitoring_bulk_time_extended']);

        // Force finish requires confirm_username + reason, and rejects already finished
        $this->actingAs($admin, 'web')->post(route('admin.sessions.force-finish', $s1), [
            'reason' => 'Waktu habis',
            'confirm_username' => 'SALAH',
        ])->assertSessionHasErrors('confirm_username');

        $this->actingAs($admin, 'web')->post(route('admin.sessions.force-finish', $s1), [
            'reason' => 'Penutupan ruang ujian',
            'confirm_username' => $p1->username,
        ])->assertRedirect();
        $this->assertSame('force_finished', $s1->fresh()->status);

        $this->actingAs($admin, 'web')->post(route('admin.sessions.force-finish', $s1), [
            'reason' => 'Klik ganda',
            'confirm_username' => $p1->username,
        ])->assertSessionHasErrors('force_finish');
    }

    public function test_csv_export_formula_injection_protection_and_data_endpoint_throttle(): void
    {
        $admin = $this->createUser();
        $this->createParticipant(901, [
            'name' => '=CMD("calc")',
            'asal_sekolah' => '+SUM(A1:A2)',
        ]);

        $csvRes = $this->actingAs($admin, 'web')->get(route('admin.monitoring.export.csv'));
        $csvRes->assertOk();
        $content = $csvRes->streamedContent();
        $this->assertStringContainsString("'=CMD", $content);
        $this->assertStringContainsString("'+SUM", $content);
        $this->assertDatabaseHas('audit_logs', ['action' => 'monitoring_exported']);

        // Throttle 30 requests per minute on monitoring/data
        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($admin, 'web')->getJson(route('admin.monitoring.data'))->assertOk();
        }
        $this->actingAs($admin, 'web')->getJson(route('admin.monitoring.data'))->assertStatus(429);
    }
}
