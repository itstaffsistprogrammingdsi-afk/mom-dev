<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Models\Division;
use App\Models\Meeting;
use App\Models\MeetingMemberExclusion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeetingMemberSyncTest extends TestCase
{
    use RefreshDatabase;

    private function divisionMentionContent(Division $division): array
    {
        return [
            'type' => 'doc',
            'content' => [[
                'type' => 'paragraph',
                'content' => [[
                    'type' => 'mention',
                    'attrs' => ['id' => $division->id, 'label' => $division->name, 'type' => 'division'],
                ]],
            ]],
        ];
    }

    public function test_division_mention_adds_all_active_division_members_as_participants(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $division = Division::factory()->create(['name' => 'Divisi Operasional']);
        $memberA = User::factory()->create(['role' => 'member', 'division_id' => $division->id]);
        $memberB = User::factory()->create(['role' => 'member', 'division_id' => $division->id]);
        $inactive = User::factory()->create(['role' => 'member', 'division_id' => $division->id, 'is_active' => false]);
        $manual = User::factory()->create(['role' => 'member']);

        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'division_id' => $division->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
        ]);
        $meeting->participants()->create([
            'user_id' => $manual->id,
            'name' => $manual->name,
            'email' => $manual->email,
            'source' => 'manual',
        ]);

        $this->actingAs($notulis)
            ->patchJson(route('meetings.autosave', $meeting), [
                'content' => $this->divisionMentionContent($division),
            ])
            ->assertOk();

        $this->assertDatabaseHas('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $memberA->id,
            'source' => 'division_mention',
        ]);
        $this->assertDatabaseHas('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $memberB->id,
            'source' => 'division_mention',
        ]);
        $this->assertDatabaseHas('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $manual->id,
            'source' => 'manual',
        ]);
        $this->assertDatabaseMissing('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $inactive->id,
        ]);
        $this->assertSame(3, $meeting->participants()->count());
    }

    public function test_removed_individual_is_excluded_until_manually_added_back(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $division = Division::factory()->create();
        $memberA = User::factory()->create(['role' => 'member', 'division_id' => $division->id]);
        $memberB = User::factory()->create(['role' => 'member', 'division_id' => $division->id]);

        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'division_id' => $division->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
        ]);

        $this->actingAs($notulis)
            ->patchJson(route('meetings.autosave', $meeting), [
                'content' => $this->divisionMentionContent($division),
            ])
            ->assertOk();

        $this->actingAs($notulis)
            ->delete(route('meetings.members.destroy', ['meeting' => $meeting, 'user' => $memberA]))
            ->assertRedirect();

        $this->assertDatabaseMissing('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $memberA->id,
        ]);
        $this->assertDatabaseHas('meeting_member_exclusions', [
            'meeting_id' => $meeting->id,
            'user_id' => $memberA->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'meeting.member_removed',
            'meeting_id' => $meeting->id,
        ]);

        $this->actingAs($notulis)
            ->patchJson(route('meetings.autosave', $meeting), [
                'content' => $this->divisionMentionContent($division),
            ])
            ->assertOk();

        $this->assertDatabaseMissing('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $memberA->id,
        ]);
        $this->assertDatabaseHas('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $memberB->id,
        ]);

        $this->actingAs($notulis)
            ->post(route('meetings.members.store', $meeting), ['user_id' => $memberA->id])
            ->assertRedirect();

        $this->assertDatabaseHas('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $memberA->id,
            'source' => 'manual',
        ]);
        $this->assertDatabaseMissing('meeting_member_exclusions', [
            'meeting_id' => $meeting->id,
            'user_id' => $memberA->id,
        ]);

        $this->actingAs($notulis)
            ->patchJson(route('meetings.autosave', $meeting), [
                'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
            ])
            ->assertOk();

        $this->assertDatabaseHas('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $memberA->id,
            'source' => 'manual',
        ]);
        $this->assertDatabaseMissing('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $memberB->id,
        ]);
    }

    public function test_outsider_cannot_add_or_remove_members(): void
    {
        $owner = User::factory()->create(['role' => 'notulis']);
        $outsider = User::factory()->create(['role' => 'member']);
        $target = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create([
            'created_by' => $owner->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Restricted->value,
        ]);

        $this->actingAs($outsider)
            ->post(route('meetings.members.store', $meeting), ['user_id' => $target->id])
            ->assertForbidden();

        $this->actingAs($owner)
            ->post(route('meetings.members.store', $meeting), ['user_id' => $target->id])
            ->assertRedirect();

        $this->actingAs($outsider)
            ->delete(route('meetings.members.destroy', ['meeting' => $meeting, 'user' => $target]))
            ->assertForbidden();
    }
}
