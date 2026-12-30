<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Participant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamAccessAndIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function makeParticipant(int $extId, string $jenjang = 'SMA', string $bidang = 'Fisika', string $event = 'osia-2027'): Participant
    {
        return Participant::query()->create([
            'external_id' => $extId,
            'registration_code' => "OSI-{$extId}",
            'username' => "OSIA27{$extId}",
            'password_hash' => password_hash('pass123', PASSWORD_BCRYPT, ['cost' => 4]),
            'name' => "Peserta {$extId}",
            'jenjang' => $jenjang,
            'bidang_lomba' => $bidang,
            'asal_sekolah' => 'SMAN 1 Binjai',
            'kabupaten_kota' => 'Kota Binjai',
            'event_slug' => $event,
            'event_exam_date' => '2027-01-30',
        ]);
    }

    private function loginAsParticipant(Participant $participant): void
    {
        $this->post('/login', [
            'username' => $participant->username,
            'password' => 'pass123',
        ])->assertRedirect('/dashboard');
    }

    public function test_dashboard_only_shows_matching_event_jenjang_and_bidang_exams(): void
    {
        $participant = $this->makeParticipant(101, 'SMA', 'Fisika', 'osia-2027');

        $matchingExam = Exam::query()->create([
            'title' => 'Ujian Fisika SMA',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now()->subMinute(),
            'end_at' => now()->addHour(),
            'is_active' => true,
            'published_at' => now(),
        ]);

        $wrongBidang = Exam::query()->create([
            'title' => 'Ujian Kimia SMA',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Kimia',
            'duration_minutes' => 60,
            'start_at' => now()->subMinute(),
            'end_at' => now()->addHour(),
            'is_active' => true,
        ]);

        $this->loginAsParticipant($participant);

        $response = $this->get('/dashboard');
        $response->assertOk()
            ->assertSee($matchingExam->title)
            ->assertDontSee($wrongBidang->title);

        $this->post(route('participant.exams.start', $wrongBidang))->assertStatus(403);
    }

    public function test_cannot_start_exam_outside_schedule_window(): void
    {
        $participant = $this->makeParticipant(102);

        $futureExam = Exam::query()->create([
            'title' => 'Ujian Besok',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now()->addHour(),
            'end_at' => now()->addHours(3),
            'is_active' => true,
            'published_at' => now(),
        ]);

        $this->loginAsParticipant($participant);

        $this->post(route('participant.exams.start', $futureExam))
            ->assertRedirect('/dashboard')
            ->assertSessionHasErrors('exam');

        $this->assertSame(0, ExamSession::query()->count());
    }

    public function test_participant_isolation_and_no_answer_key_leak_in_exam_room(): void
    {
        $participantA = $this->makeParticipant(201);
        $participantB = $this->makeParticipant(202);

        $exam = Exam::query()->create([
            'title' => 'Ujian Fisika Nasional',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now()->subMinute(),
            'end_at' => now()->addHour(),
            'is_active' => true,
            'published_at' => now(),
        ]);

        $q = $exam->questions()->create(['order_number' => 1, 'question_text' => 'Berapa 1+1?']);
        $optA = $q->options()->create(['label' => 'A', 'option_text' => '2', 'is_correct' => true]);
        $q->options()->create(['label' => 'B', 'option_text' => '3', 'is_correct' => false]);

        $sessionA = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $participantA->id,
            'started_at' => now(),
            'ends_at' => now()->addMinutes(60),
            'status' => 'in_progress',
            'seed' => 12345,
        ]);

        // Participant A can access room; response must have Cache-Control: no-store and no is_correct
        $this->loginAsParticipant($participantA);
        $roomResponse = $this->get(route('participant.exams.show', $sessionA));
        $roomResponse->assertOk()
            ->assertDontSee('is_correct');
        $this->assertStringContainsString('no-store', (string) $roomResponse->headers->get('Cache-Control'));

        // Log out A and login B
        $this->post('/logout');
        $this->loginAsParticipant($participantB);

        // Participant B is strictly blocked from A's session endpoints
        $this->get(route('participant.exams.show', $sessionA))->assertStatus(403);
        $this->postJson(route('participant.exams.answers', $sessionA), [
            'question_id' => $q->id,
            'question_option_id' => $optA->id,
        ])->assertStatus(403);
        $this->postJson(route('participant.exams.submit', $sessionA))->assertStatus(403);
        $this->get(route('participant.exams.result', $sessionA))->assertStatus(403);
    }
}
