<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\MeetingPresence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeetingPresenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_heartbeat_tracks_active_editor_and_index_returns_presence_for_visible_meetings(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis', 'name' => 'Rina Notulis']);
        $viewer = User::factory()->create(['role' => 'member', 'name' => 'Andi Anggota']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $meeting->participants()->create(['user_id' => $viewer->id, 'name' => $viewer->name]);

        $this->actingAs($notulis)
            ->postJson(route('meetings.presence.heartbeat', $meeting), [
                'client_id' => 'client-editor',
                'status' => 'editing',
                'section' => 'content',
                'context' => ['label' => 'Isi dokumen'],
            ])
            ->assertOk()
            ->assertJsonPath('presence.0.user_id', $notulis->id)
            ->assertJsonPath('presence.0.status', 'editing')
            ->assertJsonPath('presence.0.section', 'content');

        $this->assertDatabaseHas('meeting_presences', [
            'meeting_id' => $meeting->id,
            'user_id' => $notulis->id,
            'client_id' => 'client-editor',
            'status' => 'editing',
            'section' => 'content',
        ]);

        // Viewers cannot escalate to editing status.
        $this->actingAs($viewer)
            ->postJson(route('meetings.presence.heartbeat', $meeting), [
                'client_id' => 'client-viewer',
                'status' => 'editing',
                'section' => 'content',
            ])
            ->assertOk();

        $this->assertDatabaseHas('meeting_presences', [
            'meeting_id' => $meeting->id,
            'user_id' => $viewer->id,
            'status' => 'viewing',
        ]);

        $response = $this->actingAs($viewer)
            ->getJson(route('meetings.presence.index', ['ids' => [$meeting->id]]))
            ->assertOk();

        $presence = collect($response->json('presence.'.$meeting->id));
        $this->assertCount(2, $presence);
        $this->assertTrue($presence->contains(fn (array $row) => $row['user_id'] === $notulis->id && $row['status'] === 'editing'));
        $this->assertTrue($presence->contains(fn (array $row) => $row['user_id'] === $viewer->id && $row['status'] === 'viewing'));

        $this->actingAs($notulis)
            ->deleteJson(route('meetings.presence.leave', $meeting), ['client_id' => 'client-editor'])
            ->assertOk();

        $this->assertDatabaseMissing('meeting_presences', [
            'meeting_id' => $meeting->id,
            'user_id' => $notulis->id,
            'client_id' => 'client-editor',
        ]);
    }

    public function test_stale_editor_is_not_returned_and_hidden_meeting_is_filtered_from_index(): void
    {
        $owner = User::factory()->create(['role' => 'notulis']);
        $outsider = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create([
            'created_by' => $owner->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Restricted->value,
        ]);

        MeetingPresence::query()->create([
            'meeting_id' => $meeting->id,
            'user_id' => $owner->id,
            'client_id' => 'stale-client',
            'status' => 'editing',
            'section' => 'content',
            'last_seen_at' => now()->subMinutes(5),
        ]);

        $this->actingAs($owner)
            ->getJson(route('meetings.presence.index', ['ids' => [$meeting->id]]))
            ->assertOk()
            ->assertJsonPath('presence', []);

        $this->actingAs($outsider)
            ->getJson(route('meetings.presence.index', ['ids' => [$meeting->id]]))
            ->assertOk()
            ->assertJsonPath('presence', []);

        $this->actingAs($outsider)
            ->postJson(route('meetings.presence.heartbeat', $meeting), [
                'client_id' => 'outsider-client',
                'status' => 'viewing',
            ])
            ->assertForbidden();
    }

    public function test_autosave_and_update_detect_stale_content_revision_conflict(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $otherNotulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Versi awal']]]]],
            'content_revision' => 0,
        ]);
        $meeting->participants()->create(['user_id' => $otherNotulis->id, 'name' => $otherNotulis->name]);

        $contentB = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Versi B']]]]];
        $contentC = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Versi C']]]]];

        $this->actingAs($notulis)
            ->patchJson(route('meetings.autosave', $meeting), [
                'content' => $contentB,
                'content_revision' => 0,
            ])
            ->assertOk()
            ->assertJsonPath('content_revision', 1);

        $this->assertSame(1, $meeting->fresh()->content_revision);

        $this->actingAs($otherNotulis)
            ->patchJson(route('meetings.autosave', $meeting), [
                'content' => $contentC,
                'content_revision' => 0,
            ])
            ->assertStatus(409)
            ->assertJsonPath('conflict', true)
            ->assertJsonPath('current_revision', 1);

        $this->assertSame('Versi B', $meeting->fresh()->content['content'][0]['content'][0]['text']);

        $this->actingAs($otherNotulis)
            ->patchJson(route('meetings.autosave', $meeting), [
                'content' => $contentC,
                'content_revision' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('content_revision', 2);

        $this->actingAs($notulis)
            ->patch(route('meetings.update', $meeting), [
                'title' => $meeting->title,
                'confidentiality' => 'open',
                'content' => $contentB,
                'content_revision' => 1,
            ])
            ->assertSessionHasErrors('content_revision');

        $this->actingAs($notulis)
            ->patch(route('meetings.update', $meeting), [
                'title' => $meeting->title,
                'confidentiality' => 'open',
                'content' => $contentB,
                'content_revision' => 2,
            ])
            ->assertRedirect();

        $this->assertSame(3, $meeting->fresh()->content_revision);
    }
}
