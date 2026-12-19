<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Services\MeetingTimelineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeetingTimelineController extends Controller
{
    public function index(Request $request, Meeting $meeting, MeetingTimelineService $timeline): JsonResponse
    {
        $this->authorize('view', $meeting);

        return response()->json([
            'events' => $timeline->payload($meeting),
        ]);
    }
}
