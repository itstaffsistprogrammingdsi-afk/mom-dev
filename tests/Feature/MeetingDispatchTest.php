<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\Confidentiality;
use App\Enums\LocationType;
use App\Enums\MeetingStatus;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Location;
use App\Models\Meeting;
use App\Models\MeetingApproval;
use App\Models\MeetingDispatch;
use App\Models\User;
use App\Notifications\MeetingApprovalNotification;
use App\Notifications\MeetingDispatchNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MeetingDispatchTest extends TestCase
{
    use RefreshDatabase;

    private function setupMeeting(): array
    {
        $branch = Branch::factory()->create(['name' => 'Cabang Uji']);
        $head = User::factory()->create(['role' => 'kepala_cabang', 'branch_id' => $branch->id, 'name' => 'Kepala Cabang Uji']);
        $branch->update(['head_id' => $head->id]);
        $division = Division::factory()->create(['branch_id' => $branch->id]);
        $location = Location::query()->create([
            'branch_id' => $branch->id,
            'name' => 'Klinik Uji',
            'slug' => 'klinik-uji',
            'type' => LocationType::Clinic,
            'is_active' => true,
        ]);

        $notulis = User::factory()->create(['role' => 'notulis', 'name' => 'dr. Teddy']);
        $memberB = User::factory()->create(['role' => 'member', 'name' => 'Anggota B']);
        $memberC = User::factory()->create(['role' => 'member', 'name' => 'Anggota C']);

        $meeting = Meeting::factory()->create([
            'title' => 'Rapat Koordinasi Klinik',
            'created_by' => $notulis->id,
            'division_id' => $division->id,
            'location_id' => $location->id,
            'status' => MeetingStatus::Final->value,
            'finalized_at' => now(),
            'confidentiality' => Confidentiality::Open->value,
        ]);

        foreach ([$notulis, $memberB, $memberC] as $participant) {
            $meeting->participants()->create([
                'user_id' => $participant->id,
                'name' => $participant->name,
                'email' => $participant->email,
                'source' => 'manual',
            ]);
        }

        return [$meeting, $notulis, $memberB, $memberC, $head, $branch];
    }

    public function test_direct_to_branch_head_is_official_adds_access_and_can_trigger_approval(): void
    {
        Notification::fake();
        [$meeting, $notulis, , , $head, $branch] = $this->setupMeeting();

        $this->actingAs($notulis)
            ->get(route('meetings.show', $meeting))
            ->assertOk();

        $this->actingAs($notulis)
            ->post(route('meetings.dispatches.store', $meeting), [
                'kind' => 'direct',
                'route' => 'branch_head',
                'subject' => 'Mohon persetujuan',
                'body' => 'Dokumen ini memerlukan persetujuan Kepala Cabang.',
                'trigger_approval' => true,
            ])
            ->assertRedirect();

        $dispatch = MeetingDispatch::query()->where('meeting_id', $meeting->id)->firstOrFail();
        $this->assertSame('direct', $dispatch->kind);
        $this->assertTrue($dispatch->is_official);
        $this->assertSame($head->id, $dispatch->recipient_id);
        $this->assertSame($branch->id, $dispatch->branch_id);
        $this->assertNotNull($dispatch->approval_id);

        $approval = MeetingApproval::query()->findOrFail($dispatch->approval_id);
        $this->assertSame($head->id, $approval->user_id);
        $this->assertSame(ApprovalStatus::Pending, $approval->status);
        $this->assertSame(1, $approval->stage);

        $this->assertDatabaseHas('meeting_participants', [
            'meeting_id' => $meeting->id,
            'user_id' => $head->id,
            'source' => 'direct',
        ]);
        $this->assertDatabaseHas('meeting_timeline_events', [
            'meeting_id' => $meeting->id,
            'type' => 'dispatch.direct',
        ]);
        $this->assertDatabaseHas('meeting_timeline_events', [
            'meeting_id' => $meeting->id,
            'type' => 'approval.configured',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'meeting.direct_sent',
            'meeting_id' => $meeting->id,
        ]);
        Notification::assertSentTo($head, MeetingDispatchNotification::class);

        $this->actingAs($head)->get(route('meetings.show', $meeting))->assertOk();

        $threads = app(\App\Services\MeetingDispatchService::class)->threadsFor($meeting->fresh(), $head);
        $this->assertCount(1, $threads);
        $this->assertTrue($threads[0]['can_reply']);
        $this->assertTrue($threads[0]['approval']['can_respond']);
    }

    public function test_recipient_can_reply_with_approval_response_and_history_is_recorded(): void
    {
        Notification::fake();
        [$meeting, $notulis, $memberB, , $head] = $this->setupMeeting();

        $this->actingAs($notulis)
            ->post(route('meetings.dispatches.store', $meeting), [
                'kind' => 'direct',
                'route' => 'branch_head',
                'subject' => 'Persetujuan',
                'body' => 'Mohon ditinjau.',
                'trigger_approval' => true,
            ])
            ->assertRedirect();

        $root = MeetingDispatch::query()->where('meeting_id', $meeting->id)->firstOrFail();
        $approval = MeetingApproval::query()->findOrFail($root->approval_id);

        $this->actingAs($memberB)
            ->post(route('meetings.dispatches.reply', [$meeting, $root]), [
                'body' => 'Mencoba membalas.',
                'approval_status' => 'approved',
            ])
            ->assertForbidden();

        $this->actingAs($head)
            ->post(route('meetings.dispatches.reply', [$meeting, $root]), [
                'body' => 'Saya tolak dulu.',
                'approval_status' => 'rejected',
            ])
            ->assertSessionHasErrors('reason');

        Notification::fake();

        $response = $this->actingAs($head)
            ->post(route('meetings.dispatches.reply', [$meeting, $root]), [
                'body' => 'Disetujui dengan catatan.',
                'approval_status' => 'approved',
                'reason' => 'Sudah sesuai.',
            ]);

        $response->assertRedirect();

        $this->assertSame(ApprovalStatus::Approved, $approval->fresh()->status);
        $this->assertSame('Sudah sesuai.', $approval->fresh()->reason);

        $reply = MeetingDispatch::query()->where('meeting_id', $meeting->id)->where('kind', 'reply')->firstOrFail();
        $this->assertSame($root->id, $reply->parent_id);
        $this->assertSame($notulis->id, $reply->recipient_id);
        $this->assertSame($head->id, $reply->sender_id);
        $this->assertTrue($reply->is_official);
        $this->assertSame($root->approval_id, $reply->approval_id);

        $this->assertDatabaseHas('meeting_timeline_events', [
            'meeting_id' => $meeting->id,
            'type' => 'approval.approved',
        ]);
        $this->assertDatabaseHas('meeting_timeline_events', [
            'meeting_id' => $meeting->id,
            'type' => 'dispatch.reply',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'meeting.dispatch_replied',
            'meeting_id' => $meeting->id,
        ]);

        Notification::assertSentTo($notulis, MeetingDispatchNotification::class);
        Notification::assertSentTo($memberB, MeetingApprovalNotification::class);
        Notification::assertNotSentTo($head, MeetingDispatchNotification::class);

        $threads = app(\App\Services\MeetingDispatchService::class)->threadsFor($meeting->fresh(), $notulis);
        $this->assertCount(1, $threads);
        $this->assertCount(1, $threads[0]['replies']);
        $this->assertTrue($threads[0]['can_reply']);
        $this->assertSame($reply->id, $threads[0]['reply_to_id']);
    }

    public function test_forward_is_personal_does_not_change_approval_or_participants_and_is_private_to_thread(): void
    {
        Notification::fake();
        [$meeting, $notulis, $memberB, $memberC] = $this->setupMeeting();
        $approvalCountBefore = $meeting->approvals()->count();

        $this->actingAs($notulis)
            ->post(route('meetings.dispatches.store', $meeting), [
                'kind' => 'forward',
                'recipient_ids' => [$memberB->id],
                'subject' => 'Catatan pribadi',
                'body' => 'Tolong baca bagian ini secara pribadi.',
            ])
            ->assertRedirect();

        $forward = MeetingDispatch::query()->where('meeting_id', $meeting->id)->firstOrFail();
        $this->assertSame('forward', $forward->kind);
        $this->assertFalse($forward->is_official);
        $this->assertNull($forward->approval_id);
        $this->assertSame($approvalCountBefore, $meeting->approvals()->count());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'meeting.forwarded',
            'meeting_id' => $meeting->id,
        ]);
        Notification::assertSentTo($memberB, MeetingDispatchNotification::class);

        $service = app(\App\Services\MeetingDispatchService::class);
        $this->assertCount(0, $service->threadsFor($meeting->fresh(), $memberC));
        $this->assertCount(1, $service->threadsFor($meeting->fresh(), $memberB));

        $thread = $service->threadsFor($meeting->fresh(), $memberB)[0];
        $this->assertTrue($thread['can_reply']);
        $this->assertSame($forward->id, $thread['reply_to_id']);

        Notification::fake();

        $this->actingAs($memberB)
            ->post(route('meetings.dispatches.reply', [$meeting, $forward]), [
                'body' => 'Sudah saya baca, terima kasih.',
            ])
            ->assertRedirect();

        $reply = MeetingDispatch::query()->where('meeting_id', $meeting->id)->where('kind', 'reply')->firstOrFail();
        $this->assertFalse($reply->is_official);
        $this->assertSame($notulis->id, $reply->recipient_id);
        $this->assertCount(0, $service->threadsFor($meeting->fresh(), $memberC));

        $personalReplyEvent = $meeting->timelineEvents()->where('type', 'dispatch.reply')->latest('id')->firstOrFail();
        $this->assertArrayNotHasKey('body', array_filter($personalReplyEvent->payload ?? [], fn ($value) => $value !== null));
        Notification::assertSentTo($notulis, MeetingDispatchNotification::class);
    }

    public function test_forward_to_non_member_is_rejected_and_reader_cannot_participate(): void
    {
        [$meeting, $notulis, $memberB] = $this->setupMeeting();
        $outsider = User::factory()->create(['role' => 'member']);
        $reader = User::factory()->create(['role' => 'reader']);
        $meeting->participants()->create([
            'user_id' => $reader->id,
            'name' => $reader->name,
            'email' => $reader->email,
            'source' => 'manual',
        ]);

        $this->actingAs($notulis)
            ->post(route('meetings.dispatches.store', $meeting), [
                'kind' => 'forward',
                'recipient_ids' => [$outsider->id],
                'body' => 'Coba kirim.',
            ])
            ->assertSessionHasErrors('recipient_ids');

        $this->actingAs($reader)
            ->post(route('meetings.dispatches.store', $meeting), [
                'kind' => 'forward',
                'recipient_ids' => [$memberB->id],
                'body' => 'Coba kirim.',
            ])
            ->assertForbidden();
    }

    public function test_mark_read_only_by_recipient_and_communication_endpoint_requires_access(): void
    {
        Notification::fake();
        [$meeting, $notulis, $memberB, , $head] = $this->setupMeeting();

        $this->actingAs($notulis)
            ->post(route('meetings.dispatches.store', $meeting), [
                'kind' => 'direct',
                'route' => 'branch_head',
                'body' => 'Mohon dibaca.',
                'trigger_approval' => false,
            ])
            ->assertRedirect();

        $dispatch = MeetingDispatch::query()->where('meeting_id', $meeting->id)->firstOrFail();
        $this->assertNull($dispatch->read_at);

        $this->actingAs($memberB)
            ->postJson(route('meetings.dispatches.read', [$meeting, $dispatch]))
            ->assertForbidden();

        $this->actingAs($head)
            ->postJson(route('meetings.dispatches.read', [$meeting, $dispatch]))
            ->assertOk();

        $this->assertNotNull($dispatch->fresh()->read_at);

        $this->actingAs($notulis)
            ->getJson(route('meetings.dispatches.index', $meeting))
            ->assertOk()
            ->assertJsonCount(1, 'threads')
            ->assertJsonPath('branch_head.id', $head->id);
    }
}
