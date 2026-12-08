<?php

namespace App\Http\Controllers;

use App\Enums\ActionItemStatus;
use App\Enums\AttachmentKind;
use App\Enums\Confidentiality;
use App\Enums\TrackoSyncStatus;
use App\Jobs\SyncMeetingToTracko;
use App\Models\ActionItem;
use App\Models\Attachment;
use App\Models\Meeting;
use App\Models\MeetingTrackoAttachment;
use App\Models\MeetingTrackoTask;
use App\Services\AuditLogger;
use App\Services\Tracko\TrackoBoardLocator;
use App\Services\Tracko\TrackoClient;
use App\Services\Tracko\TrackoDescriptionBuilder;
use App\Services\Tracko\TrackoException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

class MeetingTrackoController extends Controller
{
    private const TRACKO_ATTACHMENT_MAX_BYTES = 11254 * 1024;

    public function store(
        Request $request,
        Meeting $meeting,
        TrackoClient $tracko,
        TrackoBoardLocator $locator,
        TrackoDescriptionBuilder $descriptionBuilder,
        AuditLogger $audit,
    ): JsonResponse {
        $this->authorize('pushToTracko', $meeting);

        abort_if($meeting->isE2eEncrypted(), 403, 'Dokumen terenkripsi tidak dapat dikirim ke Tracko.');

        $validated = $request->validate([
            'board_id' => ['required', 'uuid'],
            'acknowledge_confidentiality' => ['sometimes', 'boolean'],
        ]);

        abort_if($meeting->tracko_card_id !== null, 409, 'Notulen ini sudah dikirim ke Tracko.');

        $isSyncing = in_array($meeting->tracko_sync_status, [TrackoSyncStatus::Queued, TrackoSyncStatus::Processing], true);
        $isStale = $meeting->tracko_pushed_at?->lt(now()->subMinutes(10)) ?? false;

        abort_if($isSyncing && ! $isStale, 409, 'Pengiriman ke Tracko sedang berjalan.');

        if ($meeting->confidentiality === Confidentiality::Restricted && ! $request->boolean('acknowledge_confidentiality')) {
            return response()->json([
                'message' => 'Notulen terbatas memerlukan konfirmasi sebelum dikirim ke Tracko.',
            ], 422);
        }

        $lock = Cache::lock('meeting-tracko:'.$meeting->id, 60);

        if (! $lock->get()) {
            return response()->json([
                'message' => 'Pengiriman ke Tracko sedang berjalan.',
            ], 409);
        }

        try {
            $projects = $tracko->projects($request->user());
            $context = $locator->find($projects, $validated['board_id']);

            if ($context === null) {
                return response()->json([
                    'message' => 'Board Tracko tidak ditemukan atau tidak dapat Anda akses.',
                ], 422);
            }

            $payload = $this->cardPayload($meeting, $descriptionBuilder);

            $meeting->forceFill(['tracko_card_payload' => $payload])->save();

            $idempotencyKey = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'mom-meeting:'.$meeting->id);
            $card = $tracko->createCard($request->user(), $validated['board_id'], $payload, $idempotencyKey, 'mom_meeting_push');
            $cardId = (string) ($card['id'] ?? '');

            if ($cardId === '') {
                return response()->json([
                    'message' => 'Tracko tidak mengembalikan ID card.',
                ], 502);
            }

            $workspaceId = (string) $context['workspace']['id'];
            $campaignId = (string) $context['campaign']['id'];
            $frontendUrl = rtrim((string) config('services.tracko.frontend_url'), '/');

            DB::transaction(function () use ($meeting, $cardId, $context, $workspaceId, $campaignId, $frontendUrl, $request): void {
                $meeting->update([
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
                    'tracko_sync_status' => TrackoSyncStatus::Queued,
                    'tracko_sync_error' => null,
                    'tracko_synced_at' => null,
                ]);

                $this->seedSyncItems($meeting);
            });

            try {
                SyncMeetingToTracko::dispatch($meeting->id);
            } catch (\Throwable $exception) {
                $meeting->update([
                    'tracko_sync_status' => TrackoSyncStatus::Failed,
                    'tracko_sync_error' => 'Card dibuat, tetapi antrean sinkronisasi gagal dijalankan.',
                ]);

                return response()->json([
                    'message' => 'Card dibuat di Tracko, tetapi antrean sinkronisasi gagal dijalankan. Coba lagi dari halaman notulen.',
                ], 502);
            }

            $audit->log('meeting.tracko_pushed', $meeting, 'Mengirim notulen ke Tracko', meetingId: $meeting->id);

            $meeting->refresh();

            return response()->json([
                'message' => 'Card dibuat di Tracko. Checklist dan lampiran sedang dikirim.',
                'data' => [
                    'tracko_card_id' => $meeting->tracko_card_id,
                    'tracko_card_url' => $meeting->tracko_card_url,
                    'tracko_board_name' => $meeting->tracko_board_name,
                    'tracko_sync_status' => $meeting->tracko_sync_status?->value,
                    'tracko_attachments_total' => $meeting->tracko_attachments_total,
                    'tracko_tasks_total' => $meeting->tracko_tasks_total,
                ],
            ], 202);
        } catch (TrackoException $exception) {
            $meeting->forceFill([
                'tracko_sync_status' => TrackoSyncStatus::Failed,
                'tracko_sync_error' => Str::limit($exception->getMessage(), 1000),
                'tracko_card_payload' => in_array($exception->status, [401, 403, 422], true)
                    ? null
                    : $meeting->tracko_card_payload,
            ])->save();

            return $this->error($exception);
        } finally {
            $lock->release();
        }
    }

    public function status(Request $request, Meeting $meeting): JsonResponse
    {
        $this->authorize('view', $meeting);

        abort_if($meeting->isE2eEncrypted(), 403, 'Dokumen terenkripsi tidak dapat dikirim ke Tracko.');

        $meeting->loadMissing([
            'trackoAttachments:id,meeting_id,attachment_id,status,error,tracko_brief_attachment_id,synced_at',
            'trackoAttachments.attachment:id,original_name',
            'trackoTasks:id,meeting_id,action_item_id,title,status,error,tracko_task_id,synced_at',
        ]);

        $attachments = $meeting->trackoAttachments;
        $tasks = $meeting->trackoTasks;

        $errors = $attachments
            ->filter(fn (MeetingTrackoAttachment $row) => in_array($row->status, ['failed', 'skipped'], true))
            ->map(fn (MeetingTrackoAttachment $row) => [
                'type' => 'attachment',
                'name' => $row->attachment?->original_name ?? 'Lampiran',
                'status' => $row->status,
                'message' => $row->error,
            ])
            ->merge(
                $tasks
                    ->filter(fn (MeetingTrackoTask $row) => $row->status === 'failed')
                    ->map(fn (MeetingTrackoTask $row) => [
                        'type' => 'task',
                        'name' => $row->title,
                        'status' => $row->status,
                        'message' => $row->error,
                    ])
            )
            ->values();

        $isStale = in_array($meeting->tracko_sync_status, [TrackoSyncStatus::Queued, TrackoSyncStatus::Processing], true)
            && $meeting->tracko_pushed_at?->lt(now()->subMinutes(10));

        return response()->json([
            'data' => [
                'tracko_card_id' => $meeting->tracko_card_id,
                'tracko_card_url' => $meeting->tracko_card_url,
                'tracko_board_name' => $meeting->tracko_board_name,
                'status' => $meeting->tracko_sync_status?->value,
                'is_stale' => (bool) $isStale,
                'error' => $meeting->tracko_sync_error,
                'attachments' => [
                    'total' => $attachments->count(),
                    'synced' => $attachments->where('status', 'synced')->count(),
                    'failed' => $attachments->where('status', 'failed')->count(),
                    'skipped' => $attachments->where('status', 'skipped')->count(),
                    'pending' => $attachments->where('status', 'pending')->count(),
                ],
                'tasks' => [
                    'total' => $tasks->count(),
                    'created' => $tasks->where('status', 'created')->count(),
                    'failed' => $tasks->where('status', 'failed')->count(),
                    'pending' => $tasks->where('status', 'pending')->count(),
                ],
                'errors' => $errors,
            ],
        ]);
    }

    public function retry(Request $request, Meeting $meeting, AuditLogger $audit): JsonResponse
    {
        $this->authorize('pushToTracko', $meeting);

        abort_if($meeting->isE2eEncrypted(), 403, 'Dokumen terenkripsi tidak dapat dikirim ke Tracko.');

        abort_if($meeting->tracko_card_id === null, 422, 'Card Tracko belum dibuat.');

        $isSyncing = in_array($meeting->tracko_sync_status, [TrackoSyncStatus::Queued, TrackoSyncStatus::Processing], true);
        $isStale = $meeting->tracko_pushed_at?->lt(now()->subMinutes(10)) ?? false;

        abort_if($isSyncing && ! $isStale, 409, 'Pengiriman ke Tracko sedang berjalan.');

        $retryableAttachments = $meeting->trackoAttachments()->whereIn('status', ['failed', 'pending'])->count();
        $retryableTasks = $meeting->trackoTasks()->whereIn('status', ['failed', 'pending'])->count();

        if ($retryableAttachments === 0 && $retryableTasks === 0) {
            return response()->json([
                'message' => 'Tidak ada item yang perlu dikirim ulang.',
            ], 422);
        }

        $meeting->trackoAttachments()->where('status', 'failed')->update([
            'status' => 'pending',
            'error' => null,
        ]);

        $meeting->trackoTasks()->where('status', 'failed')->update([
            'status' => 'pending',
            'error' => null,
        ]);

        $meeting->update([
            'tracko_sync_status' => TrackoSyncStatus::Queued,
            'tracko_sync_error' => null,
            'tracko_synced_at' => null,
        ]);

        try {
            SyncMeetingToTracko::dispatch($meeting->id);
        } catch (\Throwable $exception) {
            $meeting->update([
                'tracko_sync_status' => TrackoSyncStatus::Failed,
                'tracko_sync_error' => 'Antrean sinkronisasi Tracko gagal dijalankan.',
            ]);

            return response()->json([
                'message' => 'Antrean sinkronisasi Tracko gagal dijalankan. Coba lagi beberapa saat.',
            ], 502);
        }

        $audit->log('meeting.tracko_retried', $meeting, 'Mengirim ulang item notulen ke Tracko', meetingId: $meeting->id);

        return response()->json([
            'message' => 'Item yang gagal akan dikirim ulang ke Tracko.',
            'data' => [
                'tracko_sync_status' => TrackoSyncStatus::Queued->value,
            ],
        ], 202);
    }

    /**
     * @return array{title: string, description: string}
     */
    private function cardPayload(Meeting $meeting, TrackoDescriptionBuilder $descriptionBuilder): array
    {
        $stored = $meeting->tracko_card_payload;

        if (is_array($stored) && isset($stored['title'], $stored['description'])) {
            return [
                'title' => (string) $stored['title'],
                'description' => (string) $stored['description'],
            ];
        }

        return [
            'title' => Str::limit($meeting->title, 255, ''),
            'description' => $descriptionBuilder->build($meeting),
        ];
    }

    private function seedSyncItems(Meeting $meeting): void
    {
        $meeting->loadMissing([
            'actionItems:id,meeting_id,title,status,is_encrypted,pic_id,pic_name,division_id,due_date',
            'actionItems.pic:id,name',
            'actionItems.division:id,name',
            'attachments:id,meeting_id,kind,disk,path,url,original_name,mime_type,size',
        ]);

        $actionItems = $meeting->actionItems
            ->filter(fn (ActionItem $item) => in_array($item->status, [ActionItemStatus::New, ActionItemStatus::InProgress], true))
            ->values();

        foreach ($actionItems as $actionItem) {
            $encrypted = (bool) $actionItem->is_encrypted;

            MeetingTrackoTask::query()->updateOrCreate(
                ['action_item_id' => $actionItem->id],
                [
                    'meeting_id' => $meeting->id,
                    'title' => $encrypted ? ActionItem::MASKED_TITLE : $this->taskTitle($actionItem),
                    'status' => $encrypted ? 'skipped' : 'pending',
                    'tracko_task_id' => null,
                    'error' => $encrypted ? 'Tugas terenkripsi tidak dikirim ke Tracko.' : null,
                    'synced_at' => null,
                ],
            );
        }

        $meeting->trackoTasks()
            ->whereNotIn('action_item_id', $actionItems->pluck('id'))
            ->delete();

        $attachments = $meeting->attachments;

        foreach ($attachments as $attachment) {
            $status = $this->attachmentInitialStatus($attachment);
            $error = $status === 'skipped' ? $this->attachmentSkipReason($attachment) : null;

            MeetingTrackoAttachment::query()->updateOrCreate(
                ['attachment_id' => $attachment->id],
                [
                    'meeting_id' => $meeting->id,
                    'status' => $status,
                    'tracko_brief_attachment_id' => null,
                    'error' => $error,
                    'synced_at' => null,
                ],
            );
        }

        $meeting->trackoAttachments()
            ->whereNotIn('attachment_id', $attachments->pluck('id'))
            ->delete();

        $meeting->update([
            'tracko_attachments_total' => $attachments->count(),
            'tracko_attachments_synced' => 0,
            'tracko_tasks_total' => $actionItems->count(),
            'tracko_tasks_created' => 0,
        ]);
    }

    private function attachmentInitialStatus(Attachment $attachment): string
    {
        if ($attachment->kind === AttachmentKind::Link) {
            return preg_match('/^https?:\/\//i', (string) $attachment->url) === 1 ? 'pending' : 'skipped';
        }

        if (! $attachment->path || ! $attachment->disk) {
            return 'skipped';
        }

        if ((int) $attachment->size > self::TRACKO_ATTACHMENT_MAX_BYTES) {
            return 'skipped';
        }

        return 'pending';
    }

    private function attachmentSkipReason(Attachment $attachment): string
    {
        if ($attachment->kind === AttachmentKind::Link) {
            return 'Tautan lampiran tidak valid.';
        }

        if (! $attachment->path || ! $attachment->disk) {
            return 'File lampiran tidak tersedia di penyimpanan Meet-Go.';
        }

        return 'Ukuran file melebihi batas brief attachment Tracko (11 MB).';
    }

    private function taskTitle(ActionItem $actionItem): string
    {
        if ($actionItem->is_encrypted) {
            return ActionItem::MASKED_TITLE;
        }

        $owner = $actionItem->pic?->name ?? $actionItem->pic_name ?? $actionItem->division?->name;
        $parts = array_values(array_filter([
            $actionItem->title,
            $owner,
            $actionItem->due_date?->format('d/m/Y'),
        ], fn (mixed $value) => filled($value)));

        return Str::limit(implode(' — ', $parts), 255, '…');
    }

    private function error(TrackoException $exception): JsonResponse
    {
        return response()->json([
            'message' => $exception->getMessage(),
            'code' => $exception->errorCode,
        ], $exception->status);
    }
}
