<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Participant;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSecurityAndAuditTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(
        string $role = User::ROLE_ADMIN,
        string $email = 'admin@osia.id',
        bool $isActive = true,
        bool $mustChangePassword = false,
        string $password = 'StrongPass123',
    ): User {
        return User::query()->create([
            'name' => ucfirst($role).' Test',
            'email' => $email,
            'role' => $role,
            'is_active' => $isActive,
            'must_change_password' => $mustChangePassword,
            'password' => Hash::make($password),
        ]);
    }

    private function createParticipant(): Participant
    {
        return Participant::query()->create([
            'external_id' => 777,
            'registration_code' => 'OSI-777',
            'username' => 'OSIA27000777',
            'password_hash' => Hash::make('PesertaPass123'),
            'name' => 'Peserta Test',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'asal_sekolah' => 'SMAN 1 Binjai',
            'kabupaten_kota' => 'Kota Binjai',
            'event_slug' => 'osia-2027',
        ]);
    }

    public function test_access_matrix_for_guest_participant_panitia_and_admin(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN, 'admin@osia.id');
        $panitia = $this->createUser(User::ROLE_PANITIA, 'panitia@osia.id');
        $participant = $this->createParticipant();

        $exam = Exam::query()->create([
            'title' => 'Ujian Matriks',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
            'is_active' => true,
        ]);

        // Guest redirected to admin login
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.users.index'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.audit-logs.index'))->assertRedirect(route('admin.login'));

        // Participant session rejected from /admin and admin session rejected from /dashboard
        $this->actingAs($participant, 'participant')
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.login'));

        $this->actingAs($admin, 'web')
            ->get(route('participant.dashboard'))
            ->assertRedirect(route('participant.login'));

        // Panitia: /admin redirects to monitoring; admin-only pages & mutations return 403
        $this->actingAs($panitia, 'web')
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.monitoring'));

        $this->actingAs($panitia, 'web')->get(route('admin.monitoring'))->assertOk();
        $this->actingAs($panitia, 'web')->get(route('admin.results'))->assertOk();
        $this->actingAs($panitia, 'web')->get(route('admin.results.export.csv'))->assertOk();

        $this->actingAs($panitia, 'web')->get(route('admin.exams.index'))->assertForbidden();
        $this->actingAs($panitia, 'web')->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($panitia, 'web')->get(route('admin.audit-logs.index'))->assertForbidden();
        $this->actingAs($panitia, 'web')->post(route('admin.users.store'), [])->assertForbidden();
        $this->actingAs($panitia, 'web')->post(route('admin.participants.reset-session', $participant))->assertForbidden();
        $this->actingAs($panitia, 'web')->delete(route('admin.exams.destroy', $exam))->assertForbidden();

        // Admin: full access
        $this->actingAs($admin, 'web')->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.users.index'))->assertOk();
        $this->actingAs($admin, 'web')->get(route('admin.audit-logs.index'))->assertOk();
    }

    public function test_login_redirects_by_role_and_generic_error_on_failure(): void
    {
        $this->createUser(User::ROLE_ADMIN, 'admin@osia.id');
        $this->createUser(User::ROLE_PANITIA, 'panitia@osia.id');

        // Generic error for unknown email vs wrong password
        $resUnknown = $this->post(route('admin.login.attempt'), [
            'email' => 'tidakada@osia.id',
            'password' => 'SalahPass123',
        ]);
        $resWrong = $this->post(route('admin.login.attempt'), [
            'email' => 'admin@osia.id',
            'password' => 'SalahPass123',
        ]);

        $resUnknown->assertSessionHasErrors('email');
        $resWrong->assertSessionHasErrors('email');
        $this->assertSame(
            session('errors')->first('email'),
            'Email atau password tidak sesuai.'
        );

        // Panitia login -> monitoring
        $this->post(route('admin.login.attempt'), [
            'email' => 'panitia@osia.id',
            'password' => 'StrongPass123',
        ])->assertRedirect(route('admin.monitoring'));

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));

        // Admin login -> dashboard
        $this->post(route('admin.login.attempt'), [
            'email' => 'admin@osia.id',
            'password' => 'StrongPass123',
        ])->assertRedirect(route('admin.dashboard'));
    }

    public function test_login_throttle_blocks_after_five_attempts_and_inactive_cannot_login(): void
    {
        $this->createUser(User::ROLE_ADMIN, 'inactive@osia.id', isActive: false);

        // Inactive account cannot login
        $this->post(route('admin.login.attempt'), [
            'email' => 'inactive@osia.id',
            'password' => 'StrongPass123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest('web');

        // Throttle after 5 attempts per minute for email+IP
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('admin.login.attempt'), [
                'email' => 'throttle@osia.id',
                'password' => 'WrongPass123',
            ]);
        }

        $this->post(route('admin.login.attempt'), [
            'email' => 'throttle@osia.id',
            'password' => 'WrongPass123',
        ])->assertStatus(429);
    }

    public function test_audit_logs_recorded_and_never_contain_passwords(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN, 'admin@osia.id');
        $participant = $this->createParticipant();
        $exam = Exam::query()->create([
            'title' => 'Ujian Audit',
            'event_slug' => 'osia-2027',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'duration_minutes' => 60,
            'start_at' => now()->subHour(),
            'end_at' => now()->addHour(),
            'is_active' => true,
        ]);
        $session = ExamSession::query()->create([
            'exam_id' => $exam->id,
            'participant_id' => $participant->id,
            'started_at' => now()->subMinutes(10),
            'ends_at' => now()->addMinutes(50),
            'status' => 'in_progress',
            'seed' => 1,
        ]);

        // Login
        $this->post(route('admin.login.attempt'), [
            'email' => 'admin@osia.id',
            'password' => 'StrongPass123',
        ])->assertRedirect(route('admin.dashboard'));

        // Create user
        $this->actingAs($admin, 'web')->post(route('admin.users.store'), [
            'name' => 'Panitia Baru',
            'email' => 'panitia.baru@osia.id',
            'role' => User::ROLE_PANITIA,
            'password' => 'RahasiaBaru123',
        ])->assertRedirect();

        $created = User::where('email', 'panitia.baru@osia.id')->firstOrFail();

        // Update user
        $this->actingAs($admin, 'web')->put(route('admin.users.update', $created), [
            'name' => 'Panitia Updated',
            'email' => 'panitia.baru@osia.id',
            'role' => User::ROLE_PANITIA,
        ])->assertRedirect();

        // Force finish & reset session
        $participant->update(['active_session_id' => 'lock-token-audit']);
        $this->actingAs($admin, 'web')->post(route('admin.sessions.force-finish', $session), [
            'reason' => 'Audit test force finish',
            'confirm_username' => $participant->username,
        ])->assertRedirect();
        $this->actingAs($admin, 'web')->post(route('admin.participants.reset-session', $participant), [
            'reason' => 'Audit test reset session',
        ])->assertRedirect();

        // Export CSV
        $this->actingAs($admin, 'web')->get(route('admin.results.export.csv'))->assertOk();

        $actions = AuditLog::query()->pluck('action')->all();
        $this->assertContains('login_success', $actions);
        $this->assertContains('user_created', $actions);
        $this->assertContains('user_updated', $actions);
        $this->assertContains('session_force_finished', $actions);
        $this->assertContains('participant_session_reset', $actions);
        $this->assertContains('results_exported', $actions);

        $allDetails = AuditLog::query()->pluck('details')->map(fn ($d) => json_encode($d))->implode(' ');
        $this->assertStringNotContainsString('StrongPass123', $allDetails);
        $this->assertStringNotContainsString('RahasiaBaru123', $allDetails);
    }

    public function test_account_protections_last_admin_self_action_and_must_change_password(): void
    {
        $admin = $this->createUser(User::ROLE_ADMIN, 'admin@osia.id');
        $panitia = $this->createUser(User::ROLE_PANITIA, 'panitia@osia.id');

        // Cannot deactivate self
        $this->actingAs($admin, 'web')
            ->patch(route('admin.users.toggle-active', $admin))
            ->assertForbidden();

        // Cannot demote self or last active admin
        $this->actingAs($admin, 'web')
            ->put(route('admin.users.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => User::ROLE_PANITIA,
            ])
            ->assertSessionHasErrors('user');

        $this->assertSame(User::ROLE_ADMIN, $admin->fresh()->role);

        // Reset password sets must_change_password and forces redirect to /admin/profile
        $this->actingAs($admin, 'web')
            ->post(route('admin.users.reset-password', $panitia), [
                'password' => 'TempPass1234',
            ])
            ->assertRedirect();

        $this->assertTrue($panitia->fresh()->must_change_password);

        $this->actingAs($panitia->fresh(), 'web')
            ->get(route('admin.monitoring'))
            ->assertRedirect(route('admin.profile.edit'));

        // Change password clears flag
        $this->actingAs($panitia->fresh(), 'web')
            ->put(route('admin.profile.password'), [
                'current_password' => 'TempPass1234',
                'password' => 'NewValidPass123',
                'password_confirmation' => 'NewValidPass123',
            ])
            ->assertRedirect(route('admin.monitoring'));

        $this->assertFalse($panitia->fresh()->must_change_password);
    }

    public function test_admin_create_command_and_seeder_local_guard(): void
    {
        // AdminUserSeeder must not seed in production environment
        app()->detectEnvironment(fn () => 'production');
        $this->artisan('db:seed', ['--class' => AdminUserSeeder::class, '--force' => true])->assertExitCode(0);
        $this->assertDatabaseMissing('users', ['email' => 'admin@osia.id']);
        app()->detectEnvironment(fn () => 'testing');

        $this->artisan('admin:create', [
            '--name' => 'Super Admin',
            '--email' => 'super@osia.id',
            '--password' => 'SuperAdmin123',
        ])->assertExitCode(0);

        $this->assertDatabaseHas('users', [
            'email' => 'super@osia.id',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }
}
