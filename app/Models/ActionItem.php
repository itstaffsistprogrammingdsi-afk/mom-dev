<?php

namespace App\Models;

use App\Enums\ActionItemPriority;
use App\Enums\ActionItemStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

class ActionItem extends Model
{
    use HasFactory;

    public const MASKED_TITLE = 'Tugas terenkripsi';

    protected $appends = [
        'is_overdue',
        'is_owned',
        'response_time_hours',
        'overdue_hours',
        'is_response_overdue',
        'response_overdue_hours',
        'can_view_content',
    ];

    protected $hidden = [
        'encrypted_payload',
    ];

    protected $fillable = [
        'meeting_id',
        'created_by',
        'is_encrypted',
        'encrypted_payload',
        'title',
        'description',
        'pic_id',
        'pic_name',
        'division_id',
        'due_date',
        'response_hours',
        'response_due_at',
        'status',
        'priority',
        'notes',
        'source',
        'ai_confirmed',
        'completed_at',
        'first_responded_at',
        'status_changed_by',
        'status_changed_at',
        'reminder_h3_sent_at',
        'reminder_h1_sent_at',
        'overdue_notified_at',
        'sort_order',
        'tracko_card_id',
        'tracko_board_id',
        'tracko_campaign_id',
        'tracko_workspace_id',
        'tracko_board_name',
        'tracko_card_url',
        'tracko_pushed_at',
        'tracko_pushed_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => ActionItemStatus::class,
            'priority' => ActionItemPriority::class,
            'is_encrypted' => 'boolean',
            'due_date' => 'date',
            'response_hours' => 'integer',
            'response_due_at' => 'datetime',
            'ai_confirmed' => 'boolean',
            'completed_at' => 'datetime',
            'first_responded_at' => 'datetime',
            'status_changed_at' => 'datetime',
            'reminder_h3_sent_at' => 'datetime',
            'reminder_h1_sent_at' => 'datetime',
            'overdue_notified_at' => 'datetime',
            'tracko_pushed_at' => 'datetime',
        ];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusChangedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_changed_by');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(ActionItemFeedback::class);
    }

    /** @var array{title:?string,description:?string,notes:?string}|null */
    private ?array $decryptedContent = null;

    public function isContentVisibleTo(?User $user = null): bool
    {
        if (! $this->is_encrypted) {
            return true;
        }

        $user ??= auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return $user->isAdmin()
            || ($this->pic_id !== null && (int) $this->pic_id === (int) $user->id)
            || ($this->created_by !== null && (int) $this->created_by === (int) $user->id);
    }

    /**
     * @return array{title:?string,description:?string,notes:?string}
     */
    public function decryptedContent(): array
    {
        if ($this->decryptedContent !== null) {
            return $this->decryptedContent;
        }

        if (! $this->is_encrypted || blank($this->attributes['encrypted_payload'] ?? null)) {
            return $this->decryptedContent = [
                'title' => $this->attributes['title'] ?? null,
                'description' => $this->attributes['description'] ?? null,
                'notes' => $this->attributes['notes'] ?? null,
            ];
        }

        try {
            $payload = json_decode(
                Crypt::decryptString((string) $this->attributes['encrypted_payload']),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (\Throwable) {
            $payload = [];
        }

        return $this->decryptedContent = [
            'title' => $payload['title'] ?? null,
            'description' => $payload['description'] ?? null,
            'notes' => $payload['notes'] ?? null,
        ];
    }

    public function titleFor(?User $user = null): string
    {
        if (! $this->is_encrypted) {
            return (string) ($this->attributes['title'] ?? '');
        }

        return $this->isContentVisibleTo($user)
            ? (string) ($this->decryptedContent()['title'] ?? '')
            : self::MASKED_TITLE;
    }

    public function descriptionFor(?User $user = null): ?string
    {
        if (! $this->is_encrypted) {
            return $this->attributes['description'] ?? null;
        }

        return $this->isContentVisibleTo($user) ? ($this->decryptedContent()['description'] ?? null) : null;
    }

    public function notesFor(?User $user = null): ?string
    {
        if (! $this->is_encrypted) {
            return $this->attributes['notes'] ?? null;
        }

        return $this->isContentVisibleTo($user) ? ($this->decryptedContent()['notes'] ?? null) : null;
    }

    public function applyEncryption(string $title, ?string $description, ?string $notes, ?int $createdBy = null): void
    {
        $this->attributes['title'] = null;
        $this->attributes['description'] = null;
        $this->attributes['notes'] = null;
        $this->attributes['is_encrypted'] = true;
        $this->attributes['encrypted_payload'] = Crypt::encryptString(json_encode([
            'title' => $title,
            'description' => $description,
            'notes' => $notes,
        ], JSON_THROW_ON_ERROR));

        if ($this->created_by === null && $createdBy !== null) {
            $this->attributes['created_by'] = $createdBy;
        }

        $this->decryptedContent = null;
    }

    public function removeEncryption(): void
    {
        if (! $this->is_encrypted) {
            return;
        }

        $content = $this->decryptedContent();

        $this->attributes['title'] = $content['title'] ?? self::MASKED_TITLE;
        $this->attributes['description'] = $content['description'] ?? null;
        $this->attributes['notes'] = $content['notes'] ?? null;
        $this->attributes['is_encrypted'] = false;
        $this->attributes['encrypted_payload'] = null;
        $this->decryptedContent = null;
    }

    protected function title(): Attribute
    {
        return Attribute::get(function ($value) {
            if (! $this->is_encrypted) {
                return $value;
            }

            return $this->isContentVisibleTo()
                ? ($this->decryptedContent()['title'] ?? null)
                : self::MASKED_TITLE;
        });
    }

    protected function description(): Attribute
    {
        return Attribute::get(function ($value) {
            if (! $this->is_encrypted) {
                return $value;
            }

            return $this->isContentVisibleTo() ? ($this->decryptedContent()['description'] ?? null) : null;
        });
    }

    protected function notes(): Attribute
    {
        return Attribute::get(function ($value) {
            if (! $this->is_encrypted) {
                return $value;
            }

            return $this->isContentVisibleTo() ? ($this->decryptedContent()['notes'] ?? null) : null;
        });
    }

    protected function canViewContent(): Attribute
    {
        return Attribute::get(fn () => $this->isContentVisibleTo());
    }

    protected function isOverdue(): Attribute
    {
        return Attribute::get(fn () => $this->due_date
            && $this->due_date->lt(today())
            && ! in_array($this->status, [ActionItemStatus::Done, ActionItemStatus::Cancelled], true));
    }

    protected function isOwned(): Attribute
    {
        return Attribute::get(fn () => $this->pic_id !== null || $this->division_id !== null);
    }

    protected function responseTimeHours(): Attribute
    {
        return Attribute::get(function () {
            if (! $this->first_responded_at || ! $this->created_at) {
                return null;
            }

            return round(max(0, $this->created_at->diffInMinutes($this->first_responded_at)) / 60, 1);
        });
    }

    protected function overdueHours(): Attribute
    {
        return Attribute::get(function () {
            if (! $this->due_date || in_array($this->status, [ActionItemStatus::Done, ActionItemStatus::Cancelled], true)) {
                return null;
            }

            $due = $this->due_date->copy()->endOfDay();

            if ($due->isFuture()) {
                return null;
            }

            return round($due->diffInMinutes(now()) / 60, 1);
        });
    }

    protected function isResponseOverdue(): Attribute
    {
        return Attribute::get(fn () => $this->response_due_at !== null
            && $this->first_responded_at === null
            && ! in_array($this->status, [ActionItemStatus::Done, ActionItemStatus::Cancelled], true)
            && $this->response_due_at->isPast());
    }

    protected function responseOverdueHours(): Attribute
    {
        return Attribute::get(function () {
            if (! $this->is_response_overdue || ! $this->response_due_at) {
                return null;
            }

            return round($this->response_due_at->diffInMinutes(now()) / 60, 1);
        });
    }

    protected static function booted(): void
    {
        static::creating(function (ActionItem $actionItem) {
            if ($actionItem->created_by === null && auth()->id() !== null) {
                $actionItem->created_by = auth()->id();
            }

            if ($actionItem->status_changed_at === null && auth()->id() !== null) {
                $actionItem->status_changed_by = auth()->id();
                $actionItem->status_changed_at = $actionItem->freshTimestamp();
            }
        });

        static::updating(function (ActionItem $actionItem) {
            if ($actionItem->isDirty('status')) {
                $actionItem->status_changed_by = auth()->id();
                $actionItem->status_changed_at = $actionItem->freshTimestamp();
            }
        });

        static::deleting(function (ActionItem $actionItem) {
            $paths = $actionItem->feedback()
                ->whereNotNull('photo_path')
                ->pluck('photo_path')
                ->all();

            if ($paths !== []) {
                Storage::disk('public')->delete($paths);
                Storage::disk('local')->delete($paths);
            }
        });
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', [
            ActionItemStatus::Done->value,
            ActionItemStatus::Cancelled->value,
        ]);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereHas('meeting', fn (Builder $meeting) => $meeting->visibleTo($user));
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status))
            ->when($filters['priority'] ?? null, fn (Builder $q, $priority) => $q->where('priority', $priority))
            ->when($filters['pic'] ?? null, fn (Builder $q, $pic) => $q->where('pic_id', $pic))
            ->when($filters['division'] ?? null, fn (Builder $q, $division) => $q->where('division_id', $division))
            ->when($filters['overdue'] ?? null, fn (Builder $q) => $q->whereDate('due_date', '<', now())
                ->whereNotIn('status', [ActionItemStatus::Done->value, ActionItemStatus::Cancelled->value]))
            ->when(array_key_exists('owner', $filters) && $filters['owner'] !== null && $filters['owner'] !== '', function (Builder $q) use ($filters) {
                if ((string) $filters['owner'] === '1') {
                    $q->where(fn (Builder $sub) => $sub->whereNotNull('pic_id')->orWhereNotNull('division_id'));
                } else {
                    $q->whereNull('pic_id')->whereNull('division_id');
                }
            })
            ->when($filters['search'] ?? null, fn (Builder $q, $search) => $q
                ->where('is_encrypted', false)
                ->whereLike('title', "%{$search}%", caseSensitive: false));
    }
}
