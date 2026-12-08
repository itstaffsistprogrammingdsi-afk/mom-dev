<?php

namespace App\Http\Controllers;

use App\Enums\MeetingEditRequestStatus;
use App\Models\Meeting;
use App\Models\MeetingEditRequest;
use App\Notifications\MeetingEditRequestedNotification;
use App\Notifications\MeetingEditRequestReviewedNotification;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MeetingEditRequestController extends Controller
{
    public function store(Request $request, Meeting $meeting, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('requestEdit', $meeting);

        $validated = $request->validate([
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        $editRequest = $meeting->editRequests()->where('user_id', $request->user()->id)->first();

        if ($editRequest?->status === MeetingEditRequestStatus::Approved) {
            return back()->with('success', 'Anda sudah memiliki akses edit untuk dokumen ini.');
        }

        if ($editRequest?->status === MeetingEditRequestStatus::Pending) {
            return back()->with('success', 'Permintaan akses edit sudah dikirim dan menunggu persetujuan.');
        }

        $editRequest = $meeting->editRequests()->updateOrCreate(
            ['user_id' => $request->user()->id],
            [
                'status' => MeetingEditRequestStatus::Pending->value,
                'message' => $validated['message'] ?? null,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ],
        );

        $meeting->loadMissing('creator');
        $meeting->creator?->notify(new MeetingEditRequestedNotification($meeting, $request->user()));

        $audit->log(
            'meeting.edit_requested',
            $meeting,
            'Meminta akses edit dokumen',
            ['request_id' => $editRequest->id],
            $meeting->id,
        );

        return back()->with('success', 'Permintaan akses edit dikirim ke pembuat dokumen.');
    }

    public function update(
        Request $request,
        Meeting $meeting,
        MeetingEditRequest $editRequest,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorize('reviewEditRequest', $meeting);

        abort_unless($editRequest->meeting_id === $meeting->id, 404);

        $validated = $request->validate([
            'status' => ['required', Rule::in([
                MeetingEditRequestStatus::Approved->value,
                MeetingEditRequestStatus::Rejected->value,
                MeetingEditRequestStatus::Revoked->value,
            ])],
        ]);

        $status = MeetingEditRequestStatus::from($validated['status']);
        $current = $editRequest->status;

        if (in_array($status, [MeetingEditRequestStatus::Approved, MeetingEditRequestStatus::Rejected], true)
            && $current !== MeetingEditRequestStatus::Pending) {
            throw ValidationException::withMessages([
                'status' => 'Permintaan ini sudah diproses.',
            ]);
        }

        if ($status === MeetingEditRequestStatus::Revoked && $current !== MeetingEditRequestStatus::Approved) {
            throw ValidationException::withMessages([
                'status' => 'Hanya akses edit yang sudah disetujui yang dapat dicabut.',
            ]);
        }

        if ($status === MeetingEditRequestStatus::Approved && ($meeting->isFinal() || $meeting->isLocked())) {
            throw ValidationException::withMessages([
                'status' => 'Dokumen sudah final atau terkunci sehingga akses edit tidak dapat diberikan.',
            ]);
        }

        $editRequest->update([
            'status' => $status->value,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        $editRequest->loadMissing('user');
        $editRequest->user?->notify(new MeetingEditRequestReviewedNotification($meeting, $status, $request->user()));

        $audit->log(
            match ($status) {
                MeetingEditRequestStatus::Approved => 'meeting.edit_request_approved',
                MeetingEditRequestStatus::Rejected => 'meeting.edit_request_rejected',
                MeetingEditRequestStatus::Revoked => 'meeting.edit_request_revoked',
                default => 'meeting.edit_request_updated',
            },
            $meeting,
            match ($status) {
                MeetingEditRequestStatus::Approved => 'Menyetujui akses edit dokumen',
                MeetingEditRequestStatus::Rejected => 'Menolak permintaan akses edit dokumen',
                MeetingEditRequestStatus::Revoked => 'Mencabut akses edit dokumen',
                default => 'Memperbarui permintaan akses edit dokumen',
            },
            ['user_id' => $editRequest->user_id, 'status' => $status->value],
            $meeting->id,
        );

        $message = match ($status) {
            MeetingEditRequestStatus::Approved => 'Akses edit disetujui.',
            MeetingEditRequestStatus::Rejected => 'Permintaan akses edit ditolak.',
            MeetingEditRequestStatus::Revoked => 'Akses edit dicabut.',
            default => 'Status akses edit diperbarui.',
        };

        return back()->with('success', $message);
    }
}
