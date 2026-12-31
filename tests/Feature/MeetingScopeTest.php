<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Models\ActionItem;
use App\Models\Division;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MeetingScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_mine_scope_only_lists_documents_created_by_the_user(): void
    {
        $division = Division::factory()->create();
        $actor = User::factory()->create(['division_id' => $division->id]);
        $other = User::factory()->create(['division_id' => $division->id]);

        $own = Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $actor->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $other->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($actor)
            ->get(route('meetings.index', ['scope' => 'mine']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Meetings/Index')
                ->where('filters.scope', 'mine')
                ->has('meetings.data', 1)
                ->where('meetings.data.0.id', $own->id)
            );
    }

    public function test_involved_scope_lists_directly_involved_documents_only(): void
    {
        $division = Division::factory()->create();
        $actor = User::factory()->create(['division_id' => $division->id]);
        $other = User::factory()->create(['division_id' => $division->id]);

        Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $actor->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $participantMeeting = Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $other->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $participantMeeting->participants()->create([
            'user_id' => $actor->id,
            'name' => $actor->name,
        ]);

        $picMeeting = Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $other->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        ActionItem::factory()->create([
            'meeting_id' => $picMeeting->id,
            'pic_id' => $actor->id,
        ]);

        Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $other->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($actor)
            ->get(route('meetings.index', ['scope' => 'involved']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Meetings/Index')
                ->where('filters.scope', 'involved')
                ->has('meetings.data', 2)
                ->where('meetings.data', fn ($data) => collect($data)->pluck('id')->sort()->values()->all()
                    === collect([$picMeeting->id, $participantMeeting->id])->sort()->values()->all())
            );
    }

    public function test_involved_scope_and_related_page_share_the_same_involvement_rule(): void
    {
        $division = Division::factory()->create();
        $actor = User::factory()->create(['division_id' => $division->id]);
        $other = User::factory()->create(['division_id' => $division->id]);

        $owned = Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $actor->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $divisionTagged = Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $other->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $divisionTagged->tags()->create([
            'type' => 'division',
            'target_id' => $division->id,
            'target_name' => $division->name,
        ]);

        $approverMeeting = Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $other->id,
            'approver_id' => $actor->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $expected = collect([$divisionTagged->id, $approverMeeting->id])->sort()->values()->all();

        $this->actingAs($actor)
            ->get(route('meetings.index', ['scope' => 'involved']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Meetings/Index')
                ->has('meetings.data', 2)
                ->where('meetings.data', fn ($data) => collect($data)->pluck('id')->sort()->values()->all() === $expected)
            );

        $this->actingAs($actor)
            ->get(route('related.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Related/Index')
                ->has('meetings', 2)
                ->where('meetings', fn ($data) => collect($data)->pluck('id')->sort()->values()->all() === $expected)
            );

        $this->assertNotContains($owned->id, $expected);
    }
}
