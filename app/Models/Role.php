<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'base_role',
        'permissions',
        'is_system',
    ];

    /** @var array<string, self> */
    private static array $baseCache = [];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'is_system' => 'boolean',
        ];
    }

    /**
     * Keep legacy or manually edited rows usable when base_role is missing
     * or no longer matches the UserRole enum.
     */
    protected function baseRole(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                if ($value instanceof UserRole) {
                    return $value;
                }

                return UserRole::tryFrom(trim((string) $value))
                    ?? UserRole::tryFrom((string) ($this->attributes['slug'] ?? ''))
                    ?? UserRole::Member;
            },
            set: function ($value) {
                $normalized = $value instanceof UserRole ? $value->value : trim((string) $value);

                return UserRole::tryFrom($normalized)?->value ?? UserRole::Member->value;
            },
        );
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::flushBaseCache());
        static::deleted(fn () => self::flushBaseCache());
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions ?? [], true);
    }

    public static function forBase(UserRole $base): self
    {
        if (isset(self::$baseCache[$base->value])) {
            return self::$baseCache[$base->value];
        }

        $role = self::query()->firstOrCreate(
            ['slug' => $base->value],
            [
                'name' => $base->label(),
                'description' => $base->description(),
                'base_role' => $base,
                'permissions' => self::defaultPermissions($base),
                'is_system' => true,
            ],
        );

        return self::$baseCache[$base->value] = $role;
    }

    /**
     * @return array<int, string>
     */
    public static function defaultPermissions(UserRole $base): array
    {
        $viewOnly = [
            Permission::MeetingsView,
            Permission::TasksUpdateOwn,
            Permission::QuickNotesCreate,
            Permission::NotificationsReceive,
        ];

        $writer = array_merge($viewOnly, [
            Permission::MeetingsCreate,
            Permission::MeetingsFinalize,
            Permission::MeetingsShare,
            Permission::MeetingsAi,
            Permission::MeetingsPushTracko,
            Permission::ActionItemsManage,
            Permission::TasksAssignDivision,
        ]);

        $manager = array_merge($writer, [
            Permission::MeetingsUpdateManaged,
            Permission::MeetingsChangeConfidentiality,
            Permission::TasksAssignAll,
        ]);

        return match ($base) {
            UserRole::SuperAdmin => Permission::values(),
            UserRole::Admin => array_values(array_diff(
                Permission::values(),
                [Permission::AdminRoles->value],
            )),
            UserRole::KepalaCabang, UserRole::Manager => self::permissionValues($manager),
            UserRole::Spv, UserRole::Notulis => self::permissionValues($writer),
            UserRole::Member, UserRole::Reader => self::permissionValues($viewOnly),
        };
    }

    public static function flushBaseCache(): void
    {
        self::$baseCache = [];
    }

    /**
     * @param  array<int, Permission>  $permissions
     * @return array<int, string>
     */
    private static function permissionValues(array $permissions): array
    {
        return array_values(array_unique(array_map(
            fn (Permission $permission) => $permission->value,
            $permissions,
        )));
    }
}
