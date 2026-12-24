<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MeetingNotetakerTest extends TestCase
{
    use RefreshDatabase;

    public function test_notetaker_name_can_be_set_when_creating_a_meeting(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);

        $response = $this->actingAs($user)->post(route('meetings.store'), [
            'title' => 'Rapat Koordinasi Mingguan',
            'meeting_type' => 'weekly',
            'confidentiality' => 'division',
            'notetaker_name' => 'Tika',
        ]);

        $meeting = Meeting::query()->firstOrFail();

        $response->assertRedirect(route('meetings.edit', $meeting));
        $this->assertSame('Tika', $meeting->notetaker_name);
        $this->assertSame($user->id, $meeting->created_by);
    }

    public function test_notetaker_name_defaults_to_the_creating_user(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);

        $this->actingAs($user)->post(route('meetings.store'), [
            'title' => 'Rapat Tanpa Notulis Khusus',
            'meeting_type' => 'weekly',
            'confidentiality' => 'division',
        ])->assertRedirect();

        $this->assertSame($user->name, Meeting::query()->firstOrFail()->notetaker_name);
    }

    public function test_notetaker_name_can_be_changed_from_the_edit_form(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($user)->patch(route('meetings.update', $meeting), [
            'title' => $meeting->title,
            'confidentiality' => Confidentiality::Open->value,
            'notetaker_name' => 'Tika',
        ])->assertRedirect(route('meetings.show', $meeting));

        $this->assertSame('Tika', $meeting->fresh()->notetaker_name);
    }

    public function test_creation_can_select_active_notetaker_and_approver_users(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $notetaker = User::factory()->create(['role' => 'notulis', 'job_title' => 'Notulis']);
        $approver = User::factory()->create(['role' => 'manager', 'job_title' => 'Manager']);

        $response = $this->actingAs($creator)->post(route('meetings.store'), [
            'title' => 'Rapat Dengan Penanggung Jawab',
            'meeting_type' => 'weekly',
            'confidentiality' => 'open',
            'notetaker_id' => $notetaker->id,
            'approver_id' => $approver->id,
        ]);

        $meeting = Meeting::query()->firstOrFail();

        $response->assertRedirect(route('meetings.edit', $meeting));
        $this->assertSame($notetaker->id, $meeting->notetaker_id);
        $this->assertSame($notetaker->name, $meeting->notetaker_name);
        $this->assertSame($approver->id, $meeting->approver_id);
        $this->assertNull($meeting->approver_name);
    }

    public function test_create_page_contains_all_active_templates_and_user_picker_data(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $notetaker = User::factory()->create(['role' => 'notulis']);

        $this->actingAs($creator)
            ->get(route('meetings.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Meetings/Create')
                ->has('templates')
                ->where('users', fn ($users) => collect($users)->contains(fn ($user) => $user['id'] === $notetaker->id))
            );
    }

    public function test_opening_the_create_page_does_not_create_a_draft(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);

        $this->actingAs($creator)
            ->get(route('meetings.create'))
            ->assertOk();

        $this->assertDatabaseCount('meetings', 0);
    }
}
