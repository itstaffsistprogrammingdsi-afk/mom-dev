<?php

namespace App\Http\Controllers;

use App\Enums\Confidentiality;
use App\Models\ActionItem;
use App\Services\AuditLogger;
use App\Services\Tracko\TrackoBoardLocator;
use App\Services\Tracko\TrackoClient;
use App\Services\Tracko\TrackoException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

class TrackoIntegrationController extends Controller
{
    public function boards(Request $request, TrackoClient $tracko): JsonResponse
    {
        try {
            return response()->json([
                'data' => $tracko->projects($request->user()),
            ]);
        } catch (TrackoException $exception) {
            return $this->error($exception);
        }
    }

    public function store(
        Request $request,
        ActionItem $actionItem,
        TrackoClient $tracko,
        TrackoBoardLocator $locator,
        AuditLogger $audit,
    ): JsonResponse {
        $this->authorize('update', $actionItem->meeting);

        abort_if(
            $actionItem->meeting->isE2eEncrypted(),
            403,
            'Action item dari dokumen terenkripsi tidak dapat dikirim ke Tracko.'
        );

        abort_if(
            $actionItem->meeting->confidentiality === Confidentiality::Secret,
            403,
            'Action item dari notulen rahasia tidak dapat dikirim ke Tracko.'
        );

        if ($actionItem->is_encrypted) {
            return response()->json([
                'message' => 'Tugas terenkripsi tidak dapat dikirim ke Tracko.',
            ], 422);
        }

        $validated = $request->validate([
            'board_id' => ['required', 'uuid'],
            'assign_pic' => ['sometimes', 'boolean'],
        ]);

        abort_if($actionItem->tracko_card_id !== null, 409, 'Action item ini sudah dikirim ke Tracko.');

        try {
            $projects = $tracko->projects($request->user());
        } catch (TrackoException $exception) {
            return $this->error($exception);
        }

        $context = $locator->find($projects, $validated['board_id']);

        if ($context === null) {
            return response()->json([
                'message' => 'Board Tracko tidak ditemukan atau tidak dapat Anda akses.',
            ], 422);
        }

        $actionItem->loadMissing(['meeting:id,title', 'pic:id,name,email,tracko_user_id', 'division:id,name']);

        $payload = [
            'title' => $actionItem->title,
            'description' => $this->description($actionItem),
        ];

        if ($actionItem->due_date) {
            $payload['due_date'] = $actionItem->due_date->toDateString();
        }

        $assigneeId = $this->resolvePicAssignee($actionItem, $request, $tracko);
        $assigneeMatched = $assigneeId !== null;

        if ($assigneeId !== null) {
            $payload['assignees'] = [$assigneeId];
        }

        $idempotencyKey = (string) Uuid::uuid5(
            Uuid::NAMESPACE_URL,
            'mom-action-item:'.$actionItem->id.':'.hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)),
        );

        try {
            $card = $tracko->createCard($request->user(), $validated['board_id'], $payload, $idempotencyKey, 'mom_action_item_push');
        } catch (TrackoException $exception) {
            return $this->error($exception);
        }

        $cardId = (string) ($card['id'] ?? '');

        if ($cardId === '') {
            return response()->json([
                'message' => 'Tracko tidak mengembalikan ID card.',
            ], 502);
        }

        $workspaceId = (string) $context['workspace']['id'];
        $campaignId = (string) $context['campaign']['id'];
        $frontendUrl = rtrim((string) config('services.tracko.frontend_url'), '/');

        $actionItem->update([
            'tracko_card_id' => $cardId,
            'tracko_board_id' => (string) $context['board']['id'],
            'tracko_campaign_id' => $campaignId,
            'tracko_workspace_id' => $workspaceId,
            'tracko_board_name' => (string) $context['board']['name'],
            'tracko_card_url' => $frontendUrl !== ''
                ? $frontendUrl.'/workspaces/'.$workspaceId.'/campaigns/'.$campaignId.'/boards?card='.$cardId
                : null,
            'tracko_pushed_at' => now(),
            'tracko_pushed_by' => $request->user()->id,
        ]);

        $audit->log(
            'action_item.tracko_pushed',
            $actionItem,
            'Mengirim action item ke Tracko',
            meetingId: $actionItem->meeting_id,
        );

        return response()->json([
            'message' => 'Action item dikirim ke Tracko.',
            'data' => [
                'tracko_card_id' => $actionItem->tracko_card_id,
                'tracko_card_url' => $actionItem->tracko_card_url,
                'tracko_board_name' => $actionItem->tracko_board_name,
                'assignee_matched' => $assigneeMatched,
            ],
        ]);
    }

    private function resolvePicAssignee(ActionItem $actionItem, Request $request, TrackoClient $tracko): ?string
    {
        if (! $request->boolean('assign_pic', true) || ! $actionItem->pic) {
            return null;
        }

        if (filled($actionItem->pic->tracko_user_id)) {
            return (string) $actionItem->pic->tracko_user_id;
        }

        if (! $actionItem->pic->email) {
            return null;
        }

        try {
            $candidates = $tracko->assignmentCandidates($request->user(), $actionItem->pic->email);
        } catch (TrackoException $exception) {
            report($exception);

            return null;
        }

        foreach ($candidates as $candidate) {
            if (! is_array($candidate)) {
                continue;
            }

            if (strcasecmp((string) ($candidate['email'] ?? ''), $actionItem->pic->email) === 0) {
                return (string) $candidate['id'];
            }
        }

        return null;
    }

    private function description(ActionItem $actionItem): string
    {
        $parts = [];

        if (filled($actionItem->description)) {
            $parts[] = '<p>'.nl2br(e((string) $actionItem->description)).'</p>';
        }

        $sourceUrl = route('meetings.show', $actionItem->meeting_id);
        $parts[] = '<p><strong>Sumber:</strong> '.e((string) $actionItem->meeting?->title).' — '.e($sourceUrl).'</p>';

        $pic = $actionItem->pic?->name ?? $actionItem->pic_name ?? $actionItem->division?->name ?? 'Belum ada PIC';
        $parts[] = '<p><strong>PIC:</strong> '.e($pic).'</p>';

        if ($actionItem->due_date) {
            $parts[] = '<p><strong>Tenggat:</strong> '.e($actionItem->due_date->translatedFormat('d F Y')).'</p>';
        }

        return implode('', $parts);
    }

    private function error(TrackoException $exception): JsonResponse
    {
        return response()->json([
            'message' => $exception->getMessage(),
            'code' => $exception->errorCode,
        ], $exception->status);
    }
}
