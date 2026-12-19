<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Models\MeetingPresence;
use App\Services\MeetingPresenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MeetingPresenceController extends Controller
{
    public function index(Request $request, MeetingPresenceService $presence): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['nullable', 'array', 'max:100'],
            'ids.*' => ['integer'],
        ]);

        $ids = collect($validated['ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values()->all();

        $visibleIds = Meeting::query()
            ->visibleTo($request->user())
            ->whereIn('id', $ids)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return response()->json([
            'presence' => (object) $presence->forMeetings($visibleIds, $request->user()->id),
            'ttl' => MeetingPresenceService::TTL_SECONDS,
        ]);
    }

    public function heartbeat(Request $request, Meeting $meeting, MeetingPresenceService $presence): JsonResponse
    {
        $this->authorize('view', $meeting);

        $validated = $request->validate([
            'client_id' => ['required', 'string', 'max:64'],
            'status' => ['nullable', Rule::in(['viewing', 'editing'])],
            'section' => ['nullable', 'string', 'max:80'],
            'context' => ['nullable', 'array'],
        ]);

        $status = ($validated['status'] ?? 'viewing') === 'editing' && $request->user()->can('update', $meeting)
            ? 'editing'
            : 'viewing';

        MeetingPresence::query()->updateOrCreate(
            [
                'meeting_id' => $meeting->id,
                'user_id' => $request->user()->id,
                'client_id' => $validated['client_id'],
            ],
            [
                'status' => $status,
                'section' => $validated['section'] ?? null,
                'context' => $validated['context'] ?? null,
                'last_seen_at' => now(),
            ],
        );

        $presence->pruneStale($meeting->id);

        return response()->json([
            'presence' => $presence->forMeeting($meeting->id, $request->user()->id),
            'ttl' => MeetingPresenceService::TTL_SECONDS,
        ]);
    }

    public function leave(Request $request, Meeting $meeting, MeetingPresenceService $presence): JsonResponse
    {
        $this->authorize('view', $meeting);

        $validated = $request->validate([
            'client_id' => ['required', 'string', 'max:64'],
        ]);

        MeetingPresence::query()
            ->where('meeting_id', $meeting->id)
            ->where('user_id', $request->user()->id)
            ->where('client_id', $validated['client_id'])
            ->delete();

        return response()->json([
            'presence' => $presence->forMeeting($meeting->id, $request->user()->id),
        ]);
    }
}
