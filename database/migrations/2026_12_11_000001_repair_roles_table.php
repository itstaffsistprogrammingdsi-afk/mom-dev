<?php

use App\Enums\UserRole;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }

        if (! Schema::hasColumn('roles', 'base_role')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->string('base_role', 32)->nullable();
            });
        }

        if (! Schema::hasColumn('roles', 'is_system')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->boolean('is_system')->default(false);
            });
        }

        if (! Schema::hasColumn('roles', 'permissions')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->json('permissions')->nullable();
            });
        }

        $validRoles = array_map(fn (UserRole $role) => $role->value, UserRole::cases());

        DB::table('roles')->orderBy('id')->get()->each(function (object $role) use ($validRoles) {
            $updates = [];

            $baseRole = $role->base_role ?? null;
            $enum = $baseRole instanceof UserRole
                ? $baseRole
                : UserRole::tryFrom(trim((string) $baseRole));

            if ($enum === null) {
                $enum = UserRole::tryFrom((string) ($role->slug ?? '')) ?? UserRole::Member;
                $updates['base_role'] = $enum->value;
            }

            $isSystem = in_array((string) ($role->slug ?? ''), $validRoles, true);

            if (($role->is_system ?? null) === null || (bool) $role->is_system !== $isSystem) {
                $updates['is_system'] = $isSystem;
            }

            $permissions = $role->permissions ?? null;
            $decoded = is_string($permissions) ? json_decode($permissions, true) : $permissions;

            if (! is_array($decoded) || ($isSystem && $decoded === [])) {
                $updates['permissions'] = json_encode(
                    $isSystem ? Role::defaultPermissions($enum) : [],
                    JSON_THROW_ON_ERROR,
                );
            }

            foreach (['name', 'slug', 'description'] as $field) {
                $value = $role->{$field} ?? null;

                if (is_string($value) && ! mb_check_encoding($value, 'UTF-8')) {
                    $updates[$field] = mb_scrub($value, 'UTF-8');
                }
            }

            if ($updates !== []) {
                DB::table('roles')->where('id', $role->id)->update($updates);
            }
        });
    }

    public function down(): void
    {
        // Data and schema repair only; keep the columns for the running app.
    }
};
