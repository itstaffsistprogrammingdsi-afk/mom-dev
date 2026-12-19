<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Models\Meeting;
use App\Models\MeetingParticipant;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MeetingAttendanceController extends Controller
{
    public function update(
        Request $request,
        Meeting $meeting,
        MeetingParticipant $participant,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorize('manageAttendance', $meeting);

        abort_unless((int) $participant->meeting_id === (int) $meeting->id, 404);

        $validated = $request->validate([
            'attendance' => ['required', Rule::enum(AttendanceStatus::class)],
        ]);

        $participant->update(['attendance' => $validated['attendance']]);

        $audit->log(
            'meeting.participant_attendance_updated',
            $meeting,
            'Memperbarui kehadiran peserta',
            ['participant_id' => $participant->id, 'attendance' => $validated['attendance']],
            $meeting->id,
        );

        return back()->with('success', 'Kehadiran peserta diperbarui.');
    }

    public function markAllPresent(Meeting $meeting, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('manageAttendance', $meeting);

        $updated = $meeting->participants()
            ->where('attendance', '!=', AttendanceStatus::Present->value)
            ->update(['attendance' => AttendanceStatus::Present->value]);

        $audit->log(
            'meeting.participant_attendance_bulk_updated',
            $meeting,
            'Menandai semua peserta hadir',
            ['participants_updated' => $updated],
            $meeting->id,
        );

        return back()->with('success', 'Semua peserta ditandai hadir.');
    }
}
