<?php

namespace Tests\Feature;

use App\Models\Participant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ParticipantSyncApiTest extends TestCase
{
    use RefreshDatabase;

    private string $token = 'test-sync-token';

    private string $secret = 'test-sync-secret';

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function samplePayload(array $overrides = []): array
    {
        return array_merge([
            'external_id' => 123,
            'registration_code' => 'OSI-20261220-AB12C',
            'username' => 'OSIA27000123',
            'password_hash' => password_hash('SecretPass123!', PASSWORD_BCRYPT, ['cost' => 4]),
            'name' => 'Budi Santoso',
            'jenjang' => 'SMA',
            'bidang_lomba' => 'Fisika',
            'asal_sekolah' => 'SMAN 1 Binjai',
            'kabupaten_kota' => 'Kota Binjai',
            'event_slug' => 'olimpiade-sains-binjai-2027',
            'event_exam_date' => '2027-01-30',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postSigned(
        array $payload,
        ?string $token = null,
        ?int $timestamp = null,
        ?string $signatureOverride = null,
    ) {
        $rawBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $ts = $timestamp ?? time();
        $signature = $signatureOverride ?? hash_hmac('sha256', $ts.'.'.$rawBody, $this->secret);

        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'X-Timestamp' => (string) $ts,
            'X-Signature' => $signature,
        ];

        if ($token !== '') {
            $headers['Authorization'] = 'Bearer '.($token ?? $this->token);
        }

        return $this->call('POST', '/api/participants/sync', [], [], [], $this->transformHeadersToServerVars($headers), $rawBody);
    }

    public function test_rejects_missing_or_wrong_bearer_token(): void
    {
        $this->postSigned($this->samplePayload(), '')->assertStatus(401);
        $this->postSigned($this->samplePayload(), 'wrong-token')->assertStatus(401);
    }

    public function test_rejects_missing_or_expired_timestamp(): void
    {
        $payload = $this->samplePayload();

        // Expired past (> 300s)
        $this->postSigned($payload, $this->token, time() - 301)->assertStatus(403);

        // Expired future (> 300s)
        $this->postSigned($payload, $this->token, time() + 301)->assertStatus(403);
    }

    public function test_rejects_invalid_or_tampered_hmac_signature(): void
    {
        $payload = $this->samplePayload();
        $rawBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $ts = time();

        // Invalid signature
        $this->postSigned($payload, $this->token, $ts, 'deadbeef')->assertStatus(403);

        // Signature computed for different body
        $tamperedSig = hash_hmac('sha256', $ts.'.'.$rawBody.' ', $this->secret);
        $this->postSigned($payload, $this->token, $ts, $tamperedSig)->assertStatus(403);
    }

    public function test_sync_creates_participant_and_stores_password_hash_verbatim_without_leaking_it(): void
    {
        $rawHash = password_hash('PortalPassword99!', PASSWORD_BCRYPT, ['cost' => 4]);
        $payload = $this->samplePayload(['password_hash' => $rawHash]);

        $response = $this->postSigned($payload);

        $response->assertStatus(201)
            ->assertExactJson([
                'status' => 'ok',
                'external_id' => 123,
            ])
            ->assertJsonMissing(['password_hash' => $rawHash]);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $participant = Participant::query()->where('external_id', 123)->firstOrFail();
        $this->assertSame($rawHash, $participant->password_hash);
        $this->assertTrue(Hash::check('PortalPassword99!', $participant->password_hash));
    }

    public function test_sync_is_idempotent_and_updates_password_hash_on_reset(): void
    {
        $payload1 = $this->samplePayload([
            'password_hash' => password_hash('OldPass123!', PASSWORD_BCRYPT, ['cost' => 4]),
        ]);
        $this->postSigned($payload1)->assertStatus(201);

        $newHash = password_hash('NewPass456!', PASSWORD_BCRYPT, ['cost' => 4]);
        $payload2 = $this->samplePayload([
            'name' => 'Budi Santoso Updated',
            'password_hash' => $newHash,
        ]);
        $this->postSigned($payload2)->assertStatus(200);

        $this->assertSame(1, Participant::query()->count());

        $participant = Participant::query()->where('external_id', 123)->firstOrFail();
        $this->assertSame('Budi Santoso Updated', $participant->name);
        $this->assertSame($newHash, $participant->password_hash);
        $this->assertTrue(Hash::check('NewPass456!', $participant->password_hash));
        $this->assertFalse(Hash::check('OldPass123!', $participant->password_hash));
    }

    public function test_sync_rejects_duplicate_username_for_different_external_id(): void
    {
        $this->postSigned($this->samplePayload(['external_id' => 1, 'username' => 'OSIA27000001']))
            ->assertStatus(201);

        $this->postSigned($this->samplePayload(['external_id' => 2, 'username' => 'OSIA27000001']))
            ->assertStatus(422);
    }
}
