<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\UserRole;
use App\Models\Division;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MeetingPriorityTest extends TestCase
{
    use RefreshDatabase;

    public function test_priority_can_be_set_when_creating_meeting(): void
    {
        $division = Division::factory()->create();
        $notulis = User::factory()->create([
            'role' => UserRole::Notulis,
            'division_id' => $division->id,
        ]);

        $this->actingAs($notulis)
            ->post(route('meetings.store'), [
                'title' => 'Rapat mendesak',
                'meeting_type' => 'weekly',
                'confidentiality' => Confidentiality::Open->value,
                'priority' => 'urgent',
                'division_id' => $division->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('meetings', [
            'title' => 'Rapat mendesak',
            'priority' => 'urgent',
        ]);
    }

    public function test_meeting_list_can_filter_by_priority(): void
    {
        $division = Division::factory()->create();
        $user = User::factory()->create([
            'role' => UserRole::Admin,
            'division_id' => $division->id,
        ]);

        $urgent = Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
            'priority' => 'urgent',
        ]);
        Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
            'priority' => 'low',
        ]);

        $this->actingAs($user)
            ->get(route('meetings.index', ['priority' => 'urgent']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Meetings/Index')
                ->where('filters.priority', 'urgent')
                ->has('meetings.data', 1)
                ->where('meetings.data.0.id', $urgent->id)
            );
    }
}
