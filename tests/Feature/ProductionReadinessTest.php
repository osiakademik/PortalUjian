<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamAnswer;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    private function createExamWithQuestion(): Exam
    {
        $exam = Exam::query()->create([
            'title' => 'Ujian Readiness',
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
        ]);

        $q = $exam->questions()->create(['order_number' => 1, 'question_text' => 'Q1']);
        $q->options()->create(['label' => 'A', 'option_text' => 'Benar', 'is_correct' => true]);
        $q->options()->create(['label' => 'B', 'option_text' => 'Salah', 'is_correct' => false]);

        return $exam;
    }

    public function test_demo_seeder_does_not_create_data_in_production(): void
    {
        app()->detectEnvironment(fn () => 'production');
        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertExitCode(0);

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Participant::query()->count());
        $this->assertSame(0, Exam::query()->count());

        app()->detectEnvironment(fn () => 'testing');
    }

    public function test_loadtest_seed_and_cleanup_commands(): void
    {
        Storage::fake('local');

        // Refuses production
        app()->detectEnvironment(fn () => 'production');
        $this->artisan('osia:loadtest:seed', ['count' => 5])->assertExitCode(1);
        $this->artisan('osia:loadtest:cleanup')->assertExitCode(1);
        app()->detectEnvironment(fn () => 'testing');

        // Works in testing/local
        $this->artisan('osia:loadtest:seed', ['count' => 5])->assertExitCode(0);
        $this->assertSame(5, Participant::query()->where('username', 'like', 'LT%')->count());
        Storage::disk('local')->assertExists('loadtest/credentials.csv');

        // Cleanup is safe and idempotent
        $this->artisan('osia:loadtest:cleanup')->assertExitCode(0);
        $this->assertSame(0, Participant::query()->where('username', 'like', 'LT%')->count());
        Storage::disk('local')->assertMissing('loadtest/credentials.csv');

        $this->artisan('osia:loadtest:cleanup')->assertExitCode(0);
    }

    public function test_shared_wifi_ip_does_not_throttle_multiple_participants(): void
    {
        $exam = $this->createExamWithQuestion();
        $q = $exam->questions()->with('options')->firstOrFail();
        $optA = $q->options->firstWhere('label', 'A');
        $sharedIp = '203.0.113.50';
        $hash = Hash::make('Pass123!');

        // 25 different participants from the exact same public IP must all login and autosave without 429
        for ($i = 1; $i <= 25; $i++) {
            $p = Participant::query()->create([
                'external_id' => 5000 + $i,
                'registration_code' => "WIFI-{$i}",
                'username' => "WIFI{$i}",
                'password_hash' => $hash,
                'name' => "WiFi User {$i}",
                'jenjang' => 'SMA',
                'bidang_lomba' => 'Fisika',
                'asal_sekolah' => 'SMAN 1',
                'kabupaten_kota' => 'Binjai',
                'event_slug' => 'osia-2027',
            ]);

            $this->withServerVariables(['REMOTE_ADDR' => $sharedIp])
                ->post('/login', ['username' => $p->username, 'password' => 'Pass123!'])
                ->assertRedirect('/dashboard');

            $this->withServerVariables(['REMOTE_ADDR' => $sharedIp])
                ->post(route('participant.exams.start', $exam))
                ->assertRedirect();

            $session = ExamSession::query()->where('participant_id', $p->id)->firstOrFail();

            $this->withServerVariables(['REMOTE_ADDR' => $sharedIp])
                ->postJson(route('participant.exams.answers', $session), [
                    'question_id' => $q->id,
                    'question_option_id' => $optA->id,
                ])
                ->assertOk();

            $this->post('/logout');
        }
    }

    public function test_autosave_submit_idempotency_unique_constraint_and_query_budgets(): void
    {
        $exam = $this->createExamWithQuestion();
        $q = $exam->questions()->with('options')->firstOrFail();
        $optA = $q->options->firstWhere('label', 'A');

        $p = Participant::query()->create([
            'external_id' => 6001,
            'registration_code' => 'IDEM-1',
            'username' => 'IDEM1',
            'password_hash' => Hash::make('Pass123!'),
            'name' => 'Idempotent User',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'asal_sekolah' => 'SMAN 1',
            'kabupaten_kota' => 'Binjai',
            'event_slug' => 'osia-2027',
        ]);

        // Login
        $this->post('/login', ['username' => 'IDEM1', 'password' => 'Pass123!'])->assertRedirect('/dashboard');
        $this->post(route('participant.exams.start', $exam))->assertRedirect();
        $session = ExamSession::query()->firstOrFail();

        // Autosave twice -> only 1 row in exam_answers, <= 6 queries
        DB::enableQueryLog();
        $this->postJson(route('participant.exams.answers', $session), [
            'question_id' => $q->id,
            'question_option_id' => $optA->id,
        ])->assertOk();
        $autosaveQueries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThanOrEqual(6, $autosaveQueries, "Autosave queries: {$autosaveQueries}");

        $this->postJson(route('participant.exams.answers', $session), [
            'question_id' => $q->id,
            'question_option_id' => $optA->id,
        ])->assertOk();
        $this->assertSame(1, ExamAnswer::query()->where('exam_session_id', $session->id)->count());

        // DB unique constraint rejects duplicate insert
        $this->expectException(QueryException::class);
        ExamAnswer::query()->create([
            'exam_session_id' => $session->id,
            'question_id' => $q->id,
            'question_option_id' => $optA->id,
        ]);
    }

    public function test_double_submit_is_idempotent_and_bcrypt_rounds_respected(): void
    {
        // Verify BCRYPT_ROUNDS config is respected and old hashes still verify
        config()->set('hashing.bcrypt.rounds', 10);
        $hash10 = Hash::make('CheckRounds123');
        $this->assertStringStartsWith('$2y$10$', $hash10);
        $this->assertTrue(Hash::check('CheckRounds123', $hash10));

        $hash04 = Hash::make('OldPassword123', ['rounds' => 4]);
        $this->assertTrue(Hash::check('OldPassword123', $hash04));

        $exam = $this->createExamWithQuestion();
        $q = $exam->questions()->with('options')->firstOrFail();
        $optA = $q->options->firstWhere('label', 'A');

        $p = Participant::query()->create([
            'external_id' => 6002,
            'registration_code' => 'IDEM-2',
            'username' => 'IDEM2',
            'password_hash' => Hash::make('Pass123!'),
            'name' => 'Idempotent User 2',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'asal_sekolah' => 'SMAN 1',
            'kabupaten_kota' => 'Binjai',
            'event_slug' => 'osia-2027',
        ]);

        $this->post('/login', ['username' => 'IDEM2', 'password' => 'Pass123!']);
        $this->post(route('participant.exams.start', $exam));
        $session = ExamSession::query()->firstOrFail();

        $this->postJson(route('participant.exams.answers', $session), [
            'question_id' => $q->id,
            'question_option_id' => $optA->id,
        ])->assertOk();

        $this->postJson(route('participant.exams.submit', $session))->assertOk();
        $score1 = $session->fresh()->score;

        // Second submit returns 422 and does not alter score
        $this->postJson(route('participant.exams.submit', $session))->assertStatus(422);
        $this->assertEquals($score1, $session->fresh()->score);
    }

    public function test_config_route_and_view_cache_succeed(): void
    {
        try {
            $this->assertSame(0, Artisan::call('config:cache'));
            $this->assertSame(0, Artisan::call('route:cache'));
            $this->assertSame(0, Artisan::call('view:cache'));
        } finally {
            Artisan::call('config:clear');
            Artisan::call('route:clear');
            Artisan::call('view:clear');
        }
    }
}
