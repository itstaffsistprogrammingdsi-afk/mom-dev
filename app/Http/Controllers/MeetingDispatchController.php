<?php

namespace App\Http\Controllers;

use App\Enums\ApprovalStatus;
use App\Models\Meeting;
use App\Models\MeetingDispatch;
use App\Services\MeetingDispatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MeetingDispatchController extends Controller
{
    public function index(Request $request, Meeting $meeting, MeetingDispatchService $dispatches): JsonResponse
    {
        $this->authorize('view', $meeting);

        return response()->json([
            'threads' => $dispatches->threadsFor($meeting, $request->user()),
            'branch_head' => $dispatches->branchHeadPayload($meeting),
        ]);
    }

    public function store(Request $request, Meeting $meeting, MeetingDispatchService $dispatches): JsonResponse|RedirectResponse
    {
        $this->authorize('view', $meeting);
        abort_unless($request->user()->can('participateInCommunication', $meeting), 403);

        $validated = $request->validate([
            'kind' => ['required', Rule::in(['direct', 'forward'])],
            'route' => ['nullable', Rule::in(['branch_head', 'user'])],
            'recipient_ids' => ['nullable', 'array', 'max:20'],
            'recipient_ids.*' => ['integer', 'distinct', 'exists:users,id'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
            'trigger_approval' => ['boolean'],
        ]);

        $kind = $validated['kind'];
        $recipientIds = $validated['recipient_ids'] ?? [];
        $route = $validated['route'] ?? null;

        if ($kind === 'forward' && $recipientIds === []) {
            throw ValidationException::withMessages(['recipient_ids' => 'Pilih minimal satu penerima untuk diteruskan.']);
        }

        if ($kind === 'direct' && $route === 'user' && $recipientIds === []) {
            throw ValidationException::withMessages(['recipient_ids' => 'Pilih minimal satu penerima.']);
        }

        if ($kind === 'direct' && $route !== 'user') {
            $recipientIds = [];
        }

        $created = $dispatches->send(
            $meeting,
            $request->user(),
            $kind,
            $recipientIds,
            $route,
            $validated['subject'] ?? null,
            $validated['body'],
            $request->boolean('trigger_approval'),
        );

        $message = $kind === 'direct'
            ? 'Dokumen dikirim langsung kepada '.$created->pluck('recipient_name')->unique()->implode(', ').'.'
            : 'Dokumen diteruskan secara personal.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'dispatches' => $created,
                'threads' => $dispatches->threadsFor($meeting, $request->user()),
            ], 201);
        }

        return back()->with('success', $message);
    }

    public function reply(
        Request $request,
        Meeting $meeting,
        MeetingDispatch $dispatch,
        MeetingDispatchService $dispatches,
    ): JsonResponse|RedirectResponse {
        $this->authorize('view', $meeting);
        abort_unless($request->user()->can('participateInCommunication', $meeting), 403);
        abort_unless((int) $dispatch->meeting_id === (int) $meeting->id, 404);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'approval_status' => ['nullable', Rule::in([
                ApprovalStatus::Approved->value,
                ApprovalStatus::Rejected->value,
                ApprovalStatus::RevisionRequested->value,
            ])],
            'reason' => [
                Rule::requiredIf(fn () => in_array($request->input('approval_status'), [
                    ApprovalStatus::Rejected->value,
                    ApprovalStatus::RevisionRequested->value,
                ], true)),
                'nullable',
                'string',
                'max:2000',
            ],
        ]);

        $reply = $dispatches->reply(
            $meeting,
            $dispatch,
            $request->user(),
            $validated['body'],
            $validated['approval_status'] ?? null,
            $validated['reason'] ?? null,
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Balasan terkirim.',
                'reply' => $reply,
                'threads' => $dispatches->threadsFor($meeting, $request->user()),
            ], 201);
        }

        return back()->with('success', 'Balasan terkirim.');
    }

    public function read(
        Request $request,
        Meeting $meeting,
        MeetingDispatch $dispatch,
        MeetingDispatchService $dispatches,
    ): JsonResponse|RedirectResponse {
        $this->authorize('view', $meeting);
        abort_unless((int) $dispatch->meeting_id === (int) $meeting->id, 404);

        $dispatches->markRead($meeting, $dispatch, $request->user());

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Pesan ditandai dibaca.']);
        }

        return back();
    }
}
