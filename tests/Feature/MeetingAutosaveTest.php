<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\Confidentiality;
use App\Enums\LocationType;
use App\Enums\MeetingStatus;
use App\Models\Division;
use App\Models\Location;
use App\Models\Meeting;
use App\Models\MeetingTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeetingAutosaveTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_create_request_creates_a_draft_for_autosave(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $participant = User::factory()->create(['role' => 'member']);
        $division = $creator->division;
        $location = Location::query()->create([
            'name' => 'Kantor Pusat',
            'slug' => 'kantor-pusat',
            'type' => LocationType::Office->value,
        ]);
        $template = MeetingTemplate::query()->create([
            'name' => 'Template Autosave',
            'document_type' => 'meeting',
            'meeting_type' => 'weekly',
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
            'is_active' => true,
        ]);
        $content = [
            'type' => 'doc',
            'content' => [[
                'type' => 'paragraph',
                'content' => [['type' => 'text', 'text' => 'Draft tersimpan otomatis.']],
            ]],
        ];

        $response = $this->actingAs($creator)
            ->withHeader('Accept', 'application/json')
            ->post(route('meetings.store'), [
                'title' => 'Draft Autosave Pertama',
                'meeting_type' => 'weekly',
                'meeting_template_id' => $template->id,
                'division_id' => $division?->id,
                'location_id' => $location->id,
                'notetaker_id' => $creator->id,
                'scheduled_at' => '2026-12-25 10:00:00',
                'location' => 'Ruang Utama',
                'meeting_link' => 'https://meet.example.test/weekly',
                'agenda' => 'Agenda awal',
                'confidentiality' => 'open',
                'priority' => 'urgent',
                'participant_ids' => [$participant->id],
                'content' => $content,
            ]);

        $meeting = Meeting::query()->firstOrFail();

        $response
            ->assertOk()
            ->assertJsonPath('meeting_id', $meeting->id)
            ->assertJsonPath('edit_url', route('meetings.edit', $meeting))
            ->assertJsonStructure(['saved_at', 'content_revision', 'nomor_notulensi']);

        $this->assertSame('Draft Autosave Pertama', $meeting->title);
        $this->assertSame($template->id, $meeting->meeting_template_id);
        $this->assertSame($location->id, $meeting->location_id);
        $this->assertSame('Ruang Utama', $meeting->location);
        $this->assertSame('https://meet.example.test/weekly', $meeting->meeting_link);
        $this->assertSame($participant->id, $meeting->participants()->value('user_id'));
    }

    public function test_json_create_request_reuses_a_draft_for_the_same_idempotency_key(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $payload = [
            'title' => 'Draft Idempotent',
            'meeting_type' => 'weekly',
            'confidentiality' => 'open',
            'content' => [
                'type' => 'doc',
                'content' => [['type' => 'paragraph']],
            ],
        ];

        $first = $this->actingAs($creator)
            ->withHeader('Idempotency-Key', 'create-draft-test-key')
            ->postJson(route('meetings.store'), $payload);

        $second = $this->actingAs($creator)
            ->withHeader('Idempotency-Key', 'create-draft-test-key')
            ->postJson(route('meetings.store'), $payload);

        $first->assertOk();
        $second->assertOk();
        $this->assertFalse($first->json('idempotent_replay'));
        $this->assertTrue($second->json('idempotent_replay'));
        $this->assertSame($first->json('meeting_id'), $second->json('meeting_id'));
        $this->assertDatabaseCount('meetings', 1);
    }

    public function test_autosave_updates_create_metadata_and_replaces_participants_idempotently(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $firstParticipant = User::factory()->create(['role' => 'member']);
        $secondParticipant = User::factory()->create(['role' => 'member']);
        $thirdParticipant = User::factory()->create(['role' => 'member']);
        $initialDivision = Division::factory()->create();
        $nextDivision = Division::factory()->create();
        $initialLocation = Location::query()->create([
            'name' => 'Lokasi Lama',
            'slug' => 'lokasi-lama',
            'type' => LocationType::Office->value,
        ]);
        $nextLocation = Location::query()->create([
            'name' => 'Lokasi Baru',
            'slug' => 'lokasi-baru',
            'type' => LocationType::Office->value,
        ]);
        $initialTemplate = MeetingTemplate::query()->create([
            'name' => 'Template Lama',
            'document_type' => 'meeting',
            'meeting_type' => 'weekly',
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
            'is_active' => true,
        ]);
        $nextTemplate = MeetingTemplate::query()->create([
            'name' => 'Template Baru',
            'document_type' => 'meeting',
            'meeting_type' => 'division',
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
            'is_active' => true,
        ]);
        $meeting = Meeting::factory()->create([
            'created_by' => $creator->id,
            'division_id' => $initialDivision->id,
            'location_id' => $initialLocation->id,
            'meeting_template_id' => $initialTemplate->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
            'content_revision' => 0,
        ]);
        $meeting->participants()->createMany([
            ['user_id' => $firstParticipant->id, 'name' => $firstParticipant->name, 'email' => $firstParticipant->email],
            ['user_id' => $secondParticipant->id, 'name' => $secondParticipant->name, 'email' => $secondParticipant->email],
        ]);
        $meeting->participants()
            ->where('user_id', $secondParticipant->id)
            ->update([
                'attendance' => AttendanceStatus::Present->value,
                'source' => 'manual',
            ]);
        $content = [
            'type' => 'doc',
            'content' => [[
                'type' => 'paragraph',
                'content' => [
                    ['type' => 'mention', 'attrs' => ['id' => $thirdParticipant->id, 'label' => $thirdParticipant->name, 'type' => 'person']],
                    ['type' => 'text', 'text' => ' hadir.'],
                ],
            ]],
        ];

        $payload = [
            'title' => 'Judul metadata baru',
            'meeting_type' => 'division',
            'meeting_template_id' => $nextTemplate->id,
            'division_id' => $nextDivision->id,
            'scheduled_at' => '2026-12-28 13:30:00',
            'location_id' => $nextLocation->id,
            'location' => 'Ruang Baru',
            'meeting_link' => 'https://meet.example.test/monthly',
            'confidentiality' => 'open',
            'priority' => 'low',
            'participant_ids' => [$secondParticipant->id, $thirdParticipant->id],
            'content' => $content,
            'content_revision' => 0,
        ];

        $this->actingAs($creator)
            ->patchJson(route('meetings.autosave', $meeting), $payload)
            ->assertOk()
            ->assertJsonPath('content_revision', 1);

        $this->assertDatabaseHas('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $secondParticipant->id,
            'attendance' => AttendanceStatus::Present->value,
            'source' => 'manual',
        ]);

        $this->actingAs($creator)
            ->patchJson(route('meetings.autosave', $meeting), [...$payload, 'content_revision' => 1])
            ->assertOk();

        $meeting->refresh();

        $this->assertSame('Judul metadata baru', $meeting->title);
        $this->assertSame('division', $meeting->meeting_type->value);
        $this->assertSame($nextTemplate->id, $meeting->meeting_template_id);
        $this->assertSame($nextDivision->id, $meeting->division_id);
        $this->assertSame($nextLocation->id, $meeting->location_id);
        $this->assertSame('2026-12-28 13:30:00', $meeting->scheduled_at?->format('Y-m-d H:i:s'));
        $this->assertSame('Ruang Baru', $meeting->location);
        $this->assertSame('https://meet.example.test/monthly', $meeting->meeting_link);
        $this->assertSame(2, $meeting->participants()->count());
        $this->assertSame(1, $meeting->participants()->where('user_id', $secondParticipant->id)->count());
        $this->assertSame(1, $meeting->participants()->where('user_id', $thirdParticipant->id)->count());
        $this->assertDatabaseHas('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $secondParticipant->id,
            'attendance' => AttendanceStatus::Present->value,
            'source' => 'manual',
        ]);
        $this->assertDatabaseHas('tags', [
            'meeting_id' => $meeting->id,
            'type' => 'person',
            'target_id' => $thirdParticipant->id,
        ]);

        $this->actingAs($creator)
            ->patchJson(route('meetings.autosave', $meeting), [
                'participant_ids' => [],
                'content' => $meeting->content,
                'content_revision' => $meeting->content_revision,
            ])
            ->assertOk();

        $this->assertSame(0, $meeting->participants()->count());
    }

    public function test_autosave_updates_content_and_synchronizes_tags(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
            'content' => null,
            'content_text' => null,
        ]);

        $content = [
            'type' => 'doc',
            'content' => [[
                'type' => 'paragraph',
                'content' => [
                    ['type' => 'mention', 'attrs' => ['id' => $notulis->id, 'label' => $notulis->name, 'type' => 'person']],
                    ['type' => 'text', 'text' => ' mencatat hasil autosave.'],
                ],
            ]],
        ];

        $this->actingAs($notulis)
            ->patchJson(route('meetings.autosave', $meeting), [
                'title' => 'Judul Autosave',
                'content' => $content,
            ])
            ->assertOk()
            ->assertJsonStructure(['saved_at']);

        $meeting->refresh();

        $this->assertSame('Judul Autosave', $meeting->title);
        $this->assertStringContainsString('mencatat hasil autosave', $meeting->content_text);
        $this->assertDatabaseHas('tags', [
            'meeting_id' => $meeting->id,
            'type' => 'person',
            'target_id' => $notulis->id,
        ]);
    }

    public function test_autosave_conflict_returns_current_content_for_revision_recovery(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $currentContent = [
            'type' => 'doc',
            'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Versi server']]]],
        ];
        $meeting = Meeting::factory()->create([
            'created_by' => $creator->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
            'content' => $currentContent,
            'content_revision' => 2,
        ]);

        $this->actingAs($creator)
            ->patchJson(route('meetings.autosave', $meeting), [
                'content' => [
                    'type' => 'doc',
                    'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Versi lokal']]]],
                ],
                'content_revision' => 1,
            ])
            ->assertStatus(409)
            ->assertJsonPath('current_revision', 2)
            ->assertJsonPath('current_content.type', 'doc')
            ->assertJsonPath('current_content.content.0.type', 'paragraph')
            ->assertJsonPath('current_content.content.0.content.0.type', 'text')
            ->assertJsonPath('current_content.content.0.content.0.text', 'Versi server');
    }

    public function test_unrelated_user_cannot_autosave(): void
    {
        $owner = User::factory()->create(['role' => 'notulis']);
        $other = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create([
            'created_by' => $owner->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Restricted->value,
        ]);

        $this->actingAs($other)
            ->patchJson(route('meetings.autosave', $meeting), ['title' => 'Hack'])
            ->assertForbidden();
    }

    public function test_autosave_persists_selected_notetaker_and_approver_ids_with_snapshots(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $notetaker = User::factory()->create(['role' => 'notulis', 'job_title' => 'Notulis']);
        $approver = User::factory()->create(['role' => 'manager', 'job_title' => 'Manager']);
        $meeting = Meeting::factory()->create([
            'created_by' => $creator->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($creator)
            ->patchJson(route('meetings.autosave', $meeting), [
                'notetaker_id' => $notetaker->id,
                'approver_id' => $approver->id,
                'content' => $meeting->content,
            ])
            ->assertOk();

        $meeting->refresh();

        $this->assertSame($notetaker->id, $meeting->notetaker_id);
        $this->assertSame($notetaker->name, $meeting->notetaker_name);
        $this->assertSame($approver->id, $meeting->approver_id);
        $this->assertNull($meeting->approver_name);
    }
}
