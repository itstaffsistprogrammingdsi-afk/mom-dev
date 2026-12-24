<?php

namespace Tests\Feature;

use App\Enums\ApprovalStatus;
use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Models\DeviceToken;
use App\Models\Meeting;
use App\Models\MeetingApproval;
use App\Models\User;
use App\Notifications\MeetingApprovalNotification;
use App\Notifications\MeetingSignatureNotification;
use App\Services\MeetingApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MeetingApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function meeting(User $creator, array $attributes = []): Meeting
    {
        return Meeting::factory()->create([
            'created_by' => $creator->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
            'finalized_at' => null,
            ...$attributes,
        ]);
    }

    private function configure(Meeting $meeting, User $actor, array $users, string $mode = 'parallel')
    {
        return $this->actingAs($actor)->put(route('meetings.approvers.sync', $meeting), [
            'mode' => $mode,
            'approvers' => collect($users)->map(fn (User $user) => ['user_id' => $user->id])->all(),
        ]);
    }

    public function test_creator_can_configure_parallel_approvers_and_timeline_records_it(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $approverA = User::factory()->create(['role' => 'manager']);
        $approverB = User::factory()->create(['role' => 'manager']);
        $meeting = $this->meeting($notulis);

        $this->configure($meeting, $notulis, [$approverA, $approverB])->assertRedirect();

        $meeting->refresh();
        $this->assertSame($approverA->id, $meeting->approver_id);
        $this->assertDatabaseHas('meeting_approvals', [
            'meeting_id' => $meeting->id,
            'user_id' => $approverA->id,
            'stage' => 1,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('meeting_approvals', [
            'meeting_id' => $meeting->id,
            'user_id' => $approverB->id,
            'stage' => 1,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('meeting_timeline_events', [
            'meeting_id' => $meeting->id,
            'type' => 'approval.configured',
        ]);

        $summary = app(MeetingApprovalService::class)->summary($meeting->fresh(), $notulis);
        $this->assertSame('parallel', $summary['mode']);
        $this->assertSame('pending', $summary['overall_status']);
        $this->assertCount(2, $summary['approvers']);
    }

    public function test_sequential_approval_only_allows_active_stage_and_requires_reason_to_reject_or_revise(): void
    {
        Notification::fake();

        $notulis = User::factory()->create(['role' => 'notulis']);
        $participant = User::factory()->create(['role' => 'member']);
        $approverA = User::factory()->create(['role' => 'manager']);
        $approverB = User::factory()->create(['role' => 'manager']);
        $meeting = $this->meeting($notulis);
        $meeting->participants()->create(['user_id' => $participant->id, 'name' => $participant->name]);

        $this->configure($meeting, $notulis, [$approverA, $approverB], 'sequential')->assertRedirect();

        $approvalA = $meeting->approvals()->where('user_id', $approverA->id)->firstOrFail();
        $approvalB = $meeting->approvals()->where('user_id', $approverB->id)->firstOrFail();

        $this->assertSame(2, $approvalB->stage);

        $this->actingAs($approverB)
            ->post(route('meetings.approvals.respond', [$meeting, $approvalB]), ['status' => 'approved'])
            ->assertSessionHasErrors('status');

        $this->actingAs($approverA)
            ->post(route('meetings.approvals.respond', [$meeting, $approvalA]), ['status' => 'rejected'])
            ->assertSessionHasErrors('reason');

        $this->actingAs($approverA)
            ->post(route('meetings.approvals.respond', [$meeting, $approvalA]), [
                'status' => 'revision_requested',
                'reason' => 'Lengkapi data peserta.',
            ])
            ->assertRedirect();

        $approvalA->refresh();
        $this->assertSame(ApprovalStatus::RevisionRequested, $approvalA->status);
        $this->assertSame('Lengkapi data peserta.', $approvalA->reason);
        $this->assertNotNull($approvalA->responded_at);
        $this->assertDatabaseHas('meeting_timeline_events', [
            'meeting_id' => $meeting->id,
            'type' => 'approval.revision_requested',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'meeting.approval_responded',
            'meeting_id' => $meeting->id,
        ]);

        $this->actingAs($approverB)
            ->post(route('meetings.approvals.respond', [$meeting, $approvalB]), ['status' => 'approved'])
            ->assertSessionHasErrors('status');

        Notification::assertSentTo($participant, MeetingApprovalNotification::class);
        Notification::assertSentTo($approverB, MeetingApprovalNotification::class);
        Notification::assertNotSentTo($approverA, MeetingApprovalNotification::class);
    }

    public function test_parallel_approvers_can_approve_or_reject_with_optional_approval_reason(): void
    {
        Notification::fake();

        $notulis = User::factory()->create(['role' => 'notulis']);
        $approverA = User::factory()->create(['role' => 'manager']);
        $approverB = User::factory()->create(['role' => 'manager']);
        $meeting = $this->meeting($notulis);

        $this->configure($meeting, $notulis, [$approverA, $approverB])->assertRedirect();
        [$approvalA, $approvalB] = $meeting->approvals()->orderBy('id')->get()->all();

        $this->actingAs($approverA)
            ->post(route('meetings.approvals.respond', [$meeting, $approvalA]), ['status' => 'approved', 'reason' => 'Sudah sesuai.'])
            ->assertRedirect();

        $this->assertSame(ApprovalStatus::Approved, $approvalA->fresh()->status);
        $this->assertSame('Sudah sesuai.', $approvalA->fresh()->reason);

        $this->actingAs($approverB)
            ->post(route('meetings.approvals.respond', [$meeting, $approvalB]), ['status' => 'approved'])
            ->assertRedirect();

        $summary = app(MeetingApprovalService::class)->summary($meeting->fresh(), $notulis);
        $this->assertSame('approved', $summary['overall_status']);

        $meeting2 = $this->meeting($notulis);
        $this->configure($meeting2, $notulis, [$approverA, $approverB])->assertRedirect();
        [$approvalA2, $approvalB2] = $meeting2->approvals()->orderBy('id')->get()->all();

        $this->actingAs($approverA)
            ->post(route('meetings.approvals.respond', [$meeting2, $approvalA2]), [
                'status' => 'rejected',
                'reason' => 'Anggaran belum disetujui.',
            ])
            ->assertRedirect();

        $this->assertSame(ApprovalStatus::Rejected, $approvalA2->fresh()->status);
        $this->actingAs($approverB)
            ->post(route('meetings.approvals.respond', [$meeting2, $approvalB2]), ['status' => 'approved'])
            ->assertSessionHasErrors('status');
    }

    public function test_non_assigned_user_and_invalid_configuration_are_rejected(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $approver = User::factory()->create(['role' => 'manager']);
        $outsider = User::factory()->create(['role' => 'member']);
        $meeting = $this->meeting($notulis);

        $this->actingAs($outsider)
            ->put(route('meetings.approvers.sync', $meeting), [
                'mode' => 'parallel',
                'approvers' => [['user_id' => $approver->id]],
            ])
            ->assertForbidden();

        $this->configure($meeting, $notulis, [$notulis])->assertSessionHasErrors('approvers');

        $this->configure($meeting, $notulis, [$approver])->assertRedirect();
        $approval = $meeting->approvals()->firstOrFail();

        $this->actingAs($outsider)
            ->post(route('meetings.approvals.respond', [$meeting, $approval]), ['status' => 'approved'])
            ->assertForbidden();

        $this->actingAs($notulis)
            ->post(route('meetings.approvals.respond', [$meeting, $approval]), ['status' => 'approved'])
            ->assertForbidden();
    }

    public function test_approver_must_have_supervisory_position(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $member = User::factory()->create(['role' => 'member']);
        $kepalaCabang = User::factory()->create(['role' => 'kepala_cabang']);
        $managerTitle = User::factory()->create(['role' => 'member', 'job_title' => 'Manager']);
        $meeting = $this->meeting($notulis);

        $this->configure($meeting, $notulis, [$member])->assertSessionHasErrors('approvers');
        $this->configure($meeting, $notulis, [$kepalaCabang])->assertRedirect();
        $this->configure($meeting, $notulis, [$managerTitle])->assertRedirect();
    }

    public function test_approval_summary_includes_approver_job_title(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $approver = User::factory()->create(['role' => 'manager', 'job_title' => 'Manajer Operasional']);
        $meeting = $this->meeting($notulis);

        $this->configure($meeting, $notulis, [$approver])->assertRedirect();

        $summary = app(MeetingApprovalService::class)->summary($meeting->fresh(), $notulis);

        $this->assertSame('Manajer Operasional', $summary['approvers'][0]['job_title']);
    }

    public function test_finalize_with_sequential_approvers_keeps_legacy_fields_compatible(): void
    {
        Notification::fake();

        $notulis = User::factory()->create(['role' => 'notulis']);
        $approverA = User::factory()->create(['role' => 'manager']);
        $approverB = User::factory()->create(['role' => 'manager']);
        $meeting = $this->meeting($notulis);

        $this->actingAs($notulis)
            ->post(route('meetings.finalize', $meeting), [
                'approval_mode' => 'sequential',
                'approvers' => [
                    ['user_id' => $approverA->id],
                    ['user_id' => $approverB->id],
                ],
            ])
            ->assertRedirect(route('meetings.show', $meeting));

        $meeting->refresh();
        $this->assertSame(MeetingStatus::Final, $meeting->status);
        $this->assertSame($approverA->id, $meeting->approver_id);
        $this->assertSame(2, $meeting->approvals()->count());
        $this->assertDatabaseHas('meeting_approvals', [
            'meeting_id' => $meeting->id,
            'user_id' => $approverB->id,
            'stage' => 2,
            'status' => 'pending',
        ]);
    }

    public function test_approver_signature_notifies_members_and_legacy_signature_does_too(): void
    {
        Notification::fake();
        Storage::fake('local');

        $notulis = User::factory()->create(['role' => 'notulis']);
        $participant = User::factory()->create(['role' => 'member']);
        $approver = User::factory()->create(['role' => 'manager']);
        $meeting = $this->meeting($notulis);
        $meeting->participants()->create(['user_id' => $participant->id, 'name' => $participant->name]);

        $this->configure($meeting, $notulis, [$approver])->assertRedirect();
        $approval = $meeting->approvals()->firstOrFail();

        $this->actingAs($approver)
            ->post(route('meetings.approvals.respond', [$meeting, $approval]), ['status' => 'approved'])
            ->assertRedirect();

        Notification::fake();

        $this->actingAs($approver)
            ->post(route('meetings.approvals.signature.store', [$meeting, $approval]), [
                'signature' => UploadedFile::fake()->image('approver.png', 200, 80),
            ])
            ->assertRedirect();

        $approval->refresh();
        $this->assertNotNull($approval->signature_path);
        $this->assertNotNull($approval->signed_at);
        Storage::disk('local')->assertExists($approval->signature_path);
        $this->assertDatabaseHas('meeting_timeline_events', [
            'meeting_id' => $meeting->id,
            'type' => 'signature.signed',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'meeting.approval_signature_uploaded',
            'meeting_id' => $meeting->id,
        ]);
        Notification::assertSentTo($participant, MeetingSignatureNotification::class);
        Notification::assertSentTo($notulis, MeetingSignatureNotification::class);
        Notification::assertNotSentTo($approver, MeetingSignatureNotification::class);

        $this->actingAs($participant)
            ->get(route('meetings.approvals.signature', [$meeting, $approval]))
            ->assertOk();

        Notification::fake();

        $this->actingAs($notulis)
            ->post(route('meeting-signatures.store', ['meeting' => $meeting, 'role' => 'creator']), [
                'signature' => UploadedFile::fake()->image('creator.png'),
            ])
            ->assertRedirect();

        Notification::assertSentTo($participant, MeetingSignatureNotification::class);
        Notification::assertSentTo($approver, MeetingSignatureNotification::class);
        Notification::assertNotSentTo($notulis, MeetingSignatureNotification::class);
    }

    public function test_timeline_endpoint_and_device_token_registration(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $outsider = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Restricted->value,
        ]);

        $this->actingAs($notulis)
            ->postJson(route('devices.store'), [
                'token' => 'fcm-token-123',
                'platform' => 'android',
                'device_name' => 'Pixel Uji',
                'app_version' => '1.2',
            ])
            ->assertCreated();

        $device = DeviceToken::query()->where('token', 'fcm-token-123')->firstOrFail();
        $this->assertSame($notulis->id, $device->user_id);

        $this->actingAs($notulis)
            ->getJson(route('meetings.timeline', $meeting))
            ->assertOk()
            ->assertJsonStructure(['events']);

        $this->actingAs($outsider)->getJson(route('meetings.timeline', $meeting))->assertForbidden();

        $this->actingAs($notulis)
            ->deleteJson(route('devices.destroy', $device))
            ->assertOk();

        $this->assertDatabaseMissing('device_tokens', ['id' => $device->id]);
    }
}
