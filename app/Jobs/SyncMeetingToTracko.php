<?php

namespace App\Jobs;

use App\Enums\AttachmentKind;
use App\Enums\TrackoSyncStatus;
use App\Models\AuditLog;
use App\Models\Meeting;
use App\Models\MeetingTrackoAttachment;
use App\Models\MeetingTrackoTask;
use App\Models\User;
use App\Services\Tracko\TrackoClient;
use App\Services\Tracko\TrackoException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Throwable;

class SyncMeetingToTracko implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    private const TRACKO_ATTACHMENT_MAX_BYTES = 11254 * 1024;

    public int $tries = 3;

    public int $timeout = 150;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 120];

    public int $uniqueFor = 600;

    public function __construct(public int $meetingId) {}

    public function uniqueId(): string
    {
        return 'meeting-tracko-'.$this->meetingId;
    }

    public function handle(TrackoClient $tracko): void
    {
        $meeting = Meeting::query()
            ->with([
                'trackoAttachments.attachment',
                'trackoTasks',
                'trackoPushedBy',
                'creator',
            ])
            ->find($this->meetingId);

        if (! $meeting || $meeting->tracko_card_id === null) {
            return;
        }

        if ($meeting->isE2eEncrypted()) {
            $meeting->update([
                'tracko_sync_status' => TrackoSyncStatus::Failed,
                'tracko_sync_error' => 'Dokumen terenkripsi tidak dapat dikirim ke Tracko.',
            ]);

            return;
        }

        $actor = $meeting->trackoPushedBy ?? $meeting->creator;

        if (! $actor instanceof User || blank($actor->email)) {
            $meeting->update([
                'tracko_sync_status' => TrackoSyncStatus::Failed,
                'tracko_sync_error' => 'User pengirim Tracko tidak ditemukan.',
            ]);

            return;
        }

        $meeting->update([
            'tracko_sync_status' => TrackoSyncStatus::Processing,
            'tracko_sync_error' => null,
        ]);

        foreach ($meeting->trackoTasks as $syncTask) {
            if ($syncTask->status !== 'pending') {
                continue;
            }

            $this->syncChecklistTask($tracko, $meeting, $syncTask, $actor);
        }

        foreach ($meeting->trackoAttachments as $syncAttachment) {
            if ($syncAttachment->status !== 'pending') {
                continue;
            }

            $this->syncAttachment($tracko, $meeting, $syncAttachment, $actor);
        }

        $this->finalize($meeting, $actor);
    }

    public function failed(?Throwable $exception): void
    {
        $meeting = Meeting::query()->find($this->meetingId);

        if (! $meeting) {
            return;
        }

        $meeting->update([
            'tracko_sync_status' => TrackoSyncStatus::Failed,
            'tracko_sync_error' => Str::limit($exception?->getMessage() ?? 'Pengiriman ke Tracko gagal.', 1000),
        ]);
    }

    private function syncChecklistTask(
        TrackoClient $tracko,
        Meeting $meeting,
        MeetingTrackoTask $syncTask,
        User $actor,
    ): void {
        $key = (string) Uuid::uuid5(
            Uuid::NAMESPACE_URL,
            'mom-meeting-task:'.$meeting->id.':'.$syncTask->action_item_id,
        );

        try {
            $task = $tracko->createChecklistTask($actor, (string) $meeting->tracko_card_id, $syncTask->title, $key);

            $syncTask->update([
                'status' => 'created',
                'tracko_task_id' => (string) ($task['id'] ?? ''),
                'error' => null,
                'synced_at' => now(),
            ]);
        } catch (TrackoException $exception) {
            if ($this->isTransient($exception)) {
                throw $exception;
            }

            $syncTask->update([
                'status' => 'failed',
                'error' => Str::limit($exception->getMessage(), 1000),
            ]);
        }
    }

    private function syncAttachment(
        TrackoClient $tracko,
        Meeting $meeting,
        MeetingTrackoAttachment $syncAttachment,
        User $actor,
    ): void {
        $attachment = $syncAttachment->attachment;

        if (! $attachment) {
            $syncAttachment->update([
                'status' => 'skipped',
                'error' => 'Lampiran sudah dihapus dari Meet-Go.',
            ]);

            return;
        }

        $key = (string) Uuid::uuid5(
            Uuid::NAMESPACE_URL,
            'mom-meeting-attachment:'.$meeting->id.':'.$attachment->id,
        );

        try {
            if ($attachment->kind === AttachmentKind::Link) {
                $url = (string) $attachment->url;

                if (preg_match('/^https?:\/\//i', $url) !== 1) {
                    $syncAttachment->update([
                        'status' => 'skipped',
                        'error' => 'Tautan lampiran tidak valid.',
                    ]);

                    return;
                }

                $result = $tracko->addBriefAttachmentLink($actor, (string) $meeting->tracko_card_id, $url, $key);
            } else {
                if (! $attachment->disk || ! $attachment->path) {
                    $syncAttachment->update([
                        'status' => 'skipped',
                        'error' => 'File lampiran tidak tersedia di penyimpanan Meet-Go.',
                    ]);

                    return;
                }

                if ((int) $attachment->size > self::TRACKO_ATTACHMENT_MAX_BYTES) {
                    $syncAttachment->update([
                        'status' => 'skipped',
                        'error' => 'Ukuran file melebihi batas brief attachment Tracko (11 MB).',
                    ]);

                    return;
                }

                $result = $tracko->addBriefAttachmentFile(
                    $actor,
                    (string) $meeting->tracko_card_id,
                    (string) $attachment->disk,
                    (string) $attachment->path,
                    (string) ($attachment->original_name ?: 'lampiran'),
                    $attachment->mime_type,
                    $key,
                );
            }

            $syncAttachment->update([
                'status' => 'synced',
                'tracko_brief_attachment_id' => (string) ($result['id'] ?? ''),
                'error' => null,
                'synced_at' => now(),
            ]);
        } catch (TrackoException $exception) {
            if ($this->isTransient($exception)) {
                throw $exception;
            }

            $syncAttachment->update([
                'status' => 'failed',
                'error' => Str::limit($exception->getMessage(), 1000),
            ]);
        }
    }

    private function finalize(Meeting $meeting, User $actor): void
    {
        $meeting->refresh()->load(['trackoAttachments', 'trackoTasks']);

        $attachments = $meeting->trackoAttachments;
        $tasks = $meeting->trackoTasks;

        $attachmentsSynced = $attachments->where('status', 'synced')->count();
        $tasksCreated = $tasks->where('status', 'created')->count();
        $hasProblems = $attachments->whereIn('status', ['failed', 'skipped', 'pending'])->isNotEmpty()
            || $tasks->whereIn('status', ['failed', 'pending'])->isNotEmpty();

        $status = $hasProblems ? TrackoSyncStatus::Partial : TrackoSyncStatus::Completed;

        $meeting->update([
            'tracko_sync_status' => $status,
            'tracko_sync_error' => null,
            'tracko_synced_at' => now(),
            'tracko_attachments_synced' => $attachmentsSynced,
            'tracko_tasks_created' => $tasksCreated,
        ]);

        AuditLog::query()->create([
            'user_id' => $actor->id,
            'action' => 'meeting.tracko_synced',
            'auditable_type' => $meeting->getMorphClass(),
            'auditable_id' => $meeting->getKey(),
            'meeting_id' => $meeting->id,
            'description' => 'Sinkronisasi notulen ke Tracko selesai',
            'changes' => [
                'status' => $status->value,
                'attachments_total' => $attachments->count(),
                'attachments_synced' => $attachmentsSynced,
                'tasks_total' => $tasks->count(),
                'tasks_created' => $tasksCreated,
            ],
        ]);

        if ($status === TrackoSyncStatus::Partial) {
            Log::warning('Sinkronisasi notulen ke Tracko selesai sebagian', [
                'meeting_id' => $meeting->id,
                'attachments_failed' => $attachments->where('status', 'failed')->count(),
                'attachments_skipped' => $attachments->where('status', 'skipped')->count(),
                'tasks_failed' => $tasks->where('status', 'failed')->count(),
            ]);
        }
    }

    private function isTransient(TrackoException $exception): bool
    {
        return $exception->status >= 500
            || in_array($exception->errorCode, ['TRACKO_UNAVAILABLE', 'MCP_IDEMPOTENCY_IN_PROGRESS'], true);
    }
}
