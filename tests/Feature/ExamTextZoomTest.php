<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ExamTextZoomTest extends TestCase
{
    use RefreshDatabase;

    public function test_exam_room_renders_accessible_zoom_controls_lightbox_and_admin_preview_works(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin@osia.id',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
            'password' => Hash::make('StrongPass123'),
        ]);

        $participant = Participant::query()->create([
            'external_id' => 910,
            'registration_code' => 'OSI-910',
            'username' => 'OSIA27000910',
            'password_hash' => Hash::make('Pass123!'),
            'name' => 'Peserta Zoom',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'asal_sekolah' => 'SMAN 1',
            'kabupaten_kota' => 'Binjai',
            'event_slug' => 'osia-2027',
        ]);

        $exam = Exam::query()->create([
            'title' => 'Ujian Zoom Test',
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

        $q = $exam->questions()->create(['order_number' => 1, 'question_text' => 'Soal uji zoom']);
        $q->options()->create(['label' => 'A', 'option_text' => 'Benar', 'is_correct' => true]);
        $q->options()->create(['label' => 'B', 'option_text' => 'Salah', 'is_correct' => false]);

        $this->post('/login', ['username' => $participant->username, 'password' => 'Pass123!'])->assertRedirect('/dashboard');
        $this->post(route('participant.exams.start', $exam))->assertRedirect();
        $session = ExamSession::query()->firstOrFail();

        $res = $this->get(route('participant.exams.show', $session));
        $res->assertOk()
            ->assertSee('id="cbt-question-card"', false)
            ->assertSee('--soal-scale: 1;', false)
            ->assertSee('data-soal-zoom="down"', false)
            ->assertSee('data-soal-zoom="reset"', false)
            ->assertSee('data-soal-zoom="up"', false)
            ->assertSee('aria-label="Perkecil ukuran teks soal"', false)
            ->assertSee('aria-label="Perbesar ukuran teks soal"', false)
            ->assertSee('aria-label="Kembalikan ke ukuran normal"', false)
            ->assertSee('aria-live="polite"', false)
            ->assertSee('id="cbt-image-lightbox"', false)
            ->assertSee('"participantId":'.$participant->id, false)
            ->assertDontSee('is_correct')
            ->assertDontSee('correct_option_id');

        // Admin preview still works
        $this->actingAs($admin, 'web')
            ->get(route('admin.exams.questions.preview', $exam))
            ->assertOk()
            ->assertSee('Soal uji zoom');
    }
}
