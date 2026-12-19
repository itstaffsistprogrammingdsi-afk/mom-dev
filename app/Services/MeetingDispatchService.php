<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Models\Branch;
use App\Models\Meeting;
use App\Models\MeetingApproval;
use App\Models\MeetingDispatch;
use App\Models\MeetingMemberExclusion;
use App\Models\User;
use App\Notifications\MeetingDispatchNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MeetingDispatchService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MeetingTimelineService $timeline,
        private readonly MeetingApprovalService $approvals,
        private readonly MeetingDocumentMemberResolver $members,
    ) {}

    public function resolveBranch(Meeting $meeting): ?Branch
    {
        $meeting->loadMissing(['businessLocation', 'division']);

        $branchId = $meeting->businessLocation?->branch_id ?? $meeting->division?->branch_id;

        return $branchId ? Branch::query()->find($branchId) : null;
    }

    public function resolveBranchHead(Branch $branch): ?User
    {
        if ($branch->head_id) {
            $head = User::query()
                ->whereKey($branch->head_id)
                ->where('is_active', true)
                ->where('role', 'kepala_cabang')
                ->first();

            if ($head) {
                return $head;
            }
        }

        return User::query()
            ->where('is_active', true)
            ->where('role', 'kepala_cabang')
            ->where('branch_id', $branch->id)
            ->orderBy('name')
            ->first();
    }

    /**
     * @return array{id: int, name: string, branch: array{id: int, name: string}}|null
     */
    public function branchHeadPayload(Meeting $meeting): ?array
    {
        $branch = $this->resolveBranch($meeting);
        $head = $branch ? $this->resolveBranchHead($branch) : null;

        if (! $branch || ! $head) {
            return null;
        }

        return [
            'id' => $head->id,
            'name' => $head->name,
            'branch' => ['id' => $branch->id, 'name' => $branch->name],
        ];
    }

    /**
     * @param  array<int, int>  $recipientIds
     * @return Collection<int, MeetingDispatch>
     */
    public function send(
        Meeting $meeting,
        User $actor,
        string $kind,
        array $recipientIds = [],
        ?string $route = null,
        ?string $subject = null,
        string $body = '',
        bool $triggerApproval = false,
    ): Collection {
        if (! in_array($kind, ['direct', 'forward'], true)) {
            throw ValidationException::withMessages(['kind' => 'Jenis pengiriman tidak valid.']);
        }

        $body = trim($body);

        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Isi pesan wajib diisi.']);
        }

        $subject = filled($subject) ? mb_substr(trim((string) $subject), 0, 255) : null;
        $branch = $kind === 'direct' ? $this->resolveBranch($meeting) : null;
        $branchId = null;

        if ($kind === 'direct') {
            $useBranchHead = $route === 'branch_head' || $recipientIds === [];

            if ($useBranchHead) {
                if (! $branch) {
                    throw ValidationException::withMessages(['recipient_ids' => 'Dokumen belum memiliki lokasi atau divisi dengan cabang. Atur lokasi bisnis terlebih dahulu.']);
                }

                $head = $this->resolveBranchHead($branch);

                if (! $head) {
                    throw ValidationException::withMessages(['recipient_ids' => 'Kepala Cabang untuk lokasi ini belum ditentukan.']);
                }

                $recipients = collect([$head]);
                $branchId = $branch->id;
            } else {
                $recipients = User::query()
                    ->whereIn('id', $recipientIds)
                    ->where('is_active', true)
                    ->get();

                if ($recipients->count() !== count(array_unique($recipientIds))) {
                    throw ValidationException::withMessages(['recipient_ids' => 'Salah satu penerima tidak ditemukan atau tidak aktif.']);
                }

                $branchId = $branch?->id;
            }
        } else {
            $recipients = User::query()
                ->whereIn('id', $recipientIds)
                ->where('is_active', true)
                ->get();

            if ($recipients->count() !== count(array_unique($recipientIds))) {
                throw ValidationException::withMessages(['recipient_ids' => 'Salah satu penerima tidak ditemukan atau tidak aktif.']);
            }

            $memberIds = $this->members->resolve($meeting, null)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $invalid = $recipients->first(fn (User $recipient) => ! in_array((int) $recipient->id, $memberIds, true));

            if ($invalid) {
                throw ValidationException::withMessages(['recipient_ids' => "Penerima {$invalid->name} bukan anggota dokumen ini."]);
            }
        }

        if ($recipients->contains(fn (User $recipient) => (int) $recipient->id === (int) $actor->id)) {
            throw ValidationException::withMessages(['recipient_ids' => 'Anda tidak dapat mengirim pesan kepada diri sendiri.']);
        }

        $batchId = (string) Str::uuid();

        $created = DB::transaction(function () use ($meeting, $actor, $kind, $recipients, $branchId, $subject, $body, $triggerApproval, $batchId) {
            $created = collect();

            foreach ($recipients as $recipient) {
                if ($kind === 'direct') {
                    MeetingMemberExclusion::query()
                        ->where('meeting_id', $meeting->id)
                        ->where('user_id', $recipient->id)
                        ->delete();

                    if (! $meeting->participants()->where('user_id', $recipient->id)->exists()) {
                        $meeting->participants()->create([
                            'user_id' => $recipient->id,
                            'name' => $recipient->name,
                            'email' => $recipient->email,
                            'attendance' => 'invited',
                            'source' => 'direct',
                        ]);
                    }
                }

                $approval = null;

                if ($kind === 'direct' && $triggerApproval) {
                    $approval = $this->approvals->appendApprover($meeting, $recipient, $actor);
                }

                $dispatch = $meeting->dispatches()->create([
                    'batch_id' => $batchId,
                    'kind' => $kind,
                    'sender_id' => $actor->id,
                    'sender_name' => $actor->name,
                    'recipient_id' => $recipient->id,
                    'recipient_name' => $recipient->name,
                    'branch_id' => $kind === 'direct' ? $branchId : null,
                    'subject' => $subject,
                    'body' => $body,
                    'approval_id' => $approval?->id,
                    'is_official' => $kind === 'direct',
                ]);

                $created->push($dispatch);

                $label = $kind === 'direct' ? 'langsung' : 'secara personal';
                $target = $kind === 'direct' ? 'Kepala Cabang' : 'anggota';

                $this->timeline->log(
                    $meeting,
                    $kind === 'direct' ? 'dispatch.direct' : 'dispatch.forward',
                    $actor,
                    $dispatch,
                    "{$actor->name} mengirim dokumen {$label} kepada {$recipient->name} ({$target}).",
                    [
                        'dispatch_id' => $dispatch->id,
                        'kind' => $kind,
                        'is_official' => $kind === 'direct',
                        'recipient_id' => $recipient->id,
                        'recipient_name' => $recipient->name,
                        'approval_id' => $approval?->id,
                        'subject' => $subject,
                    ],
                );
            }

            $this->audit->log(
                $kind === 'direct' ? 'meeting.direct_sent' : 'meeting.forwarded',
                $meeting,
                $kind === 'direct' ? 'Mengirim dokumen langsung' : 'Meneruskan dokumen secara personal',
                [
                    'batch_id' => $batchId,
                    'recipient_ids' => $recipients->pluck('id')->all(),
                    'approval_ids' => $created->pluck('approval_id')->filter()->values()->all(),
                    'trigger_approval' => $triggerApproval,
                ],
                $meeting->id,
            );

            return $created;
        });

        foreach ($created as $dispatch) {
            $recipient = $recipients->firstWhere('id', $dispatch->recipient_id);

            if ($recipient && (int) $recipient->id !== (int) $actor->id) {
                $recipient->notify(new MeetingDispatchNotification($meeting, $dispatch));
            }
        }

        return $created;
    }

    public function reply(
        Meeting $meeting,
        MeetingDispatch $dispatch,
        User $actor,
        string $body,
        ?string $approvalStatus = null,
        ?string $reason = null,
    ): MeetingDispatch {
        if ((int) $dispatch->meeting_id !== (int) $meeting->id) {
            abort(404);
        }

        if ((int) $dispatch->recipient_id !== (int) $actor->id) {
            throw new AuthorizationException('Hanya penerima pesan yang dapat membalas.');
        }

        $body = trim($body);

        if ($body === '') {
            throw ValidationException::withMessages(['body' => 'Isi balasan wajib diisi.']);
        }

        $reason = filled($reason) ? trim((string) $reason) : null;
        $root = $dispatch->parent_id ? MeetingDispatch::query()->findOrFail($dispatch->parent_id) : $dispatch;
        $approvalId = $root->approval_id ?? $dispatch->approval_id;
        $approvalResult = null;

        if ($approvalStatus !== null && $approvalStatus !== '') {
            if (! in_array($approvalStatus, [
                ApprovalStatus::Approved->value,
                ApprovalStatus::Rejected->value,
                ApprovalStatus::RevisionRequested->value,
            ], true)) {
                throw ValidationException::withMessages(['approval_status' => 'Status approval tidak valid.']);
            }

            if (! $approvalId) {
                throw ValidationException::withMessages(['approval_status' => 'Pesan ini tidak terkait dengan approval.']);
            }

            $approval = MeetingApproval::query()->findOrFail($approvalId);
            $approvalResult = $this->approvals->respond($meeting, $approval, $actor, $approvalStatus, $reason);
        } elseif (in_array($dispatch->kind, ['direct', 'reply'], true)) {
            $reason = null;
        }

        $reply = DB::transaction(function () use ($meeting, $dispatch, $root, $actor, $body, $approvalId, $approvalResult, $reason) {
            $reply = $meeting->dispatches()->create([
                'parent_id' => $root->id,
                'batch_id' => $root->batch_id,
                'kind' => 'reply',
                'sender_id' => $actor->id,
                'sender_name' => $actor->name,
                'recipient_id' => $dispatch->sender_id,
                'recipient_name' => $dispatch->sender_name,
                'branch_id' => $root->branch_id,
                'subject' => $root->subject,
                'body' => $body,
                'approval_id' => $approvalId,
                'is_official' => $root->is_official,
            ]);

            $statusText = $approvalResult ? " Status approval: {$approvalResult->status->label()}." : '';

            $this->timeline->log(
                $meeting,
                'dispatch.reply',
                $actor,
                $reply,
                "{$actor->name} membalas pesan kepada {$dispatch->sender_name}.{$statusText}",
                [
                    'dispatch_id' => $reply->id,
                    'root_id' => $root->id,
                    'parent_id' => $dispatch->id,
                    'is_official' => $root->is_official,
                    'approval_id' => $approvalId,
                    'approval_status' => $approvalResult?->status?->value,
                    'approval_reason' => $approvalResult?->reason ?? $reason,
                    'body' => $root->is_official ? $body : null,
                ],
            );

            $this->audit->log(
                'meeting.dispatch_replied',
                $meeting,
                'Membalas pesan komunikasi dokumen',
                [
                    'dispatch_id' => $reply->id,
                    'parent_id' => $dispatch->id,
                    'recipient_id' => $dispatch->sender_id,
                    'approval_status' => $approvalResult?->status?->value,
                ],
                $meeting->id,
            );

            return $reply;
        });

        $target = $dispatch->sender_id ? User::query()->find($dispatch->sender_id) : null;

        if ($target && (int) $target->id !== (int) $actor->id) {
            $target->notify(new MeetingDispatchNotification($meeting, $reply));
        }

        return $reply;
    }

    public function markRead(Meeting $meeting, MeetingDispatch $dispatch, User $actor): MeetingDispatch
    {
        if ((int) $dispatch->meeting_id !== (int) $meeting->id) {
            abort(404);
        }

        if ((int) $dispatch->recipient_id !== (int) $actor->id) {
            throw new AuthorizationException('Hanya penerima pesan yang dapat menandai pesan dibaca.');
        }

        if ($dispatch->read_at === null) {
            $dispatch->update(['read_at' => now()]);
        }

        return $dispatch->fresh();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function threadsFor(Meeting $meeting, User $user): array
    {
        $roots = $meeting->dispatches()
            ->whereNull('parent_id')
            ->where(function ($query) use ($user) {
                $query->where('is_official', true)
                    ->orWhere('sender_id', $user->id)
                    ->orWhere('recipient_id', $user->id);
            })
            ->with(['replies', 'approval', 'branch:id,name'])
            ->orderByDesc('id')
            ->get();

        $approvalSummary = $this->approvals->summary($meeting, $user);
        $approvalMap = collect($approvalSummary['approvers'])->keyBy('id');
        $canParticipate = $user->can('participateInCommunication', $meeting);

        return $roots->map(function (MeetingDispatch $root) use ($user, $approvalMap, $canParticipate) {
            $all = collect([$root])->merge($root->replies);
            $replyTarget = $all
                ->filter(fn (MeetingDispatch $message) => (int) $message->recipient_id === (int) $user->id)
                ->sortByDesc('id')
                ->first();

            $unread = $all->contains(fn (MeetingDispatch $message) => (int) $message->recipient_id === (int) $user->id && $message->read_at === null);

            $approvalInfo = null;

            if ($root->approval_id) {
                $summaryRow = $approvalMap->get($root->approval_id);

                if ($summaryRow) {
                    $approvalInfo = [
                        'id' => $summaryRow['id'],
                        'status' => $summaryRow['status'],
                        'status_label' => $summaryRow['status_label'],
                        'reason' => $summaryRow['reason'],
                        'can_respond' => $summaryRow['can_respond'],
                    ];
                }
            }

            return [
                'id' => $root->id,
                'kind' => $root->kind,
                'is_official' => $root->is_official,
                'sender_id' => $root->sender_id,
                'sender_name' => $root->sender_name,
                'recipient_id' => $root->recipient_id,
                'recipient_name' => $root->recipient_name,
                'subject' => $root->subject,
                'body' => $root->body,
                'branch_name' => $root->branch?->name,
                'approval_id' => $root->approval_id,
                'approval' => $approvalInfo,
                'created_at' => $root->created_at?->toIso8601String(),
                'read_at' => $root->read_at?->toIso8601String(),
                'unread' => $unread,
                'can_reply' => $canParticipate && $replyTarget !== null,
                'reply_to_id' => $replyTarget?->id,
                'replies' => $root->replies->map(fn (MeetingDispatch $reply) => [
                    'id' => $reply->id,
                    'kind' => $reply->kind,
                    'sender_id' => $reply->sender_id,
                    'sender_name' => $reply->sender_name,
                    'recipient_id' => $reply->recipient_id,
                    'recipient_name' => $reply->recipient_name,
                    'body' => $reply->body,
                    'is_official' => $reply->is_official,
                    'approval_id' => $reply->approval_id,
                    'created_at' => $reply->created_at?->toIso8601String(),
                    'read_at' => $reply->read_at?->toIso8601String(),
                ])->values()->all(),
            ];
        })->values()->all();
    }
}
