<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingApproval extends Model
{
    protected $hidden = [
        'signature_path',
    ];

    protected $fillable = [
        'meeting_id',
        'user_id',
        'name',
        'stage',
        'status',
        'reason',
        'responded_at',
        'signature_path',
        'signature_original_name',
        'signed_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'stage' => 'integer',
            'status' => ApprovalStatus::class,
            'responded_at' => 'datetime',
            'signed_at' => 'datetime',
        ];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
