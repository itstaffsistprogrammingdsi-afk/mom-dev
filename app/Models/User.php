<?php

namespace App\Models;

use App\Enums\Permission;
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
        'role_id',
        'division_id',
        'branch_id',
        'tracko_user_id',
        'tracko_linked_at',
        'name',
        'email',
        'google_id',
        'keycloak_id',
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

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            $roleIdDirty = $user->isDirty('role_id');
            $roleDirty = $user->isDirty('role');

            if ($roleIdDirty && $user->role_id !== null) {
                $role = Role::query()->find($user->role_id);

                if ($role !== null) {
                    $user->role = $role->base_role;
                }
            } elseif ($roleDirty && $user->role !== null) {
                $user->role_id = Role::forBase($user->role)->id;
            } elseif ($user->role_id === null) {
                $user->role = $user->role ?? UserRole::Member;
                $user->role_id = Role::forBase($user->role)->id;
            }

            if ($user->role === UserRole::SuperAdmin) {
                $user->branch_id = null;
                $user->division_id = null;

                return;
            }

            if ($user->division_id) {
                $branchId = Division::query()->whereKey($user->division_id)->value('branch_id');

                if ($branchId !== null) {
                    $user->branch_id = $branchId;
                }
            }
        });
    }

    public function roleModel(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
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

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, [UserRole::SuperAdmin, UserRole::Admin], true);
    }

    public function isEligibleApprover(): bool
    {
        if (in_array($this->role, [
            UserRole::SuperAdmin,
            UserRole::Admin,
            UserRole::KepalaCabang,
            UserRole::Manager,
            UserRole::Spv,
        ], true)) {
            return true;
        }

        $title = mb_strtolower(trim((string) $this->job_title));

        if ($title === '') {
            return false;
        }

        return (bool) preg_match(
            '/(?<![a-z])(spv|supervisor|manager|kepala|direktur|direksi|owner|chief|head|lead|koordinator|coordinator|gm)(?![a-z])/u',
            $title,
        );
    }

    public function isManager(): bool
    {
        return $this->role === UserRole::Manager;
    }

    public function isKepalaCabang(): bool
    {
        return $this->role === UserRole::KepalaCabang;
    }

    public function isSpv(): bool
    {
        return $this->role === UserRole::Spv;
    }

    /**
     * Cakupan cabang untuk Kepala Cabang. Admin/Super Admin tidak dibatasi.
     */
    public function managesBranch(?int $branchId = null): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        if (! $this->isKepalaCabang() || $this->branch_id === null) {
            return false;
        }

        return $branchId === null || (int) $branchId === (int) $this->branch_id;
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

        if ($target->isAdmin()) {
            return true;
        }

        if (! $this->hasPermission(Permission::TasksAssignAll->value)
            && ! $this->hasPermission(Permission::TasksAssignDivision->value)) {
            return false;
        }

        if ($this->isKepalaCabang()) {
            return $this->branch_id !== null
                && (int) $target->branch_id === (int) $this->branch_id;
        }

        if ($this->isSpv()) {
            return $this->division_id !== null
                && (int) $target->division_id === (int) $this->division_id;
        }

        if (! $this->isManager()) {
            return true;
        }

        return $this->managesDivision($target->division_id)
            || $target->headedDivisions()->whereIn('id', $this->managedDivisionIds())->exists();
    }

    public function hasPermission(string $permission): bool
    {
        if (in_array($permission, Permission::baselineValues(), true)) {
            return true;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        $role = $this->role_id !== null
            ? $this->roleModel
            : Role::forBase($this->role);

        return $role?->hasPermission($permission) ?? false;
    }

    /**
     * @return array<int, string>
     */
    public function permissionList(): array
    {
        return array_values(array_filter(
            Permission::values(),
            fn (string $permission) => $this->hasPermission($permission),
        ));
    }

    public function canWriteMinutes(): bool
    {
        return $this->hasPermission(Permission::MeetingsCreate->value);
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
