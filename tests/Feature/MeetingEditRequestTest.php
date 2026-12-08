<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\MeetingEditRequestStatus;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\MeetingEditRequest;
use App\Models\User;
use App\Notifications\MeetingEditRequestedNotification;
use App\Notifications\MeetingEditRequestReviewedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MeetingEditRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_viewer_can_request_edit_access_and_creator_is_notified(): void
    {
        Notification::fake();

        [$creator, $viewer, $meeting] = $this->meetingWithViewer();

        $this->actingAs($viewer)
            ->post(route('meetings.edit-requests.store', $meeting), [
                'message' => 'Saya perlu memperbarui bagian tindak lanjut.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('meeting_edit_requests', [
            'meeting_id' => $meeting->id,
            'user_id' => $viewer->id,
            'status' => MeetingEditRequestStatus::Pending->value,
            'message' => 'Saya perlu memperbarui bagian tindak lanjut.',
        ]);

        Notification::assertSentTo($creator, MeetingEditRequestedNotification::class);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'meeting.edit_requested',
            'meeting_id' => $meeting->id,
        ]);
    }

    public function test_creator_can_approve_request_and_viewer_can_edit_draft(): void
    {
        Notification::fake();

        [$creator, $viewer, $meeting] = $this->meetingWithViewer();
        $editRequest = $this->createPendingRequest($viewer, $meeting);

        $this->assertFalse($viewer->can('update', $meeting));

        $this->actingAs($creator)
            ->patch(route('meetings.edit-requests.update', [$meeting, $editRequest]), [
                'status' => MeetingEditRequestStatus::Approved->value,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(MeetingEditRequestStatus::Approved, $editRequest->fresh()->status);
        $this->assertTrue($viewer->fresh()->can('update', $meeting->fresh()));

        $this->actingAs($viewer)
            ->get(route('meetings.edit', $meeting))
            ->assertOk();

        Notification::assertSentTo($viewer, MeetingEditRequestReviewedNotification::class);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'meeting.edit_request_approved',
            'meeting_id' => $meeting->id,
        ]);
    }

    public function test_creator_can_reject_request_and_viewer_still_cannot_edit(): void
    {
        Notification::fake();

        [$creator, $viewer, $meeting] = $this->meetingWithViewer();
        $editRequest = $this->createPendingRequest($viewer, $meeting);

        $this->actingAs($creator)
            ->patch(route('meetings.edit-requests.update', [$meeting, $editRequest]), [
                'status' => MeetingEditRequestStatus::Rejected->value,
            ])
            ->assertRedirect();

        $this->assertSame(MeetingEditRequestStatus::Rejected, $editRequest->fresh()->status);
        $this->assertFalse($viewer->fresh()->can('update', $meeting->fresh()));
        Notification::assertSentTo($viewer, MeetingEditRequestReviewedNotification::class);
    }

    public function test_creator_can_revoke_approved_edit_access(): void
    {
        [$creator, $viewer, $meeting] = $this->meetingWithViewer();
        $editRequest = $this->createPendingRequest($viewer, $meeting);

        $this->actingAs($creator)
            ->patch(route('meetings.edit-requests.update', [$meeting, $editRequest]), [
                'status' => MeetingEditRequestStatus::Approved->value,
            ])
            ->assertRedirect();

        $this->assertTrue($viewer->fresh()->can('update', $meeting->fresh()));

        $this->actingAs($creator)
            ->patch(route('meetings.edit-requests.update', [$meeting, $editRequest]), [
                'status' => MeetingEditRequestStatus::Revoked->value,
            ])
            ->assertRedirect();

        $this->assertSame(MeetingEditRequestStatus::Revoked, $editRequest->fresh()->status);
        $this->assertFalse($viewer->fresh()->can('update', $meeting->fresh()));
    }

    public function test_only_creator_can_review_edit_request(): void
    {
        [$creator, $viewer, $meeting] = $this->meetingWithViewer();
        $other = User::factory()->create(['role' => 'member']);
        $meeting->participants()->create([
            'user_id' => $other->id,
            'name' => $other->name,
            'email' => $other->email,
        ]);
        $editRequest = $this->createPendingRequest($viewer, $meeting);

        $this->actingAs($other)
            ->patch(route('meetings.edit-requests.update', [$meeting, $editRequest]), [
                'status' => MeetingEditRequestStatus::Approved->value,
            ])
            ->assertForbidden();
    }

    public function test_user_who_can_already_edit_cannot_request_edit_access(): void
    {
        [$creator, , $meeting] = $this->meetingWithViewer();

        $this->actingAs($creator)
            ->post(route('meetings.edit-requests.store', $meeting))
            ->assertForbidden();
    }

    public function test_show_page_exposes_edit_request_state(): void
    {
        [$creator, $viewer, $meeting] = $this->meetingWithViewer();
        $this->createPendingRequest($viewer, $meeting);

        $this->actingAs($viewer)
            ->get(route('meetings.show', $meeting))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Meetings/Show')
                ->where('can.requestEdit', true)
                ->where('editRequest.status', 'pending')
                ->has('editRequests', 0)
            );

        $this->actingAs($creator)
            ->get(route('meetings.show', $meeting))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.reviewEditRequests', true)
                ->has('editRequests', 1)
                ->where('editRequests.0.user_id', $viewer->id)
            );
    }

    public function test_duplicate_pending_request_is_not_created_twice(): void
    {
        Notification::fake();

        [, $viewer, $meeting] = $this->meetingWithViewer();

        $this->actingAs($viewer)->post(route('meetings.edit-requests.store', $meeting))->assertRedirect();
        $this->actingAs($viewer)->post(route('meetings.edit-requests.store', $meeting))->assertRedirect();

        $this->assertSame(1, $meeting->editRequests()->where('user_id', $viewer->id)->count());
        Notification::assertSentToTimes($meeting->creator, MeetingEditRequestedNotification::class, 1);
    }

    /**
     * @return array{0: User, 1: User, 2: Meeting}
     */
    private function meetingWithViewer(): array
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $viewer = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create([
            'created_by' => $creator->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $meeting->participants()->create([
            'user_id' => $viewer->id,
            'name' => $viewer->name,
            'email' => $viewer->email,
        ]);

        return [$creator, $viewer, $meeting];
    }

    private function createPendingRequest(User $viewer, Meeting $meeting): MeetingEditRequest
    {
        return $meeting->editRequests()->create([
            'user_id' => $viewer->id,
            'status' => MeetingEditRequestStatus::Pending->value,
        ]);
    }
}
