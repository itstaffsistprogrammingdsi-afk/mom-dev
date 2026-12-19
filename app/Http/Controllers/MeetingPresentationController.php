<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Services\MeetingContentAnchorService;
use App\Services\MeetingPresentationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MeetingPresentationController extends Controller
{
    public function show(Request $request, Meeting $meeting, MeetingPresentationService $presentation): Response
    {
        $this->authorize('view', $meeting);

        if (! $meeting->isE2eEncrypted()) {
            app(MeetingContentAnchorService::class)->ensureMeeting($meeting);
        }

        return Inertia::render('Meetings/Present', [
            'meeting' => [
                'id' => $meeting->id,
                'title' => $meeting->title,
                'is_e2e_encrypted' => $meeting->isE2eEncrypted(),
            ],
            'presentation' => $presentation->payload($meeting),
        ]);
    }

    public function data(Request $request, Meeting $meeting, MeetingPresentationService $presentation): JsonResponse
    {
        $this->authorize('view', $meeting);

        if (! $meeting->isE2eEncrypted()) {
            app(MeetingContentAnchorService::class)->ensureMeeting($meeting);
        }

        return response()->json([
            'presentation' => $presentation->payload($meeting),
        ]);
    }
}
