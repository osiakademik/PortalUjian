<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PanitiaRoleAccessTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string $role, string $email): User
    {
        return User::query()->create([
            'name' => ucfirst($role).' User',
            'email' => $email,
            'role' => $role,
            'password' => Hash::make('SecretPass123!'),
        ]);
    }

    public function test_panitia_login_redirects_to_monitoring(): void
    {
        $this->createUser(User::ROLE_PANITIA, 'panitia@osia.id');

        $this->post(route('admin.login.attempt'), [
            'email' => 'panitia@osia.id',
            'password' => 'SecretPass123!',
        ])->assertRedirect(route('admin.monitoring'));

        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.monitoring'));
    }

    public function test_panitia_can_view_monitoring_and_export_results_read_only(): void
    {
        $panitia = $this->createUser(User::ROLE_PANITIA, 'panitia@osia.id');

        $exam = Exam::query()->create([
            'title' => 'Ujian Pengumuman',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
            'is_active' => true,
        ]);

        $participant = Participant::query()->create([
            'external_id' => 901,
            'registration_code' => 'OSI-901',
            'username' => 'OSIA27000901',
            'password_hash' => Hash::make('x'),
            'name' => 'Peserta Pantauan',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'asal_sekolah' => 'SMAN 1 Binjai',
            'kabupaten_kota' => 'Kota Binjai',
            'event_slug' => 'osia-2027',
            'active_session_id' => 'active-lock-token',
        ]);

        ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $participant->id,
            'started_at' => now()->subMinutes(10),
            'ends_at' => now()->addMinutes(50),
            'submitted_at' => now(),
            'correct_count' => 1,
            'wrong_count' => 0,
            'empty_count' => 0,
            'score' => 4.00,
            'status' => 'submitted',
            'seed' => 1,
        ]);

        $this->actingAs($panitia, 'web')
            ->get(route('admin.monitoring'))
            ->assertOk()
            ->assertSee('Mode Panitia (Read-Only)', false)
            ->assertSee('Peserta Pantauan')
            ->assertDontSee('Kontrol Admin')
            ->assertDontSee('Reset Sesi')
            ->assertDontSee('/reset-session', false)
            ->assertDontSee('/force-finish', false)
            ->assertDontSee('Ujian &amp; Bank Soal', false);

        $this->actingAs($panitia, 'web')
            ->get(route('admin.results'))
            ->assertOk()
            ->assertSee('Peserta Pantauan');

        $csvRes = $this->actingAs($panitia, 'web')->get(route('admin.results.export.csv'));
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));

        $pdfRes = $this->actingAs($panitia, 'web')->get(route('admin.results.export.pdf'));
        $pdfRes->assertOk();
        $this->assertSame('application/pdf', $pdfRes->headers->get('Content-Type'));
    }

    public function test_panitia_is_forbidden_from_admin_only_routes(): void
    {
        $panitia = $this->createUser(User::ROLE_PANITIA, 'panitia@osia.id');

        $exam = Exam::query()->create([
            'title' => 'Ujian Terproteksi',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
            'is_active' => true,
        ]);

        $participant = Participant::query()->create([
            'external_id' => 902,
            'registration_code' => 'OSI-902',
            'username' => 'OSIA27000902',
            'password_hash' => Hash::make('x'),
            'name' => 'Peserta Test',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'asal_sekolah' => 'SMAN 1 Binjai',
            'kabupaten_kota' => 'Kota Binjai',
            'event_slug' => 'osia-2027',
        ]);

        $session = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $participant->id,
            'started_at' => now(),
            'ends_at' => now()->addHour(),
            'status' => 'in_progress',
            'seed' => 1,
        ]);

        $this->actingAs($panitia, 'web')->get(route('admin.exams.index'))->assertForbidden();
        $this->actingAs($panitia, 'web')->post(route('admin.exams.store'), [])->assertForbidden();
        $this->actingAs($panitia, 'web')->get(route('admin.exams.questions.index', $exam))->assertForbidden();
        $this->actingAs($panitia, 'web')->get(route('admin.exams.questions.import', $exam))->assertForbidden();
        $this->actingAs($panitia, 'web')->post(route('admin.participants.reset-session', $participant))->assertForbidden();
        $this->actingAs($panitia, 'web')->post(route('admin.sessions.force-finish', $session))->assertForbidden();
        $this->actingAs($panitia, 'web')->get(route('admin.users.index'))->assertForbidden();
    }

    public function test_admin_can_create_and_delete_panitia_account_but_not_self(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN, 'admin@osia.id');

        $this->actingAs($admin, 'web')
            ->post(route('admin.users.store'), [
                'name' => 'Panitia Baru',
                'email' => 'panitia.baru@osia.id',
                'role' => 'panitia',
                'password' => 'PanitiaPass123!',
            ])
            ->assertRedirect();

        $created = User::query()->where('email', 'panitia.baru@osia.id')->firstOrFail();
        $this->assertTrue($created->isPanitia());

        // Cannot delete self
        $this->actingAs($admin, 'web')
            ->delete(route('admin.users.destroy', $admin))
            ->assertSessionHasErrors('user');
        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        // Can soft-delete other panitia account
        $this->actingAs($admin, 'web')
            ->delete(route('admin.users.destroy', $created))
            ->assertRedirect();
        $this->assertSoftDeleted('users', ['id' => $created->id]);
    }
}
