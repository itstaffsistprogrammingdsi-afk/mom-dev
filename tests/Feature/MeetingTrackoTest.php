<?php

namespace Tests\Feature;

use App\Enums\AttachmentKind;
use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Jobs\SyncMeetingToTracko;
use App\Models\ActionItem;
use App\Models\Meeting;
use App\Models\MeetingTrackoTask;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MeetingTrackoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.tracko.base_url', 'https://tracko.test/api');
        config()->set('services.tracko.mcp_key', 'test-key');
        config()->set('services.tracko.frontend_url', 'https://tracko.test');
        config()->set('services.tracko.timeout', 5);
        config()->set('services.tracko.upload_timeout', 30);
    }

    public function test_notulis_can_push_meeting_and_sync_items_are_queued(): void
    {
        Queue::fake();
        Storage::fake('local');

        $notulis = User::factory()->create(['role' => 'notulis', 'email' => 'notulis@example.test']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft,
            'confidentiality' => Confidentiality::Open,
            'title' => 'Rapat Mingguan',
        ]);

        ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'title' => 'Susun laporan',
            'status' => 'new',
        ]);

        Storage::disk('local')->put('attachments/brief.pdf', 'pdf-content');

        $meeting->attachments()->create([
            'uploaded_by' => $notulis->id,
            'kind' => AttachmentKind::File,
            'disk' => 'local',
            'path' => 'attachments/brief.pdf',
            'original_name' => 'brief.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1024,
        ]);

        $workspaceId = (string) Str::uuid();
        $campaignId = (string) Str::uuid();
        $boardId = (string) Str::uuid();
        $cardId = (string) Str::uuid();

        Http::fake([
            '*/mcp/v1/projects' => Http::response(['data' => [[
                'id' => $workspaceId,
                'name' => 'Divisi IT',
                'campaigns' => [[
                    'id' => $campaignId,
                    'name' => 'Operasional',
                    'boards' => [['id' => $boardId, 'name' => 'Tugas Rapat', 'type' => 'todo']],
                ]],
            ]]]),
            '*/mcp/v1/boards/'.$boardId.'/cards' => Http::response(['data' => ['id' => $cardId]], 201),
        ]);

        $this->actingAs($notulis)
            ->postJson(route('meetings.tracko.store', $meeting), ['board_id' => $boardId])
            ->assertStatus(202)
            ->assertJsonPath('data.tracko_card_id', $cardId)
            ->assertJsonPath('data.tracko_sync_status', 'queued');

        $meeting->refresh();

        $this->assertSame($cardId, $meeting->tracko_card_id);
        $this->assertSame($boardId, $meeting->tracko_board_id);
        $this->assertSame($campaignId, $meeting->tracko_campaign_id);
        $this->assertSame($workspaceId, $meeting->tracko_workspace_id);
        $this->assertSame('queued', $meeting->tracko_sync_status->value);
        $this->assertSame($notulis->id, $meeting->tracko_pushed_by);
        $this->assertSame('https://tracko.test/workspaces/'.$workspaceId.'/campaigns/'.$campaignId.'/boards?card='.$cardId, $meeting->tracko_card_url);

        $this->assertDatabaseHas('meeting_tracko_tasks', [
            'meeting_id' => $meeting->id,
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('meeting_tracko_attachments', [
            'meeting_id' => $meeting->id,
            'status' => 'pending',
        ]);

        Queue::assertPushed(SyncMeetingToTracko::class, fn (SyncMeetingToTracko $job) => $job->meetingId === $meeting->id);

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/cards')
            && str_contains($request->data()['description'], 'Sumber:')
            && str_contains($request->data()['description'], route('meetings.show', $meeting)));
    }

    public function test_encrypted_action_items_are_skipped_when_pushing_meeting(): void
    {
        Queue::fake();

        $notulis = User::factory()->create(['role' => 'notulis', 'email' => 'notulis@example.test']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft,
            'confidentiality' => Confidentiality::Open,
            'title' => 'Rapat Mingguan',
        ]);

        $plain = ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'title' => 'Susun laporan',
            'status' => 'new',
        ]);

        $encrypted = ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'status' => 'new',
        ]);
        $encrypted->applyEncryption('Rahasia akuisisi', 'Detail', null, $notulis->id);
        $encrypted->save();

        $workspaceId = (string) Str::uuid();
        $campaignId = (string) Str::uuid();
        $boardId = (string) Str::uuid();
        $cardId = (string) Str::uuid();

        Http::fake([
            '*/mcp/v1/projects' => Http::response(['data' => [[
                'id' => $workspaceId,
                'name' => 'Divisi IT',
                'campaigns' => [[
                    'id' => $campaignId,
                    'name' => 'Operasional',
                    'boards' => [['id' => $boardId, 'name' => 'Tugas Rapat', 'type' => 'todo']],
                ]],
            ]]]),
            '*/mcp/v1/boards/'.$boardId.'/cards' => Http::response(['data' => ['id' => $cardId]], 201),
        ]);

        $this->actingAs($notulis)
            ->postJson(route('meetings.tracko.store', $meeting), ['board_id' => $boardId])
            ->assertStatus(202);

        $this->assertDatabaseHas('meeting_tracko_tasks', [
            'action_item_id' => $plain->id,
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('meeting_tracko_tasks', [
            'action_item_id' => $encrypted->id,
            'status' => 'skipped',
            'title' => ActionItem::MASKED_TITLE,
        ]);
    }

    public function test_secret_meeting_cannot_be_pushed(): void
    {
        Queue::fake();
        Http::preventStrayRequests();

        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'confidentiality' => Confidentiality::Secret,
        ]);

        $this->actingAs($notulis)
            ->postJson(route('meetings.tracko.store', $meeting), ['board_id' => (string) Str::uuid()])
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_restricted_meeting_requires_confirmation(): void
    {
        Queue::fake();

        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'confidentiality' => Confidentiality::Restricted,
        ]);

        $boardId = (string) Str::uuid();
        $cardId = (string) Str::uuid();

        $this->actingAs($notulis)
            ->postJson(route('meetings.tracko.store', $meeting), ['board_id' => $boardId])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Notulen terbatas memerlukan konfirmasi sebelum dikirim ke Tracko.');

        Http::fake([
            '*/mcp/v1/projects' => Http::response(['data' => [[
                'id' => (string) Str::uuid(),
                'name' => 'Divisi',
                'campaigns' => [[
                    'id' => (string) Str::uuid(),
                    'name' => 'Campaign',
                    'boards' => [['id' => $boardId, 'name' => 'Board', 'type' => 'todo']],
                ]],
            ]]]),
            '*/mcp/v1/boards/'.$boardId.'/cards' => Http::response(['data' => ['id' => $cardId]], 201),
        ]);

        $this->actingAs($notulis)
            ->postJson(route('meetings.tracko.store', $meeting), [
                'board_id' => $boardId,
                'acknowledge_confidentiality' => true,
            ])
            ->assertStatus(202)
            ->assertJsonPath('data.tracko_card_id', $cardId);
    }

    public function test_meeting_cannot_be_pushed_twice(): void
    {
        Queue::fake();
        Http::preventStrayRequests();

        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'confidentiality' => Confidentiality::Open,
            'tracko_card_id' => (string) Str::uuid(),
        ]);

        $this->actingAs($notulis)
            ->postJson(route('meetings.tracko.store', $meeting), ['board_id' => (string) Str::uuid()])
            ->assertStatus(409);

        Queue::assertNothingPushed();
    }

    public function test_unrelated_member_cannot_push_meeting(): void
    {
        Queue::fake();
        Http::preventStrayRequests();

        $member = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create();

        $this->actingAs($member)
            ->postJson(route('meetings.tracko.store', $meeting), ['board_id' => (string) Str::uuid()])
            ->assertForbidden();

        Queue::assertNothingPushed();
    }

    public function test_stale_processing_meeting_can_be_retried(): void
    {
        Queue::fake();

        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'confidentiality' => Confidentiality::Open,
            'tracko_card_id' => (string) Str::uuid(),
            'tracko_sync_status' => 'processing',
            'tracko_pushed_at' => now()->subMinutes(20),
        ]);

        $actionItem = ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'status' => 'new',
        ]);

        MeetingTrackoTask::create([
            'meeting_id' => $meeting->id,
            'action_item_id' => $actionItem->id,
            'title' => 'Susun laporan',
            'status' => 'pending',
        ]);

        $this->actingAs($notulis)
            ->postJson(route('meetings.tracko.retry', $meeting))
            ->assertStatus(202);

        Queue::assertPushed(SyncMeetingToTracko::class);
    }
}
