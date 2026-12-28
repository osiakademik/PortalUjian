<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Models\User;
use App\Services\ExamCacheService;
use App\Services\ExamReadiness;
use App\Services\SystemHealth;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DashboardReadinessAndHealthTest extends TestCase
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

    public function test_finalize_expired_respects_extra_seconds_and_is_idempotent(): void
    {
        $now = Carbon::create(2027, 1, 30, 10, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($now);

        $exam = Exam::query()->create([
            'title' => 'Ujian Auto Finalize',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => $now->copy()->subHours(2),
            'end_at' => $now->copy()->addHour(),
            'score_correct' => 4,
            'score_wrong' => -1,
            'score_empty' => 0,
            'is_active' => true,
            'published_at' => $now->copy()->subHours(3),
        ]);

        $p1 = $this->createParticipant(101);
        $p2 = $this->createParticipant(102);
        $p3 = $this->createParticipant(103);

        // s1: ends_at passed 5m ago, but has +10m extra_seconds -> NOT expired
        $s1 = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $p1->id,
            'started_at' => $now->copy()->subMinutes(65),
            'ends_at' => $now->copy()->subMinutes(5),
            'extra_seconds' => 600,
            'status' => 'in_progress',
            'seed' => 1,
        ]);

        // s2: ends_at passed 20m ago, extra_seconds 600 (10m) -> expired 10m ago
        $s2 = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $p2->id,
            'started_at' => $now->copy()->subMinutes(80),
            'ends_at' => $now->copy()->subMinutes(20),
            'extra_seconds' => 600,
            'status' => 'in_progress',
            'seed' => 2,
        ]);

        // s3: already submitted -> untouched
        $s3 = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $p3->id,
            'started_at' => $now->copy()->subMinutes(80),
            'ends_at' => $now->copy()->subMinutes(20),
            'submitted_at' => $now->copy()->subMinutes(30),
            'status' => 'submitted',
            'seed' => 3,
        ]);

        $this->artisan('exams:finalize-expired')->assertExitCode(0);

        $this->assertSame('in_progress', $s1->fresh()->status);
        $this->assertSame('auto_submitted', $s2->fresh()->status);
        $this->assertSame('submitted', $s3->fresh()->status);

        // Run again -> idempotent
        $this->artisan('exams:finalize-expired')->assertExitCode(0);
        $this->assertSame('in_progress', $s1->fresh()->status);

        // Advance past s1 effective deadline -> now finalized
        Carbon::setTestNow($now->copy()->addMinutes(6));
        $this->artisan('exams:finalize-expired')->assertExitCode(0);
        $this->assertSame('auto_submitted', $s1->fresh()->status);
    }

    public function test_dashboard_access_matrix_stats_query_budget_and_throttle(): void
    {
        $now = Carbon::create(2027, 1, 30, 10, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($now);

        $admin = $this->createUser(User::ROLE_ADMIN, 'admin@osia.id');
        $panitia = $this->createUser(User::ROLE_PANITIA, 'panitia@osia.id');
        $p1 = $this->createParticipant(201, ['active_session_id' => 'lock-1']);
        $p2 = $this->createParticipant(202);
        $p3 = $this->createParticipant(203);

        // Guest -> login
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.dashboard.data'))->assertRedirect(route('admin.login'));

        // Participant -> login
        $this->actingAs($p1, 'participant')->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));

        // Panitia -> redirected on /admin, 403 on dashboard.data & unmatched
        $this->actingAs($panitia, 'web')->get(route('admin.dashboard'))->assertRedirect(route('admin.monitoring'));
        $this->actingAs($panitia, 'web')->get(route('admin.dashboard.data'))->assertForbidden();
        $this->actingAs($panitia, 'web')->get(route('admin.participants.unmatched'))->assertForbidden();

        // Ongoing exam
        $exam = Exam::query()->create([
            'title' => 'Ujian Berlangsung',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => $now->copy()->subMinutes(10),
            'end_at' => $now->copy()->addHours(2),
            'score_correct' => 4,
            'score_wrong' => -1,
            'score_empty' => 0,
            'is_active' => true,
            'published_at' => $now->copy()->subHour(),
        ]);

        // p1 online, p2 offline, p3 not started
        ExamSession::query()->create(['exam_id' => $exam->id, 'participant_id' => $p1->id, 'started_at' => $now->copy()->subMinutes(5), 'ends_at' => $now->copy()->addMinutes(55), 'last_seen_at' => $now->copy()->subSeconds(10), 'status' => 'in_progress', 'seed' => 1]);
        ExamSession::query()->create(['exam_id' => $exam->id, 'participant_id' => $p2->id, 'started_at' => $now->copy()->subMinutes(5), 'ends_at' => $now->copy()->addMinutes(55), 'last_seen_at' => $now->copy()->subSeconds(120), 'status' => 'in_progress', 'seed' => 2]);

        DB::enableQueryLog();
        $res = $this->actingAs($admin, 'web')->get(route('admin.dashboard'));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $res->assertOk();
        $this->assertLessThanOrEqual(12, count($queries), 'Dashboard queries: '.count($queries));

        $dataRes = $this->actingAs($admin, 'web')->getJson(route('admin.dashboard.data'))->assertOk();
        $stats = $dataRes->json('stats');
        $this->assertSame(3, $stats['total_participants']);
        $this->assertSame(1, $stats['active_exams']);
        $this->assertSame(2, $stats['in_progress_sessions']);
        $this->assertSame(1, $stats['online_now']);
        $this->assertSame(1, $stats['offline_now']);
        $this->assertSame(1, $stats['locked_sessions']);
        $this->assertSame(1, $stats['ongoing_not_started']);

        // Throttle 20/min (1 call already made above)
        for ($i = 0; $i < 19; $i++) {
            $this->actingAs($admin, 'web')->getJson(route('admin.dashboard.data'))->assertOk();
        }
        $this->actingAs($admin, 'web')->getJson(route('admin.dashboard.data'))->assertStatus(429);
    }

    public function test_exam_readiness_checks_including_stale_cache_and_unmatched_participants(): void
    {
        $now = Carbon::create(2027, 1, 30, 10, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($now);

        $admin = $this->createUser();

        // Normalized case/whitespace participant should match!
        $this->createParticipant(301, ['jenjang' => ' sma ', 'bidang_lomba' => 'fisika']);
        // Unmatched participant (Kimia) with formula-like name for CSV safety check
        $this->createParticipant(302, ['name' => '=CMD|evil', 'jenjang' => 'SMA', 'bidang_lomba' => 'Kimia']);

        $exam = Exam::query()->create([
            'title' => 'Ujian Kesiapan',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => $now->copy()->addHour(),
            'end_at' => $now->copy()->addHours(3),
            'score_correct' => 4,
            'score_wrong' => -1,
            'score_empty' => 0,
            'is_active' => true,
            'published_at' => $now,
        ]);

        $q = $exam->questions()->create(['order_number' => 1, 'question_text' => 'Q1']);
        $q->options()->create(['label' => 'A', 'option_text' => '1', 'is_correct' => true]);
        $q->options()->create(['label' => 'B', 'option_text' => '2', 'is_correct' => false]);

        // Warm cache, then update question later -> cache becomes older than question!
        app(ExamCacheService::class)->warm($exam);
        $exam->refresh();
        $readinessPass = app(ExamReadiness::class)->evaluate($exam);
        $this->assertSame('pass', $readinessPass['overall']);

        // Simulate question updated after cache_warmed_at
        DB::table('questions')->where('id', $q->id)->update(['updated_at' => $now->copy()->addMinutes(5)]);
        app(ExamReadiness::class)->invalidate($exam->id);
        $readinessWarn = app(ExamReadiness::class)->evaluate($exam);
        $this->assertSame('warn', $readinessWarn['overall']);

        // Unmatched participants page & CSV
        $this->actingAs($admin, 'web')
            ->get(route('admin.participants.unmatched'))
            ->assertOk()
            ->assertSee('=CMD|evil')
            ->assertDontSee('OSIA2700301');

        $csv = $this->actingAs($admin, 'web')->get(route('admin.participants.unmatched.export.csv'));
        $csv->assertOk();
        $this->assertStringContainsString("'=CMD|evil", $csv->streamedContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'unmatched_participants_exported']);
    }

    public function test_system_health_and_preflight_command(): void
    {
        $now = Carbon::create(2027, 1, 30, 10, 0, 0, 'Asia/Jakarta');
        Carbon::setTestNow($now);

        // Stale heartbeats + failed job
        Cache::put('system:queue_heartbeat_at', $now->copy()->subMinutes(10)->toIso8601String(), 600);
        Cache::put('system:scheduler_heartbeat_at', $now->copy()->subMinutes(10)->toIso8601String(), 600);
        DB::table('failed_jobs')->insert([
            'uuid' => '00000000-0000-0000-0000-000000000001',
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'Test failure',
            'failed_at' => $now,
        ]);

        // Simulate production with APP_DEBUG=true -> FAIL
        app()->detectEnvironment(fn () => 'production');
        config()->set('app.debug', true);
        Cache::forget('system:health_checks');

        $health = app(SystemHealth::class)->check();
        $this->assertSame('fail', $health['overall']);
        $itemsByKey = collect($health['items'])->keyBy('key');
        $this->assertSame('warn', $itemsByKey['queue_worker']['status']);
        $this->assertSame('warn', $itemsByKey['scheduler']['status']);
        $this->assertSame('warn', $itemsByKey['failed_jobs']['status']);
        $this->assertSame('fail', $itemsByKey['app_debug']['status']);

        // osia:preflight exits non-zero when any check fails
        $this->artisan('osia:preflight')->assertExitCode(1);

        // Fix debug=false -> overall is warn (no fail), preflight exits 0
        config()->set('app.debug', false);
        Cache::forget('system:health_checks');
        $this->artisan('osia:preflight')->assertExitCode(0);
    }
}
