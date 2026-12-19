<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiSummaryRevision extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'ai_summary_id',
        'version',
        'content',
        'source',
        'edited_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AiSummaryRevision $revision) {
            $revision->created_at ??= now();
        });
    }

    public function summary(): BelongsTo
    {
        return $this->belongsTo(AiSummary::class, 'ai_summary_id');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }
}
