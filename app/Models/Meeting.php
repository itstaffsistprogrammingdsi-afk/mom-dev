<?php

namespace App\Models;

use App\Enums\Confidentiality;
use App\Enums\DocumentPriority;
use App\Enums\DocumentType;
use App\Enums\MeetingStatus;
use App\Enums\MeetingType;
use App\Enums\TrackoSyncStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Laravel\Scout\Searchable;

class Meeting extends Model
{
    use HasFactory, Searchable, SoftDeletes;

    protected $hidden = [
        'search_vector',
        'create_idempotency_key',
        'tracko_card_payload',
        'e2e_wrapped_key',
        'e2e_kdf_salt',
        'e2e_kdf_iterations',
        'e2e_version',
        'share_password_hash',
    ];

    protected $fillable = [
        'title',
        'nomor_notulensi',
        'document_type',
        'editor_mode',
        'meeting_type',
        'meeting_template_id',
        'division_id',
        'location_id',
        'created_by',
        'create_idempotency_key',
        'notetaker_name',
        'notetaker_id',
        'approver_name',
        'scheduled_at',
        'started_at',
        'ended_at',
        'location',
        'meeting_link',
        'agenda',
        'content',
        'content_text',
        'is_e2e_encrypted',
        'e2e_wrapped_key',
        'e2e_kdf_salt',
        'e2e_kdf_iterations',
        'e2e_version',
        'content_updated_at',
        'status',
        'version',
        'content_revision',
        'confidentiality',
        'priority',
        'share_password_hash',
        'share_password_set_at',
        'share_password_set_by',
        'finalized_at',
        'approved_by',
        'approver_id',
        'tracko_card_id',
        'tracko_board_id',
        'tracko_campaign_id',
        'tracko_workspace_id',
        'tracko_board_name',
        'tracko_card_url',
        'tracko_card_payload',
        'tracko_pushed_at',
        'tracko_pushed_by',
        'tracko_sync_status',
        'tracko_sync_error',
        'tracko_synced_at',
        'tracko_attachments_total',
        'tracko_attachments_synced',
        'tracko_tasks_total',
        'tracko_tasks_created',
    ];

    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'meeting_type' => MeetingType::class,
            'status' => MeetingStatus::class,
            'confidentiality' => Confidentiality::class,
            'priority' => DocumentPriority::class,
            'content' => 'array',
            'is_e2e_encrypted' => 'boolean',
            'e2e_kdf_iterations' => 'integer',
            'e2e_version' => 'integer',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'content_updated_at' => 'datetime',
            'share_password_set_at' => 'datetime',
            'finalized_at' => 'datetime',
            'tracko_card_payload' => 'array',
            'tracko_pushed_at' => 'datetime',
            'tracko_synced_at' => 'datetime',
            'tracko_sync_status' => TrackoSyncStatus::class,
            'tracko_attachments_total' => 'integer',
            'tracko_attachments_synced' => 'integer',
            'tracko_tasks_total' => 'integer',
            'tracko_tasks_created' => 'integer',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MeetingTemplate::class, 'meeting_template_id')->withTrashed();
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function businessLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function notetaker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'notetaker_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(MeetingParticipant::class);
    }

    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'meeting_admins')->withTimestamps();
    }

    public function shareInvites(): HasMany
    {
        return $this->hasMany(MeetingShareInvite::class);
    }

    public function editRequests(): HasMany
    {
        return $this->hasMany(MeetingEditRequest::class);
    }

    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class);
    }

    public function decisions(): HasMany
    {
        return $this->hasMany(Decision::class);
    }

    public function actionItems(): HasMany
    {
        return $this->hasMany(ActionItem::class);
    }

    public function summaries(): HasMany
    {
        return $this->hasMany(AiSummary::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function trackoAttachments(): HasMany
    {
        return $this->hasMany(MeetingTrackoAttachment::class);
    }

    public function trackoTasks(): HasMany
    {
        return $this->hasMany(MeetingTrackoTask::class);
    }

    public function trackoPushedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tracko_pushed_by');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(MeetingVersion::class)->orderByDesc('version');
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(MeetingSignature::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(MeetingApproval::class);
    }

    public function timelineEvents(): HasMany
    {
        return $this->hasMany(MeetingTimelineEvent::class);
    }

    public function memberExclusions(): HasMany
    {
        return $this->hasMany(MeetingMemberExclusion::class);
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(MeetingDispatch::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(MeetingComment::class);
    }

    public function presences(): HasMany
    {
        return $this->hasMany(MeetingPresence::class);
    }

    public function isFinal(): bool
    {
        return $this->status === MeetingStatus::Final;
    }

    public function isLocked(): bool
    {
        return $this->status === MeetingStatus::Locked;
    }

    public function isE2eEncrypted(): bool
    {
        return (bool) $this->is_e2e_encrypted;
    }

    /**
     * @return array{wrapped_key: string, kdf_salt: string, kdf_iterations: int, version: int}|null
     */
    public function e2eEncryptionPayload(): ?array
    {
        if (! $this->isE2eEncrypted() || blank($this->e2e_wrapped_key)) {
            return null;
        }

        return [
            'wrapped_key' => (string) $this->e2e_wrapped_key,
            'kdf_salt' => (string) $this->e2e_kdf_salt,
            'kdf_iterations' => (int) $this->e2e_kdf_iterations,
            'version' => (int) $this->e2e_version,
        ];
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->isAdmin()) {
            return $query->where(function (Builder $query) use ($user) {
                $query->where($query->qualifyColumn('confidentiality'), '!=', Confidentiality::Secret->value)
                    ->orWhere($query->qualifyColumn('created_by'), $user->id)
                    ->orWhere($query->qualifyColumn('approver_id'), $user->id)
                    ->orWhereHas('participants', fn (Builder $q) => $q->where('user_id', $user->id))
                    ->orWhereHas('admins', fn (Builder $q) => $q->where('user_id', $user->id))
                    ->orWhereHas('approvals', fn (Builder $q) => $q->where('user_id', $user->id))
                    ->orWhereExists(fn ($sub) => $sub->selectRaw('1')
                        ->from('meeting_access')
                        ->whereColumn('meeting_access.meeting_id', $query->qualifyColumn('id'))
                        ->where('meeting_access.user_id', $user->id));
            });
        }

        return $query->where(function (Builder $query) use ($user) {
            $query->where($query->qualifyColumn('confidentiality'), Confidentiality::Open->value)
                ->orWhere($query->qualifyColumn('created_by'), $user->id)
                ->orWhere($query->qualifyColumn('approver_id'), $user->id)
                ->orWhereHas('participants', fn (Builder $q) => $q->where('user_id', $user->id))
                ->orWhereHas('admins', fn (Builder $q) => $q->where('user_id', $user->id))
                ->orWhereHas('approvals', fn (Builder $q) => $q->where('user_id', $user->id))
                ->orWhereExists(fn ($sub) => $sub->selectRaw('1')
                    ->from('meeting_access')
                    ->whereColumn('meeting_access.meeting_id', $query->qualifyColumn('id'))
                    ->where('meeting_access.user_id', $user->id))
                ->orWhere(function (Builder $q) use ($user) {
                    $q->where($q->qualifyColumn('confidentiality'), '!=', Confidentiality::Secret->value)
                        ->whereHas('actionItems', fn (Builder $item) => $item->where('pic_id', $user->id));
                });

            if ($user->isManager()) {
                $divisionIds = $user->managedDivisionIds();

                if ($divisionIds !== []) {
                    $query->orWhere(function (Builder $q) use ($divisionIds) {
                        $q->where($q->qualifyColumn('confidentiality'), '!=', Confidentiality::Secret->value)
                            ->where(function (Builder $scope) use ($divisionIds) {
                                $scope->whereIn($scope->qualifyColumn('division_id'), $divisionIds)
                                    ->orWhereHas('tags', fn (Builder $tag) => $tag
                                        ->where('type', 'division')
                                        ->whereIn('target_id', $divisionIds));
                            });
                    });
                }
            }

            if ($user->isKepalaCabang() && $user->branch_id !== null) {
                $query->orWhere(function (Builder $q) use ($user) {
                    $q->whereIn($q->qualifyColumn('confidentiality'), [
                        Confidentiality::Open->value,
                        Confidentiality::Division->value,
                    ])->whereHas('division', fn (Builder $division) => $division->where('branch_id', $user->branch_id));
                });
            }

            if ($user->isSpv() && $user->division_id !== null) {
                $query->orWhere(function (Builder $q) use ($user) {
                    $q->whereIn($q->qualifyColumn('confidentiality'), [
                        Confidentiality::Open->value,
                        Confidentiality::Division->value,
                    ])->where($q->qualifyColumn('division_id'), $user->division_id);
                });
            }
        });
    }

    public function scopeInvolvedTo(Builder $query, User $user): Builder
    {
        return $query
            ->where($query->qualifyColumn('created_by'), '!=', $user->id)
            ->where(function (Builder $query) use ($user) {
                $query->where($query->qualifyColumn('approver_id'), $user->id)
                    ->orWhereHas('participants', fn (Builder $participant) => $participant->where('user_id', $user->id))
                    ->orWhereHas('admins', fn (Builder $admin) => $admin->where('user_id', $user->id))
                    ->orWhereHas('approvals', fn (Builder $approval) => $approval->where('user_id', $user->id))
                    ->orWhereHas('tags', function (Builder $tag) use ($user) {
                        $tag->where(function (Builder $inner) use ($user) {
                            $inner->where('type', 'person')->where('target_id', $user->id);

                            if ($user->division_id) {
                                $inner->orWhere(fn (Builder $division) => $division
                                    ->where('type', 'division')
                                    ->where('target_id', $user->division_id));
                            }
                        });
                    })
                    ->orWhereHas('actionItems', fn (Builder $item) => $item->where('pic_id', $user->id));
            });
    }

    public function scopeSearchText(Builder $query, string $search): Builder
    {
        $search = trim($search);

        if ($search === '') {
            return $query;
        }

        $terms = collect(preg_split('/[^\pL\pN]+/u', $search) ?: [])
            ->filter()
            ->map(fn (string $term) => mb_strtolower($term).':*')
            ->implode(' & ');

        if ($terms === '') {
            return $query;
        }

        return $query->whereRaw("search_vector @@ to_tsquery('simple', ?)", [$terms]);
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] ?? null, function (Builder $query, string $search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->whereLike('title', "%{$search}%", caseSensitive: false)
                        ->orWhereLike('content_text', "%{$search}%", caseSensitive: false);
                });
            })
            ->when($filters['division'] ?? null, fn (Builder $q, $division) => $q->where('division_id', $division))
            ->when($filters['location_id'] ?? null, fn (Builder $q, $location) => $q->where('location_id', $location))
            ->when($filters['topic'] ?? null, fn (Builder $q, $topic) => $q->whereHas(
                'tags',
                fn (Builder $tag) => $tag->where('type', 'topic')->where('target_id', $topic)
            ))
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status))
            ->when($filters['priority'] ?? null, fn (Builder $q, $priority) => $q->where('priority', $priority))
            ->when($filters['type'] ?? null, fn (Builder $q, $type) => $q->where('meeting_type', $type))
            ->when($filters['document_type'] ?? null, fn (Builder $q, $type) => $q->where('document_type', $type))
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->where('scheduled_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->where('scheduled_at', '<', Carbon::parse($to)->addDay()->startOfDay()));
    }

    public function toSearchableArray(): array
    {
        return [
            'title' => $this->title,
            'agenda' => $this->agenda,
            'content_text' => $this->content_text,
        ];
    }

    public static function contentToText(?array $content): string
    {
        if (! $content) {
            return '';
        }

        $parts = [];

        $walk = function (array $node) use (&$walk, &$parts) {
            if (isset($node['text']) && is_string($node['text'])) {
                $parts[] = $node['text'];
            }

            foreach ($node['content'] ?? [] as $child) {
                if (is_array($child)) {
                    $walk($child);
                }
            }
        };

        $walk($content);

        return trim(preg_replace('/\s+/', ' ', implode(' ', $parts)) ?? '');
    }
}
