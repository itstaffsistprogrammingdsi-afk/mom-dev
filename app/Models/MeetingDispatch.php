<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MeetingDispatch extends Model
{
    protected $fillable = [
        'meeting_id',
        'parent_id',
        'batch_id',
        'kind',
        'sender_id',
        'sender_name',
        'recipient_id',
        'recipient_name',
        'branch_id',
        'subject',
        'body',
        'approval_id',
        'is_official',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'is_official' => 'boolean',
            'read_at' => 'datetime',
        ];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(MeetingApproval::class, 'approval_id');
    }
}
