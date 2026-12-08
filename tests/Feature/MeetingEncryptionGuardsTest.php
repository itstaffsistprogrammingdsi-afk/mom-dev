<?php

namespace Tests\Feature;

use App\Enums\MeetingStatus;
use App\Mail\MeetingSharedMail;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MeetingEncryptionGuardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_pdf_and_docx_are_forbidden(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);

        $this->actingAs($creator)->get(route('meetings.export.pdf', $meeting))->assertForbidden();
        $this->actingAs($creator)->get(route('meetings.export.word', $meeting))->assertForbidden();
    }

    public function test_ai_endpoints_are_forbidden(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);

        $this->actingAs($creator)->post(route('meetings.ai.generate', $meeting))->assertForbidden();
        $this->actingAs($creator)->getJson(route('meetings.ai.status', $meeting))->assertForbidden();

        $summary = $meeting->summaries()->create([
            'scope' => 'meeting',
            'content' => [],
            'version' => 1,
            'status' => 'draft',
            'generation_status' => 'completed',
            'language' => 'id',
            'generated_by' => $creator->id,
        ]);

        $this->actingAs($creator)->post(route('ai-summaries.approve', $summary))->assertForbidden();
        $this->actingAs($creator)->post(route('ai-summaries.reject', $summary))->assertForbidden();
        $this->actingAs($creator)->post(route('ai-summaries.apply', $summary))->assertForbidden();
    }

    public function test_collab_token_is_forbidden_and_edit_page_has_no_collab(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);

        $this->actingAs($creator)->post(route('collab.token', $meeting))->assertForbidden();

        $this->actingAs($creator)->get(route('meetings.edit', $meeting))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('collab', null));
    }

    public function test_tracko_push_and_retry_are_forbidden(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);

        $this->actingAs($creator)->postJson(route('meetings.tracko.store', $meeting), [
            'board_id' => (string) Str::uuid(),
        ])->assertForbidden();

        $this->actingAs($creator)->postJson(route('meetings.tracko.retry', $meeting))->assertForbidden();
        $this->actingAs($creator)->getJson(route('meetings.tracko.status', $meeting))->assertForbidden();
    }

    public function test_action_item_from_encrypted_meeting_cannot_be_pushed_to_tracko(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);

        $item = $meeting->actionItems()->create([
            'title' => 'Tindak lanjut',
            'status' => 'new',
            'created_by' => $creator->id,
        ]);

        $this->actingAs($creator)->postJson(route('action-items.tracko.store', $item), [
            'board_id' => (string) Str::uuid(),
        ])->assertForbidden();
    }

    public function test_share_rejects_pdf_attachment(): void
    {
        Mail::fake();

        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);

        $this->actingAs($creator)->post(route('meetings.share', $meeting), [
            'recipients' => 'satu@example.com',
            'include_pdf' => true,
        ])->assertSessionHasErrors('include_pdf');

        Mail::assertNothingSent();
    }

    public function test_share_link_only_still_sends_email(): void
    {
        Mail::fake();

        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);

        $this->actingAs($creator)->post(route('meetings.share', $meeting), [
            'recipients' => 'satu@example.com',
            'include_pdf' => false,
        ])->assertRedirect()->assertSessionHas('success');

        Mail::assertSent(MeetingSharedMail::class, 1);
    }

    public function test_secret_encrypted_share_does_not_require_share_password(): void
    {
        Mail::fake();

        $creator = User::factory()->create(['role' => 'notulis']);
        $recipient = User::factory()->create(['role' => 'member']);
        $meeting = $this->encryptedMeeting($creator, ['confidentiality' => 'secret']);
        $meeting->participants()->create([
            'user_id' => $recipient->id,
            'name' => $recipient->name,
            'email' => $recipient->email,
        ]);

        $this->actingAs($creator)->post(route('meetings.share', $meeting), [
            'recipients' => $recipient->email,
            'include_pdf' => false,
            'confirm_share' => true,
        ])->assertRedirect()->assertSessionHas('success');

        Mail::assertSent(MeetingSharedMail::class, 1);
        $this->assertNull($meeting->fresh()->share_password_hash);
    }

    public function test_global_search_excludes_encrypted_documents(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $encrypted = $this->encryptedMeeting($creator, ['title' => 'Alpha Enkripsi']);
        $plain = Meeting::factory()->create([
            'title' => 'Alpha Terbuka',
            'content_text' => 'Alpha terbuka',
            'confidentiality' => 'open',
        ]);

        $this->actingAs($creator)
            ->getJson(route('global-search', ['q' => 'Alpha']))
            ->assertOk()
            ->assertJsonCount(1, 'meetings')
            ->assertJsonPath('meetings.0.id', $plain->id);

        $this->assertNotSame($encrypted->id, $plain->id);
    }

    public function test_meeting_list_search_matches_title_but_not_ciphertext(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator, ['title' => 'Alpha Enkripsi']);

        $this->actingAs($creator)
            ->get(route('meetings.index', ['search' => 'Alpha']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('meetings.data.0.id', $meeting->id));
    }

    public function test_tracko_policy_denies_encrypted_meeting(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->encryptedMeeting($creator);

        $this->assertFalse($creator->can('pushToTracko', $meeting));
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
     * @param  array<string, mixed>  $overrides
     */
    private function encryptedMeeting(User $creator, array $overrides = []): Meeting
    {
        return Meeting::factory()->create([
            'created_by' => $creator->id,
            'confidentiality' => 'open',
            'status' => MeetingStatus::Draft->value,
            'content' => $this->wrapper(),
            'content_text' => null,
            'is_e2e_encrypted' => true,
            'e2e_wrapped_key' => base64_encode(random_bytes(60)),
            'e2e_kdf_salt' => base64_encode(random_bytes(16)),
            'e2e_kdf_iterations' => 310000,
            'e2e_version' => 1,
            ...$overrides,
        ]);
    }
}
