<?php

namespace App\Models;

use App\Enums\AttachmentCategory;
use App\Enums\AttachmentKind;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attachment extends Model
{
    use HasFactory;

    protected $fillable = [
        'meeting_id',
        'uploaded_by',
        'kind',
        'category',
        'disk',
        'path',
        'url',
        'original_name',
        'mime_type',
        'size',
        'checksum',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'kind' => AttachmentKind::class,
            'category' => AttachmentCategory::class,
            'metadata' => 'array',
        ];
    }

    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
