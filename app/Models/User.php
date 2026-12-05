<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'division_id',
        'tracko_user_id',
        'tracko_linked_at',
        'name',
        'email',
        'google_id',
        'avatar',
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
        'role',
        'job_title',
        'is_active',
        'notification_preferences',
        'locale',
        'appearance',
        'timezone',
        'email_verified_at',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'notification_preferences' => 'array',
            'last_login_at' => 'datetime',
            'tracko_linked_at' => 'datetime',
        ];
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function headedDivisions(): HasMany
    {
        return $this->hasMany(Division::class, 'head_id');
    }

    public function meetingsCreated(): HasMany
    {
        return $this->hasMany(Meeting::class, 'created_by');
    }

    public function actionItems(): HasMany
    {
        return $this->hasMany(ActionItem::class, 'pic_id');
    }

    public function quickNotes(): HasMany
    {
        return $this->hasMany(QuickNote::class, 'user_id');
    }

    public function quickNoteMentions(): HasMany
    {
        return $this->hasMany(QuickNoteMention::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, [UserRole::SuperAdmin, UserRole::Admin], true);
    }

    public function isManager(): bool
    {
        return $this->role === UserRole::Manager;
    }

    /**
     * Divisi yang berada dalam kendali manajer: divisi tempat ia bernaung
     * dan divisi yang ia kepalai.
     *
     * @return array<int, int>
     */
    public function managedDivisionIds(): array
    {
        if (! $this->isManager()) {
            return [];
        }

        return $this->headedDivisions()
            ->pluck('id')
            ->push($this->division_id)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function managesDivision(?int $divisionId = null): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        if (! $this->isManager()) {
            return false;
        }

        $managed = $this->managedDivisionIds();

        return $divisionId === null ? $managed !== [] : in_array($divisionId, $managed, true);
    }

    /**
     * Super Admin dan Admin dapat memberi tugas ke siapa pun. Manajer hanya
     * dapat memberi tugas ke anggota divisi yang ia kelola (atau dirinya
     * sendiri), sejalan dengan scope Tracko.
     */
    public function canAssignTaskTo(User $target): bool
    {
        if ($this->isAdmin() || $this->is($target)) {
            return true;
        }

        if (! $this->isManager()) {
            return true;
        }

        if ($target->isSuperAdmin()) {
            return true;
        }

        return $this->managesDivision($target->division_id)
            || $target->headedDivisions()->whereIn('id', $this->managedDivisionIds())->exists();
    }

    public function canWriteMinutes(): bool
    {
        return in_array($this->role, [
            UserRole::SuperAdmin,
            UserRole::Admin,
            UserRole::Manager,
            UserRole::Notulis,
        ], true);
    }

    public function wantsEmailNotifications(?string $category = null): bool
    {
        if (($this->notification_preferences['email'] ?? true) === false) {
            return false;
        }

        return $category === null || $this->wantsNotificationCategory($category);
    }

    public function wantsInAppNotifications(?string $category = null): bool
    {
        if (($this->notification_preferences['in_app'] ?? true) === false) {
            return false;
        }

        return $category === null || $this->wantsNotificationCategory($category);
    }

    public function wantsNotificationCategory(string $category): bool
    {
        return (bool) ($this->notification_preferences['categories'][$category] ?? true);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return filled($this->two_factor_secret) && $this->two_factor_confirmed_at !== null;
    }
}
