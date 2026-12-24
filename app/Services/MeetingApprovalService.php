<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Models\Meeting;
use App\Models\MeetingApproval;
use App\Models\User;
use App\Notifications\MeetingApprovalNotification;
use App\Notifications\MeetingSignatureNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class MeetingApprovalService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MeetingTimelineService $timeline,
        private readonly MeetingDocumentMemberResolver $members,
    ) {}

    /**
     * @param  array<int, array{user_id: int|string}>|array<int, int|string>  $approvers
     * @return Collection<int, MeetingApproval>
     */
    public function syncApprovers(
        Meeting $meeting,
        User $actor,
        array $approvers,
        string $mode = 'parallel',
        string $errorKey = 'approvers',
    ): Collection {
        if (! in_array($mode, ['parallel', 'sequential'], true)) {
            throw ValidationException::withMessages([$errorKey => 'Mode approval tidak valid.']);
        }

        $ids = collect($approvers)
            ->map(fn ($item) => is_array($item) ? (int) ($item['user_id'] ?? 0) : (int) $item)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            throw ValidationException::withMessages([$errorKey => 'Pilih minimal satu approver.']);
        }

        if ($ids->count() > 20) {
            throw ValidationException::withMessages([$errorKey => 'Maksimal 20 approver per dokumen.']);
        }

        $result = DB::transaction(function () use ($meeting, $actor, $ids, $mode, $errorKey) {
            $lockedMeeting = Meeting::query()->lockForUpdate()->findOrFail($meeting->id);

            if ($lockedMeeting->isLocked()) {
                throw ValidationException::withMessages([$errorKey => 'Approver tidak dapat diubah pada dokumen yang terkunci.']);
            }

            $existingApprovals = $lockedMeeting->approvals()->get();
            $hasBlocked = $existingApprovals->contains(fn (MeetingApproval $item) => in_array($item->status, [
                ApprovalStatus::Rejected,
                ApprovalStatus::RevisionRequested,
            ], true));
            $alreadyResponded = $existingApprovals->contains(fn (MeetingApproval $item) => $item->responded_at !== null
                || $item->status !== ApprovalStatus::Pending);

            if ($alreadyResponded && ! $hasBlocked) {
                throw ValidationException::withMessages([$errorKey => 'Approval sudah memiliki respons. Approver tidak dapat diatur ulang.']);
            }

            $users = User::query()
                ->whereIn('id', $ids)
                ->where('is_active', true)
                ->get()
                ->keyBy('id');

            if ($users->count() !== $ids->count()) {
                throw ValidationException::withMessages([$errorKey => 'Salah satu approver tidak ditemukan atau tidak aktif.']);
            }

            foreach ($ids as $id) {
                $approver = $users->get($id);

                if ($id === (int) $lockedMeeting->created_by) {
                    throw ValidationException::withMessages([$errorKey => 'Approver harus berbeda dari pembuat dokumen.']);
                }

                if ($id === (int) $actor->id) {
                    throw ValidationException::withMessages([$errorKey => 'Anda tidak dapat menunjuk diri sendiri sebagai approver.']);
                }

                if (! $approver->isEligibleApprover()) {
                    throw ValidationException::withMessages([$errorKey => "Approver {$approver->name} harus berjabatan minimal SPV, Manager, atau Kepala Cabang."]);
                }

                if (! Meeting::query()->visibleTo($approver)->whereKey($lockedMeeting->id)->exists()) {
                    throw ValidationException::withMessages([$errorKey => "Approver {$approver->name} tidak memiliki akses ke dokumen ini."]);
                }
            }

            $lockedMeeting->approvals()->delete();

            $created = collect();

            foreach ($ids as $index => $id) {
                $approver = $users->get($id);

                $created->push($lockedMeeting->approvals()->create([
                    'user_id' => $approver->id,
                    'name' => $approver->name,
                    'stage' => $mode === 'sequential' ? $index + 1 : 1,
                    'status' => ApprovalStatus::Pending,
                    'created_by' => $actor->id,
                ]));
            }

            $lockedMeeting->update([
                'approver_id' => $ids->first(),
                'approver_name' => null,
            ]);

            $this->audit->log(
                'meeting.approvals_configured',
                $lockedMeeting,
                'Mengatur approver dokumen',
                [
                    'mode' => $mode,
                    'approvers' => $ids->all(),
                    'names' => $users->pluck('name', 'id')->all(),
                ],
                $lockedMeeting->id,
            );

            $this->timeline->log(
                $lockedMeeting,
                'approval.configured',
                $actor,
                null,
                'Mengatur '.$ids->count().' approver ('.($mode === 'sequential' ? 'berurutan' : 'paralel').').',
                ['mode' => $mode, 'approver_ids' => $ids->all()],
            );

            return $created;
        });

        return $meeting->approvals()->with('user:id,name')->orderBy('stage')->orderBy('id')->get();
    }

    public function appendApprover(Meeting $meeting, User $approver, User $actor): MeetingApproval
    {
        return DB::transaction(function () use ($meeting, $approver, $actor) {
            $lockedMeeting = Meeting::query()->lockForUpdate()->findOrFail($meeting->id);

            if ($lockedMeeting->isLocked()) {
                throw ValidationException::withMessages(['trigger_approval' => 'Dokumen terkunci sehingga approval tidak dapat dibuat.']);
            }

            $existingApprovals = $lockedMeeting->approvals()
                ->orderBy('stage')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($existingApprovals->contains(fn (MeetingApproval $item) => in_array($item->status, [
                ApprovalStatus::Rejected,
                ApprovalStatus::RevisionRequested,
            ], true))) {
                throw ValidationException::withMessages(['trigger_approval' => 'Alur approval sedang ditolak atau diminta revisi. Atur ulang approver terlebih dahulu.']);
            }

            $existing = $existingApprovals->firstWhere('user_id', $approver->id);

            if ($existing) {
                return $existing->fresh(['user:id,name']);
            }

            if ((int) $approver->id === (int) $lockedMeeting->created_by) {
                throw ValidationException::withMessages(['trigger_approval' => 'Approver harus berbeda dari pembuat dokumen.']);
            }

            if ((int) $approver->id === (int) $actor->id) {
                throw ValidationException::withMessages(['trigger_approval' => 'Anda tidak dapat menunjuk diri sendiri sebagai approver.']);
            }

            if (! $approver->isEligibleApprover()) {
                throw ValidationException::withMessages(['trigger_approval' => 'Approver harus berjabatan minimal SPV, Manager, atau Kepala Cabang.']);
            }

            if (! Meeting::query()->visibleTo($approver)->whereKey($lockedMeeting->id)->exists()) {
                throw ValidationException::withMessages(['trigger_approval' => 'Approver tidak memiliki akses ke dokumen ini.']);
            }

            $stage = ((int) $existingApprovals->max('stage')) + 1;

            $approval = $lockedMeeting->approvals()->create([
                'user_id' => $approver->id,
                'name' => $approver->name,
                'stage' => $stage,
                'status' => ApprovalStatus::Pending,
                'created_by' => $actor->id,
            ]);

            if (! $lockedMeeting->approver_id) {
                $lockedMeeting->update([
                    'approver_id' => $approver->id,
                    'approver_name' => null,
                ]);
            } else {
                $lockedMeeting->update(['approver_name' => null]);
            }

            $this->audit->log(
                'meeting.approvals_configured',
                $lockedMeeting,
                'Menambahkan approver dari alur Direct',
                ['approver_id' => $approver->id, 'name' => $approver->name, 'stage' => $stage],
                $lockedMeeting->id,
            );

            $this->timeline->log(
                $lockedMeeting,
                'approval.configured',
                $actor,
                $approval,
                "Menambahkan {$approver->name} sebagai approver (tahap {$stage}).",
                ['approver_ids' => [$approver->id], 'mode' => 'sequential', 'dispatch_triggered' => true],
            );

            return $approval->fresh(['user:id,name']);
        });
    }

    public function respond(
        Meeting $meeting,
        MeetingApproval $approval,
        User $actor,
        string $statusValue,
        ?string $reason = null,
    ): MeetingApproval {
        $status = ApprovalStatus::tryFrom($statusValue);

        if ($status === null || $status === ApprovalStatus::Pending) {
            throw ValidationException::withMessages(['status' => 'Status approval tidak valid.']);
        }

        $reason = trim((string) ($reason ?? ''));

        if ($reason === '') {
            $reason = null;
        }

        if ($reason !== null && mb_strlen($reason) > 2000) {
            throw ValidationException::withMessages(['reason' => 'Alasan maksimal 2.000 karakter.']);
        }

        if (in_array($status, [ApprovalStatus::Rejected, ApprovalStatus::RevisionRequested], true) && $reason === null) {
            throw ValidationException::withMessages(['reason' => 'Alasan wajib diisi saat menolak atau meminta revisi.']);
        }

        $result = DB::transaction(function () use ($meeting, $approval, $actor, $status, $reason) {
            $lockedMeeting = Meeting::query()->lockForUpdate()->findOrFail($meeting->id);
            $lockedApproval = MeetingApproval::query()
                ->where('meeting_id', $lockedMeeting->id)
                ->lockForUpdate()
                ->findOrFail($approval->id);

            if ((int) $lockedApproval->user_id !== (int) $actor->id) {
                throw new AuthorizationException('Hanya approver yang ditugaskan yang dapat merespons approval ini.');
            }

            if ($lockedMeeting->isLocked()) {
                throw ValidationException::withMessages(['status' => 'Dokumen terkunci sehingga approval tidak dapat diubah.']);
            }

            if ($lockedApproval->status !== ApprovalStatus::Pending) {
                throw ValidationException::withMessages(['status' => 'Approval ini sudah diproses.']);
            }

            $all = MeetingApproval::query()
                ->where('meeting_id', $lockedMeeting->id)
                ->orderBy('stage')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $blocked = $all->contains(fn (MeetingApproval $item) => in_array($item->status, [
                ApprovalStatus::Rejected,
                ApprovalStatus::RevisionRequested,
            ], true));

            if ($blocked) {
                throw ValidationException::withMessages(['status' => 'Alur approval sudah ditolak atau diminta revisi. Atur ulang approver untuk melanjutkan.']);
            }

            $activeStage = $all
                ->where('status', ApprovalStatus::Pending)
                ->min('stage');

            if ((int) $lockedApproval->stage !== (int) $activeStage) {
                throw ValidationException::withMessages(['status' => 'Approver pada tahap sebelumnya belum selesai.']);
            }

            $lockedApproval->update([
                'status' => $status,
                'reason' => $reason,
                'responded_at' => now(),
            ]);

            $label = $status->label();
            $verb = match ($status) {
                ApprovalStatus::Approved => 'menyetujui',
                ApprovalStatus::Rejected => 'menolak',
                ApprovalStatus::RevisionRequested => 'meminta revisi',
                default => 'memperbarui',
            };

            $this->audit->log(
                'meeting.approval_responded',
                $lockedMeeting,
                "Approver {$lockedApproval->name} {$verb} dokumen",
                [
                    'approval_id' => $lockedApproval->id,
                    'user_id' => $lockedApproval->user_id,
                    'status' => $status->value,
                    'reason' => $reason,
                ],
                $lockedMeeting->id,
            );

            $this->timeline->log(
                $lockedMeeting,
                'approval.'.$status->value,
                $actor,
                $lockedApproval,
                "{$lockedApproval->name} {$verb} dokumen ({$label}).".($reason ? " Alasan: {$reason}" : ''),
                [
                    'approval_id' => $lockedApproval->id,
                    'approver_name' => $lockedApproval->name,
                    'status' => $status->value,
                    'status_label' => $label,
                    'reason' => $reason,
                    'stage' => $lockedApproval->stage,
                    'acted_at' => $lockedApproval->responded_at?->toIso8601String(),
                ],
            );

            return $lockedApproval->fresh(['user:id,name']);
        });

        $actorName = $actor->name;
        $actedAt = $result->responded_at?->toIso8601String() ?? now()->toIso8601String();

        $this->members->resolve($meeting, $actor)->each(function (User $member) use ($meeting, $result, $actorName, $status, $reason, $actedAt) {
            $member->notify(new MeetingApprovalNotification($meeting, $result, $actorName, $status, $reason, $actedAt));
        });

        return $result;
    }

    public function saveSignature(Meeting $meeting, MeetingApproval $approval, User $actor, UploadedFile $file): MeetingApproval
    {
        if ((int) $approval->meeting_id !== (int) $meeting->id) {
            abort(404);
        }

        if ((int) $approval->user_id !== (int) $actor->id) {
            throw new AuthorizationException('Hanya approver yang ditugaskan yang dapat menandatangani.');
        }

        if ($meeting->isLocked()) {
            throw ValidationException::withMessages(['signature' => 'Tanda tangan tidak dapat diubah pada dokumen yang terkunci.']);
        }

        if ($approval->status !== ApprovalStatus::Approved) {
            throw ValidationException::withMessages(['signature' => 'Setujui dokumen terlebih dahulu sebelum menandatangani.']);
        }

        $path = $file->store("meeting-signatures/{$meeting->id}", 'local');
        $oldPath = $approval->signature_path;

        $approval->update([
            'signature_path' => $path,
            'signature_original_name' => $file->getClientOriginalName(),
            'signed_at' => now(),
        ]);

        if ($oldPath && $oldPath !== $path) {
            Storage::disk('local')->delete($oldPath);
        }

        $signed = $approval->fresh(['user:id,name']);

        $this->audit->log(
            'meeting.approval_signature_uploaded',
            $approval,
            'Mengunggah tanda tangan approver',
            ['approval_id' => $approval->id, 'role' => 'approver'],
            $meeting->id,
        );

        $this->timeline->log(
            $meeting,
            'signature.signed',
            $actor,
            $approval,
            "{$approval->name} menandatangani dokumen sebagai Pemberi Persetujuan.",
            [
                'role' => 'approver',
                'approval_id' => $approval->id,
                'signer_name' => $approval->name,
                'signed_at' => $signed->signed_at?->toIso8601String(),
                'status' => 'signed',
            ],
        );

        $signedAt = $signed->signed_at?->toIso8601String() ?? now()->toIso8601String();

        $this->members->resolve($meeting, $actor)->each(function (User $member) use ($meeting, $approval, $signedAt) {
            $member->notify(new MeetingSignatureNotification($meeting, $approval->name, 'approver', $signedAt));
        });

        return $signed;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(Meeting $meeting, ?User $viewer = null): array
    {
        $approvals = $meeting->approvals()
            ->with('user:id,name,job_title')
            ->orderBy('stage')
            ->orderBy('id')
            ->get();

        $stages = $approvals->pluck('stage')->unique()->sort()->values();
        $mode = $approvals->isEmpty() ? null : ($stages->count() > 1 ? 'sequential' : 'parallel');

        $pending = $approvals->where('status', ApprovalStatus::Pending);
        $hasRejected = $approvals->contains('status', ApprovalStatus::Rejected);
        $hasRevision = $approvals->contains('status', ApprovalStatus::RevisionRequested);
        $hasApproved = $approvals->contains('status', ApprovalStatus::Approved);

        $overall = match (true) {
            $hasRejected => 'rejected',
            $hasRevision => 'revision_requested',
            $approvals->isNotEmpty() && $pending->isEmpty() => 'approved',
            $hasApproved => 'in_progress',
            $approvals->isNotEmpty() => 'pending',
            default => 'none',
        };

        $blocked = $hasRejected || $hasRevision;
        $activeStage = $blocked ? null : $pending->min('stage');
        $locked = $meeting->isLocked();

        $responded = $approvals->contains(fn (MeetingApproval $item) => $item->responded_at !== null || $item->status !== ApprovalStatus::Pending);
        $canConfigure = $viewer !== null
            && $viewer->can('manageApprovers', $meeting)
            && ! $locked
            && (! $responded || in_array($overall, ['rejected', 'revision_requested'], true));

        return [
            'mode' => $mode,
            'overall_status' => $overall,
            'stage_count' => $stages->count(),
            'configured' => $approvals->isNotEmpty(),
            'can_configure' => $canConfigure,
            'approvers' => $approvals->map(function (MeetingApproval $approval) use ($viewer, $activeStage, $blocked, $locked) {
                $isActiveStage = $approval->status === ApprovalStatus::Pending
                    && ! $blocked
                    && $activeStage !== null
                    && (int) $approval->stage === (int) $activeStage;
                $isOwner = $viewer !== null && (int) $approval->user_id === (int) $viewer->id;

                return [
                    'id' => $approval->id,
                    'user_id' => $approval->user_id,
                    'name' => $approval->name,
                    'job_title' => $approval->user?->job_title,
                    'stage' => $approval->stage,
                    'status' => $approval->status->value,
                    'status_label' => $approval->status->label(),
                    'reason' => $approval->reason,
                    'responded_at' => $approval->responded_at?->toIso8601String(),
                    'signed_at' => $approval->signed_at?->toIso8601String(),
                    'has_signature' => filled($approval->signature_path),
                    'signature_url' => filled($approval->signature_path)
                        ? route('meetings.approvals.signature', ['meeting' => $meeting->id, 'approval' => $approval->id])
                        : null,
                    'is_active_stage' => $isActiveStage,
                    'can_respond' => $isOwner && $isActiveStage && ! $locked,
                    'can_sign' => $isOwner && $approval->status === ApprovalStatus::Approved && ! $locked,
                ];
            })->values()->all(),
        ];
    }
}
