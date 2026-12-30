<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ParticipantAuthAndSessionLockTest extends TestCase
{
    use RefreshDatabase;

    private function createParticipant(string $password = 'PortalPass123!'): Participant
    {
        return Participant::query()->create([
            'external_id' => 501,
            'registration_code' => 'OSI-20261220-TST01',
            'username' => 'OSIA27000501',
            'password_hash' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 4]),
            'name' => 'Siti Rahma',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'asal_sekolah' => 'SMAN 1 Binjai',
            'kabupaten_kota' => 'Kota Binjai',
            'event_slug' => 'olimpiade-sains-binjai-2027',
            'event_exam_date' => '2027-01-30',
        ]);
    }

    public function test_participant_can_login_with_synced_password_hash(): void
    {
        $participant = $this->createParticipant('PortalPass123!');

        $this->post('/login', [
            'username' => 'OSIA27000501',
            'password' => 'WrongPassword',
        ])->assertSessionHasErrors('username');
        $this->assertGuest('participant');

        $this->post('/login', [
            'username' => 'OSIA27000501',
            'password' => 'PortalPass123!',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($participant, 'participant');
        $this->assertNotNull($participant->fresh()->active_session_id);
    }

    public function test_single_session_lock_blocks_second_device_and_logout_releases_it(): void
    {
        $participant = $this->createParticipant('PortalPass123!');

        // Simulate active session on Device 1
        $participant->update([
            'active_session_id' => 'device-1-session-id',
            'session_expires_at' => now()->addHours(2),
        ]);

        // Device 2 tries to login while Device 1 holds active lock
        $this->post('/login', [
            'username' => 'OSIA27000501',
            'password' => 'PortalPass123!',
        ])->assertSessionHasErrors('username');
        $this->assertGuest('participant');

        // Simulate Device 1 logging out cleanly
        $participant->update(['active_session_id' => null, 'session_expires_at' => null]);

        // Now Device 2 can login
        $this->post('/login', [
            'username' => 'OSIA27000501',
            'password' => 'PortalPass123!',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($participant, 'participant');
    }

    public function test_admin_reset_session_invalidates_old_session_and_allows_relogin(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin@osia.id',
            'role' => 'admin',
            'password' => Hash::make('AdminPass123!'),
        ]);

        $participant = $this->createParticipant('PortalPass123!');

        // Participant logs in
        $this->post('/login', [
            'username' => 'OSIA27000501',
            'password' => 'PortalPass123!',
        ])->assertRedirect('/dashboard');

        $this->get('/dashboard')->assertOk();

        // Admin resets participant session lock
        $this->actingAs($admin, 'web')
            ->post(route('admin.participants.reset-session', $participant), [
                'reason' => 'Perangkat peserta bermasalah',
            ])
            ->assertRedirect();

        $this->assertNull($participant->fresh()->active_session_id);

        // Old participant session gets kicked out on next request
        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest('participant');

        // Re-login succeeds cleanly
        $this->post('/login', [
            'username' => 'OSIA27000501',
            'password' => 'PortalPass123!',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($participant, 'participant');
    }
}
