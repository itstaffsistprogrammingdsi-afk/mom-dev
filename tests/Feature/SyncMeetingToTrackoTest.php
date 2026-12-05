<?php

namespace Tests\Feature;

use App\Enums\AttachmentKind;
use App\Enums\Confidentiality;
use App\Jobs\SyncMeetingToTracko;
use App\Models\ActionItem;
use App\Models\Meeting;
use App\Models\MeetingTrackoAttachment;
use App\Models\MeetingTrackoTask;
use App\Models\User;
use App\Services\Tracko\TrackoClient;
use App\Services\Tracko\TrackoException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyncMeetingToTrackoTest extends TestCase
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

        Storage::fake('local');
    }

    public function test_job_syncs_checklist_and_attachments(): void
    {
        [$meeting, $user] = $this->meetingWithCard();
        $cardId = $meeting->tracko_card_id;

        $actionItem = ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'title' => 'Susun laporan',
            'status' => 'new',
        ]);

        MeetingTrackoTask::create([
            'meeting_id' => $meeting->id,
            'action_item_id' => $actionItem->id,
            'title' => 'Susun laporan — Ayu — 01/12/2026',
            'status' => 'pending',
        ]);

        Storage::disk('local')->put('attachments/brief.pdf', 'pdf-content');

        $file = $meeting->attachments()->create([
            'uploaded_by' => $user->id,
            'kind' => AttachmentKind::File,
            'disk' => 'local',
            'path' => 'attachments/brief.pdf',
            'original_name' => 'brief.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1024,
        ]);

        $link = $meeting->attachments()->create([
            'uploaded_by' => $user->id,
            'kind' => AttachmentKind::Link,
            'disk' => 'local',
            'url' => 'https://example.test/brief',
            'original_name' => 'Brief',
            'size' => 0,
        ]);

        MeetingTrackoAttachment::create([
            'meeting_id' => $meeting->id,
            'attachment_id' => $file->id,
            'status' => 'pending',
        ]);

        MeetingTrackoAttachment::create([
            'meeting_id' => $meeting->id,
            'attachment_id' => $link->id,
            'status' => 'pending',
        ]);

        Http::fake([
            '*/mcp/v1/cards/'.$cardId.'/tasks' => Http::response(['data' => ['id' => (string) Str::uuid()]], 201),
            '*/mcp/v1/cards/'.$cardId.'/brief-attachments' => Http::response(['data' => ['id' => (string) Str::uuid()]], 201),
        ]);

        (new SyncMeetingToTracko($meeting->id))->handle(app(TrackoClient::class));

        $meeting->refresh();

        $this->assertSame('completed', $meeting->tracko_sync_status->value);
        $this->assertSame(1, $meeting->tracko_tasks_created);
        $this->assertSame(2, $meeting->tracko_attachments_synced);
        $this->assertNotNull($meeting->tracko_synced_at);

        $this->assertDatabaseHas('meeting_tracko_tasks', [
            'meeting_id' => $meeting->id,
            'status' => 'created',
        ]);

        $this->assertDatabaseHas('meeting_tracko_attachments', [
            'attachment_id' => $file->id,
            'status' => 'synced',
        ]);

        $this->assertDatabaseHas('meeting_tracko_attachments', [
            'attachment_id' => $link->id,
            'status' => 'synced',
        ]);

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/tasks')
            && $request->data()['title'] === 'Susun laporan — Ayu — 01/12/2026');

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/brief-attachments')
            && str_contains($request->body(), 'name="type"')
            && $request->hasFile('file', null, 'brief.pdf'));

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/brief-attachments')
            && ($request->data()['type'] ?? null) === 'link'
            && ($request->data()['link_url'] ?? null) === 'https://example.test/brief');
    }

    public function test_oversized_attachment_is_skipped_and_meeting_becomes_partial(): void
    {
        [$meeting, $user] = $this->meetingWithCard();

        $oversized = $meeting->attachments()->create([
            'uploaded_by' => $user->id,
            'kind' => AttachmentKind::File,
            'disk' => 'local',
            'path' => 'attachments/oversized.pdf',
            'original_name' => 'oversized.pdf',
            'mime_type' => 'application/pdf',
            'size' => 20 * 1024 * 1024,
        ]);

        MeetingTrackoAttachment::create([
            'meeting_id' => $meeting->id,
            'attachment_id' => $oversized->id,
            'status' => 'pending',
        ]);

        Http::preventStrayRequests();

        (new SyncMeetingToTracko($meeting->id))->handle(app(TrackoClient::class));

        $meeting->refresh();

        $this->assertSame('partial', $meeting->tracko_sync_status->value);
        $this->assertDatabaseHas('meeting_tracko_attachments', [
            'attachment_id' => $oversized->id,
            'status' => 'skipped',
        ]);
    }

    public function test_transient_error_keeps_job_retryable_and_failed_marks_meeting(): void
    {
        [$meeting, $user] = $this->meetingWithCard();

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

        Http::fake(['*' => Http::response(['message' => 'Internal error'], 500)]);

        $job = new SyncMeetingToTracko($meeting->id);
        $exception = null;

        try {
            $job->handle(app(TrackoClient::class));
        } catch (TrackoException $caught) {
            $exception = $caught;
        }

        $this->assertInstanceOf(TrackoException::class, $exception);
        $this->assertSame('processing', $meeting->refresh()->tracko_sync_status->value);
        $this->assertDatabaseHas('meeting_tracko_tasks', [
            'meeting_id' => $meeting->id,
            'status' => 'pending',
        ]);

        $job->failed($exception);

        $this->assertSame('failed', $meeting->refresh()->tracko_sync_status->value);
        $this->assertNotNull($meeting->tracko_sync_error);
    }

    /**
     * @return array{0: Meeting, 1: User}
     */
    private function meetingWithCard(): array
    {
        $user = User::factory()->create(['role' => 'notulis', 'email' => 'notulis@example.test']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open,
            'tracko_card_id' => (string) Str::uuid(),
            'tracko_pushed_by' => $user->id,
            'tracko_pushed_at' => now(),
        ]);

        return [$meeting, $user];
    }
}
