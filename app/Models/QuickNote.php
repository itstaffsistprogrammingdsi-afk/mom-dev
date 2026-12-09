<?php

namespace App\Models;

use App\Enums\Confidentiality;
use App\Enums\Permission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class QuickNote extends Model
{
    use HasFactory;

    protected $appends = [
        'photo_url',
    ];

    protected $hidden = [
        'photos',
    ];

    protected $fillable = [
        'user_id',
        'division_id',
        'confidentiality',
        'title',
        'content',
        'content_text',
        'photo_path',
        'photo_original_name',
        'photos',
    ];

    protected function casts(): array
    {
        return [
            'confidentiality' => Confidentiality::class,
            'content' => 'array',
            'photos' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function mentions(): HasMany
    {
        return $this->hasMany(QuickNoteMention::class);
    }

    protected function photoUrl(): Attribute
    {
        return Attribute::get(
            fn () => $this->photo_path ? route('quick-notes.photo', $this->id) : null
        );
    }

    protected static function booted(): void
    {
        static::deleted(function (QuickNote $quickNote) {
            $paths = collect($quickNote->photos ?? [])
                ->pluck('path')
                ->push($quickNote->photo_path)
                ->filter()
                ->unique()
                ->values()
                ->all();

            if ($paths !== []) {
                Storage::disk('local')->delete($paths);
                Storage::disk('public')->delete($paths);
            }
        });
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->hasPermission(Permission::QuickNotesManageAll->value)) {
            return $query->where(function (Builder $query) use ($user) {
                $query->where('confidentiality', '!=', Confidentiality::Secret->value)
                    ->orWhere('user_id', $user->id)
                    ->orWhereHas('mentions', fn (Builder $mention) => $mention->where('user_id', $user->id));
            });
        }

        return $query->where(function (Builder $query) use ($user) {
            $query->where('confidentiality', Confidentiality::Open->value)
                ->orWhere('user_id', $user->id)
                ->orWhereHas('mentions', fn (Builder $mention) => $mention->where('user_id', $user->id))
                ->orWhere(function (Builder $division) use ($user) {
                    $division->where('confidentiality', Confidentiality::Division->value)
                        ->whereNotNull('division_id')
                        ->where('division_id', $user->division_id);
                });
        });
    }
}
