<?php

namespace Tests\Feature;

use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\User;
use App\Services\MeetingTagSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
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

    public function test_encrypted_document_is_created_with_ciphertext_and_key_material(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $wrapper = $this->wrapper();
        $material = $this->material();

        $this->actingAs($creator)->post(route('meetings.store'), [
            'title' => 'Rapat Rahasia',
            'meeting_type' => 'division',
            'confidentiality' => 'open',
            'content' => $wrapper,
            'e2e' => $material,
        ])->assertRedirect();

        $meeting = Meeting::query()->latest('id')->firstOrFail();

        $this->assertTrue($meeting->isE2eEncrypted());
        $this->assertSame(1, $meeting->content['__mom_e2e']);
        $this->assertSame($wrapper['ciphertext'], $meeting->content['ciphertext']);
        $this->assertNull($meeting->getRawOriginal('content_text'));
        $this->assertSame($material['wrapped_key'], $meeting->getRawOriginal('e2e_wrapped_key'));
    }

    public function test_create_rejects_key_material_with_plaintext_content(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);

        $this->actingAs($creator)->post(route('meetings.store'), [
            'title' => 'Rapat Rahasia',
            'meeting_type' => 'division',
            'confidentiality' => 'open',
            'content' => [
                'type' => 'doc',
                'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Bocor']]]],
            ],
            'e2e' => $this->material(),
        ])->assertSessionHasErrors('content');

        $this->assertDatabaseCount('meetings', 0);
    }

    public function test_create_rejects_ciphertext_without_key_material(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);

        $this->actingAs($creator)->post(route('meetings.store'), [
            'title' => 'Rapat Rahasia',
            'meeting_type' => 'division',
            'confidentiality' => 'open',
            'content' => $this->wrapper(),
        ])->assertSessionHasErrors('content');

        $this->assertDatabaseCount('meetings', 0);
    }

    public function test_create_logs_encryption_enabled(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);

        $this->actingAs($creator)->post(route('meetings.store'), [
            'title' => 'Rapat Rahasia',
            'meeting_type' => 'division',
            'confidentiality' => 'open',
            'content' => $this->wrapper(),
            'e2e' => $this->material(),
        ])->assertRedirect();

        $meeting = Meeting::query()->latest('id')->firstOrFail();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'meeting.encryption_enabled',
            'meeting_id' => $meeting->id,
        ]);
    }

    public function test_create_does_not_sync_tags_for_encrypted_document(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);

        $this->mock(MeetingTagSynchronizer::class)->shouldNotReceive('sync');

        $this->actingAs($creator)->post(route('meetings.store'), [
            'title' => 'Rapat Rahasia',
            'meeting_type' => 'division',
            'confidentiality' => 'open',
            'content' => $this->wrapper(),
            'e2e' => $this->material(),
        ])->assertRedirect();
    }

    public function test_show_returns_empty_html_and_encryption_material(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);

        $this->actingAs($creator)->get(route('meetings.show', $meeting))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('meeting.is_e2e_encrypted', true)
                ->where('contentHtml', '')
                ->where('encryption.kdf_iterations', 310000)
                ->where('can.generateAi', false));
    }

    public function test_update_stores_new_wrapper_and_keeps_content_text_null(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);
        $newWrapper = $this->wrapper();

        $this->actingAs($creator)->patch(route('meetings.update', $meeting), [
            'title' => $meeting->title,
            'confidentiality' => 'open',
            'content' => $newWrapper,
        ])->assertRedirect();

        $fresh = $meeting->fresh();

        $this->assertSame(1, $fresh->content['__mom_e2e']);
        $this->assertSame($newWrapper['ciphertext'], $fresh->content['ciphertext']);
        $this->assertNull($fresh->getRawOriginal('content_text'));
    }

    public function test_autosave_stores_wrapper(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);
        $newWrapper = $this->wrapper();

        $this->actingAs($creator)->patchJson(route('meetings.autosave', $meeting), [
            'content' => $newWrapper,
        ])->assertOk();

        $fresh = $meeting->fresh();

        $this->assertSame(1, $fresh->content['__mom_e2e']);
        $this->assertSame($newWrapper['ciphertext'], $fresh->content['ciphertext']);
        $this->assertNull($fresh->getRawOriginal('content_text'));
    }

    public function test_update_rejects_plaintext_for_encrypted_document(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);

        $this->actingAs($creator)->patch(route('meetings.update', $meeting), [
            'title' => $meeting->title,
            'confidentiality' => 'open',
            'content' => $this->plainContent('Bocor'),
        ])->assertSessionHasErrors('content');

        $this->assertSame(1, $meeting->fresh()->content['__mom_e2e']);
    }

    public function test_autosave_rejects_plaintext_for_encrypted_document(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);

        $this->actingAs($creator)->patchJson(route('meetings.autosave', $meeting), [
            'content' => $this->plainContent('Bocor'),
        ])->assertStatus(422)->assertJsonValidationErrors('content');

        $this->assertSame(1, $meeting->fresh()->content['__mom_e2e']);
    }

    public function test_restore_version_keeps_wrapper(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);
        $versionWrapper = $this->wrapper();

        $version = $meeting->versions()->create([
            'version' => 1,
            'content' => $versionWrapper,
            'content_text' => null,
            'reason' => 'snapshot',
            'created_by' => $creator->id,
        ]);

        $this->mock(MeetingTagSynchronizer::class)->shouldNotReceive('sync');

        $this->actingAs($creator)->post(route('meetings.versions.restore', [
            'meeting' => $meeting,
            'version' => $version,
        ]))->assertRedirect();

        $fresh = $meeting->fresh();

        $this->assertSame(1, $fresh->content['__mom_e2e']);
        $this->assertSame($versionWrapper['ciphertext'], $fresh->content['ciphertext']);
        $this->assertNull($fresh->getRawOriginal('content_text'));
    }

    public function test_finalize_snapshots_wrapper_without_content_text(): void
    {
        Notification::fake();

        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator, [
            'status' => MeetingStatus::Draft->value,
        ]);

        $this->actingAs($creator)->post(route('meetings.finalize', $meeting))->assertRedirect();

        $version = $meeting->versions()->latest('version')->firstOrFail();

        $this->assertSame(1, $version->content['__mom_e2e']);
        $this->assertNull($version->content_text);
    }

    public function test_creator_can_change_encryption_password(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);
        $newMaterial = $this->material();
        $newMaterial['current_wrapped_key'] = $meeting->getRawOriginal('e2e_wrapped_key');

        $this->actingAs($creator)
            ->patch(route('meetings.encryption.password', $meeting), $newMaterial)
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $meeting->fresh();

        $this->assertSame($newMaterial['wrapped_key'], $fresh->getRawOriginal('e2e_wrapped_key'));
        $this->assertSame($newMaterial['kdf_salt'], $fresh->getRawOriginal('e2e_kdf_salt'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'meeting.encryption_password_changed',
            'meeting_id' => $meeting->id,
        ]);
    }

    public function test_password_change_is_rejected_for_plaintext_document(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $creator->id,
            'confidentiality' => 'open',
            'status' => MeetingStatus::Draft->value,
        ]);

        $material = $this->material();
        $material['current_wrapped_key'] = base64_encode(random_bytes(60));

        $this->actingAs($creator)
            ->patch(route('meetings.encryption.password', $meeting), $material)
            ->assertStatus(422);
    }

    public function test_unrelated_user_cannot_change_encryption_password(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $outsider = User::factory()->create(['role' => 'member']);
        $meeting = $this->encryptedMeeting($creator);
        $material = $this->material();
        $material['current_wrapped_key'] = $meeting->getRawOriginal('e2e_wrapped_key');

        $this->actingAs($outsider)
            ->patch(route('meetings.encryption.password', $meeting), $material)
            ->assertForbidden();
    }

    public function test_another_editor_cannot_change_encryption_password(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $editor = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);
        $material = $this->material();
        $material['current_wrapped_key'] = $meeting->getRawOriginal('e2e_wrapped_key');

        $this->actingAs($editor)
            ->patch(route('meetings.encryption.password', $meeting), $material)
            ->assertForbidden();
    }

    public function test_password_change_rejects_stale_wrapped_key(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);
        $original = $meeting->getRawOriginal('e2e_wrapped_key');
        $material = $this->material();
        $material['current_wrapped_key'] = base64_encode(random_bytes(60));

        $this->actingAs($creator)
            ->patch(route('meetings.encryption.password', $meeting), $material)
            ->assertSessionHasErrors('current_wrapped_key');

        $this->assertSame($original, $meeting->fresh()->getRawOriginal('e2e_wrapped_key'));
    }

    public function test_password_change_rejects_invalid_key_material(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);
        $material = $this->material();
        $material['current_wrapped_key'] = $meeting->getRawOriginal('e2e_wrapped_key');
        $material['wrapped_key'] = 'short';

        $this->actingAs($creator)
            ->patch(route('meetings.encryption.password', $meeting), $material)
            ->assertSessionHasErrors('wrapped_key');
    }

    public function test_unlock_is_recorded_in_audit(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);

        $this->actingAs($creator)
            ->postJson(route('meetings.encryption.unlock', $meeting))
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'meeting.encryption_unlocked',
            'meeting_id' => $meeting->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function plainContent(string $text): array
    {
        return [
            'type' => 'doc',
            'content' => [[
                'type' => 'paragraph',
                'content' => [['type' => 'text', 'text' => $text]],
            ]],
        ];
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
            'status' => MeetingStatus::Draft->value,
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
