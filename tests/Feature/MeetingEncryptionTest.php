<?php

namespace Tests\Feature;

use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeetingEncryptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_meeting_persists_e2e_columns(): void
    {
        $meeting = Meeting::factory()->create([
            'is_e2e_encrypted' => true,
            'e2e_wrapped_key' => $this->material()['wrapped_key'],
            'e2e_kdf_salt' => $this->material()['kdf_salt'],
            'e2e_kdf_iterations' => 310000,
            'e2e_version' => 1,
        ]);

        $fresh = $meeting->fresh();

        $this->assertTrue($fresh->isE2eEncrypted());
        $this->assertSame(310000, $fresh->e2eEncryptionPayload()['kdf_iterations']);
    }

    /**
     * @return array<string, mixed>
     */
    private function wrapper(): array
    {
        return [
            '__mom_e2e' => 1,
            'v' => 1,
            'nonce' => base64_encode(random_bytes(12)),
            'ciphertext' => base64_encode(random_bytes(64)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function material(): array
    {
        return [
            'wrapped_key' => base64_encode(random_bytes(60)),
            'kdf_salt' => base64_encode(random_bytes(16)),
            'kdf_iterations' => 310000,
            'version' => 1,
        ];
    }

    private function encryptedMeeting(User $creator, array $overrides = []): Meeting
    {
        $material = $this->material();

        return Meeting::factory()->create([
            'created_by' => $creator->id,
            'confidentiality' => 'open',
            'content' => $this->wrapper(),
            'content_text' => null,
            'is_e2e_encrypted' => true,
            'e2e_wrapped_key' => $material['wrapped_key'],
            'e2e_kdf_salt' => $material['kdf_salt'],
            'e2e_kdf_iterations' => 310000,
            'e2e_version' => 1,
            ...$overrides,
        ]);
    }
}
