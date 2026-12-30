<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Models\Question;
use App\Models\QuestionOption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamCbtFlowAndScoringTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{participant: Participant, exam: Exam, questions: array<int, array{q: Question, correct: QuestionOption, wrong: QuestionOption}>}
     */
    private function seedExamSetup(bool $showScore = true): array
    {
        $participant = Participant::query()->create([
            'external_id' => 301,
            'registration_code' => 'OSI-301',
            'username' => 'OSIA27000301',
            'password_hash' => password_hash('pass123', PASSWORD_BCRYPT, ['cost' => 4]),
            'name' => 'Andi Pratama',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'asal_sekolah' => 'SMAN 1 Binjai',
            'kabupaten_kota' => 'Kota Binjai',
            'event_slug' => 'osia-2027',
            'event_exam_date' => '2027-01-30',
        ]);

        $exam = Exam::query()->create([
            'title' => 'Ujian Fisika Scoring',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now()->subMinute(),
            'end_at' => now()->addHours(2),
            'score_correct' => 4.00,
            'score_wrong' => -1.00,
            'score_empty' => 0.00,
            'shuffle_questions' => true,
            'shuffle_options' => true,
            'show_score' => $showScore,
            'is_active' => true,
            'published_at' => now(),
        ]);

        $items = [];
        for ($i = 1; $i <= 3; $i++) {
            $q = $exam->questions()->create([
                'order_number' => $i,
                'question_text' => "Soal {$i}",
            ]);
            $correct = $q->options()->create(['label' => 'A', 'option_text' => 'Benar', 'is_correct' => true]);
            $wrong = $q->options()->create(['label' => 'B', 'option_text' => 'Salah', 'is_correct' => false]);
            $items[] = ['q' => $q, 'correct' => $correct, 'wrong' => $wrong];
        }

        return ['participant' => $participant, 'exam' => $exam, 'questions' => $items];
    }

    public function test_autosave_submit_on_time_and_weighted_score_calculation(): void
    {
        $setup = $this->seedExamSetup(showScore: true);
        $this->post('/login', ['username' => 'OSIA27000301', 'password' => 'pass123']);

        // Start exam (idempotent)
        $this->post(route('participant.exams.start', $setup['exam']))->assertRedirect();
        $session = ExamSession::query()->firstOrFail();

        // Autosave: Q1 correct, Q2 wrong + doubtful, Q3 left empty
        $this->postJson(route('participant.exams.answers', $session), [
            'answers' => [
                ['question_id' => $setup['questions'][0]['q']->id, 'question_option_id' => $setup['questions'][0]['correct']->id, 'is_doubtful' => false],
                ['question_id' => $setup['questions'][1]['q']->id, 'question_option_id' => $setup['questions'][1]['wrong']->id, 'is_doubtful' => true],
            ],
        ])->assertOk()->assertJson(['status' => 'ok', 'saved' => 2]);

        // Reject mismatched option ID
        $this->postJson(route('participant.exams.answers', $session), [
            'question_id' => $setup['questions'][0]['q']->id,
            'question_option_id' => $setup['questions'][1]['correct']->id,
        ])->assertStatus(422);

        // Submit on time
        $this->postJson(route('participant.exams.submit', $session))
            ->assertOk()
            ->assertJson(['status' => 'submitted']);

        $session->refresh();
        $this->assertSame('submitted', $session->status);
        $this->assertSame(1, $session->correct_count);
        $this->assertSame(1, $session->wrong_count);
        $this->assertSame(1, $session->empty_count);
        // Expected: (1 * 4) + (1 * -1) + (1 * 0) = 3.00
        $this->assertEquals(3.00, $session->score);

        // Result page confirms submission without exposing raw score
        $this->get(route('participant.exams.result', $session))
            ->assertOk()
            ->assertSee('Ujian Telah Diselesaikan')
            ->assertSee('Terkumpul');
    }

    public function test_result_page_hides_score_when_show_score_disabled(): void
    {
        $setup = $this->seedExamSetup(showScore: false);
        $this->post('/login', ['username' => 'OSIA27000301', 'password' => 'pass123']);
        $this->post(route('participant.exams.start', $setup['exam']))->assertRedirect();
        $session = ExamSession::query()->firstOrFail();

        $this->postJson(route('participant.exams.answers', $session), [
            'question_id' => $setup['questions'][0]['q']->id,
            'question_option_id' => $setup['questions'][0]['correct']->id,
        ])->assertOk();

        $this->postJson(route('participant.exams.submit', $session))->assertOk();

        $this->get(route('participant.exams.result', $session))
            ->assertOk()
            ->assertDontSee('Nilai Akhir')
            ->assertSee('Pengumuman nilai akan diinformasikan oleh panitia');
    }

    public function test_rejects_autosave_and_submit_after_deadline_and_auto_finalizes_on_result(): void
    {
        $setup = $this->seedExamSetup(showScore: true);
        $this->post('/login', ['username' => 'OSIA27000301', 'password' => 'pass123']);

        $session = ExamSession::query()->create([
            'exam_id' => $setup['exam']->id,
            'participant_id' => $setup['participant']->id,
            'started_at' => now()->subMinutes(65),
            'ends_at' => now()->subMinutes(5),
            'status' => 'in_progress',
            'seed' => 999,
        ]);

        // Pre-saved answer before expiry
        $session->answers()->create([
            'question_id' => $setup['questions'][0]['q']->id,
            'question_option_id' => $setup['questions'][0]['correct']->id,
            'is_doubtful' => false,
            'updated_at' => now()->subMinutes(10),
        ]);

        // Autosave after deadline -> 422
        $this->postJson(route('participant.exams.answers', $session), [
            'question_id' => $setup['questions'][1]['q']->id,
            'question_option_id' => $setup['questions'][1]['correct']->id,
        ])->assertStatus(422);

        // Manual submit after deadline -> 422
        $this->postJson(route('participant.exams.submit', $session))->assertStatus(422);

        // Visiting result page auto-finalizes pre-saved answers as auto_submitted
        $this->get(route('participant.exams.result', $session))->assertOk();

        $session->refresh();
        $this->assertSame('auto_submitted', $session->status);
        $this->assertSame(1, $session->correct_count);
        $this->assertEquals(4.00, $session->score);
    }
}
