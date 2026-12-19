<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Enums\UserRole;
use App\Models\Division;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeetingAttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_participant_attendance_can_be_set_when_creating_meeting(): void
    {
        $division = Division::factory()->create();
        $notulis = User::factory()->create([
            'role' => UserRole::Notulis,
            'division_id' => $division->id,
        ]);
        $participant = User::factory()->create(['division_id' => $division->id]);

        $this->actingAs($notulis)
            ->post(route('meetings.store'), [
                'title' => 'Rapat dengan kehadiran awal',
                'meeting_type' => 'weekly',
                'confidentiality' => Confidentiality::Open->value,
                'division_id' => $division->id,
                'participant_ids' => [$participant->id],
                'participant_attendance' => [$participant->id => 'present'],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('meeting_participants', [
            'user_id' => $participant->id,
            'attendance' => 'present',
        ]);
    }

    public function test_meeting_manager_can_update_attendance(): void
    {
        $division = Division::factory()->create();
        $notulis = User::factory()->create([
            'role' => UserRole::Notulis,
            'division_id' => $division->id,
        ]);
        $meeting = Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $participant = $meeting->participants()->create([
            'user_id' => $notulis->id,
            'name' => $notulis->name,
            'email' => $notulis->email,
            'attendance' => 'invited',
        ]);

        $this->actingAs($notulis)
            ->patch(route('meeting-participants.attendance', [
                'meeting' => $meeting->id,
                'participant' => $participant->id,
            ]), ['attendance' => 'present'])
            ->assertRedirect();

        $this->assertDatabaseHas('meeting_participants', [
            'id' => $participant->id,
            'attendance' => 'present',
        ]);
    }

    public function test_member_cannot_update_attendance(): void
    {
        $division = Division::factory()->create();
        $member = User::factory()->create([
            'role' => UserRole::Member,
            'division_id' => $division->id,
        ]);
        $meeting = Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => User::factory()->create()->id,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $participant = $meeting->participants()->create([
            'user_id' => $member->id,
            'name' => $member->name,
            'email' => $member->email,
            'attendance' => 'invited',
        ]);

        $this->actingAs($member)
            ->patch(route('meeting-participants.attendance', [
                'meeting' => $meeting->id,
                'participant' => $participant->id,
            ]), ['attendance' => 'present'])
            ->assertForbidden();
    }

    public function test_creator_can_mark_all_participants_present_and_it_is_audited(): void
    {
        $notulis = User::factory()->create(['role' => UserRole::Notulis]);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $first = $meeting->participants()->create([
            'user_id' => $notulis->id,
            'name' => $notulis->name,
            'email' => $notulis->email,
            'attendance' => 'invited',
        ]);
        $second = $meeting->participants()->create([
            'name' => 'Peserta Izin',
            'email' => 'izin@example.com',
            'attendance' => 'excused',
        ]);

        $this->actingAs($notulis)
            ->patch(route('meetings.attendance.mark-present', $meeting))
            ->assertRedirect();

        $this->assertDatabaseHas('meeting_participants', ['id' => $first->id, 'attendance' => 'present']);
        $this->assertDatabaseHas('meeting_participants', ['id' => $second->id, 'attendance' => 'present']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'meeting.participant_attendance_bulk_updated',
            'meeting_id' => $meeting->id,
        ]);
    }

    public function test_attendance_can_be_updated_after_finalize_until_document_is_locked(): void
    {
        $notulis = User::factory()->create(['role' => UserRole::Notulis]);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Final->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $participant = $meeting->participants()->create([
            'user_id' => $notulis->id,
            'name' => $notulis->name,
            'email' => $notulis->email,
            'attendance' => 'invited',
        ]);

        $this->actingAs($notulis)
            ->patch(route('meeting-participants.attendance', [
                'meeting' => $meeting->id,
                'participant' => $participant->id,
            ]), ['attendance' => 'present'])
            ->assertRedirect();

        $this->assertDatabaseHas('meeting_participants', ['id' => $participant->id, 'attendance' => 'present']);

        $meeting->update(['status' => MeetingStatus::Locked->value]);

        $this->actingAs($notulis)
            ->patch(route('meeting-participants.attendance', [
                'meeting' => $meeting->id,
                'participant' => $participant->id,
            ]), ['attendance' => 'absent'])
            ->assertForbidden();
    }

    public function test_member_cannot_mark_all_participants_present(): void
    {
        $member = User::factory()->create(['role' => UserRole::Member]);
        $meeting = Meeting::factory()->create([
            'created_by' => User::factory()->create()->id,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($member)
            ->patch(route('meetings.attendance.mark-present', $meeting))
            ->assertForbidden();
    }

    public function test_participant_from_another_meeting_is_rejected(): void
    {
        $division = Division::factory()->create();
        $notulis = User::factory()->create([
            'role' => UserRole::Notulis,
            'division_id' => $division->id,
        ]);
        $meeting = Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $otherMeeting = Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $participant = $otherMeeting->participants()->create([
            'user_id' => $notulis->id,
            'name' => $notulis->name,
            'email' => $notulis->email,
            'attendance' => 'invited',
        ]);

        $this->actingAs($notulis)
            ->patch(route('meeting-participants.attendance', [
                'meeting' => $meeting->id,
                'participant' => $participant->id,
            ]), ['attendance' => 'present'])
            ->assertNotFound();
    }
}
