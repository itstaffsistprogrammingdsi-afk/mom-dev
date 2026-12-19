<?php

namespace App\Http\Controllers;

use App\Enums\ApprovalStatus;
use App\Models\Meeting;
use App\Models\MeetingApproval;
use App\Services\MeetingApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MeetingApprovalController extends Controller
{
    public function sync(
        Request $request,
        Meeting $meeting,
        MeetingApprovalService $approvals,
    ): RedirectResponse {
        $this->authorize('manageApprovers', $meeting);

        $validated = $request->validate([
            'mode' => ['required', Rule::in(['parallel', 'sequential'])],
            'approvers' => ['required', 'array', 'min:1', 'max:20'],
            'approvers.*.user_id' => ['required', 'integer', 'distinct', 'exists:users,id'],
        ]);

        $approvals->syncApprovers($meeting, $request->user(), $validated['approvers'], $validated['mode']);

        return back()->with('success', 'Approver dokumen berhasil diperbarui.');
    }

    public function respond(
        Request $request,
        Meeting $meeting,
        MeetingApproval $approval,
        MeetingApprovalService $approvals,
    ): RedirectResponse {
        abort_unless((int) $approval->meeting_id === (int) $meeting->id, 404);
        $this->authorize('view', $meeting);
        abort_unless((int) $approval->user_id === (int) $request->user()->id, 403);
        abort_if($meeting->isLocked(), 422, 'Dokumen terkunci.');

        $validated = $request->validate([
            'status' => ['required', Rule::in([
                ApprovalStatus::Approved->value,
                ApprovalStatus::Rejected->value,
                ApprovalStatus::RevisionRequested->value,
            ])],
            'reason' => [
                Rule::requiredIf(fn () => in_array($request->input('status'), [
                    ApprovalStatus::Rejected->value,
                    ApprovalStatus::RevisionRequested->value,
                ], true)),
                'nullable',
                'string',
                'max:2000',
            ],
        ]);

        $updated = $approvals->respond(
            $meeting,
            $approval,
            $request->user(),
            $validated['status'],
            $validated['reason'] ?? null,
        );

        $message = match ($updated->status) {
            ApprovalStatus::Approved => 'Dokumen disetujui.',
            ApprovalStatus::Rejected => 'Dokumen ditolak.',
            ApprovalStatus::RevisionRequested => 'Permintaan revisi dikirim.',
            default => 'Respons approval disimpan.',
        };

        return back()->with('success', $message);
    }

    public function signature(
        Request $request,
        Meeting $meeting,
        MeetingApproval $approval,
        MeetingApprovalService $approvals,
    ): RedirectResponse {
        abort_unless((int) $approval->meeting_id === (int) $meeting->id, 404);
        $this->authorize('view', $meeting);
        abort_unless((int) $approval->user_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'signature' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        $approvals->saveSignature($meeting, $approval, $request->user(), $validated['signature']);

        return back()->with('success', 'Tanda tangan berhasil disimpan.');
    }

    public function showSignature(Request $request, Meeting $meeting, MeetingApproval $approval): StreamedResponse
    {
        abort_unless((int) $approval->meeting_id === (int) $meeting->id, 404);
        $this->authorize('view', $meeting);

        $path = $approval->signature_path;

        abort_unless($path && Storage::disk('local')->exists($path), 404);

        $absolutePath = Storage::disk('local')->path($path);
        $mime = @mime_content_type($absolutePath) ?: 'image/png';
        $name = $approval->signature_original_name ?: 'tanda-tangan-approver.png';

        return Storage::disk('local')->response($path, $name, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.addslashes($name).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
