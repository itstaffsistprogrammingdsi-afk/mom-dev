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
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->text('description')->nullable();
            $table->string('base_role', 32);
            $table->json('permissions');
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->index('base_role');
            $table->index('is_system');
        });

        $now = now();

        DB::table('roles')->insert(
            collect(UserRole::cases())
                ->map(fn (UserRole $role) => [
                    'name' => $role->label(),
                    'slug' => $role->value,
                    'description' => $role->description(),
                    'base_role' => $role->value,
                    'permissions' => json_encode(
                        Role::defaultPermissions($role),
                        JSON_THROW_ON_ERROR,
                    ),
                    'is_system' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
                ->all(),
        );

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')
                ->nullable()
                ->after('id')
                ->constrained('roles')
                ->restrictOnDelete();
        });

        DB::statement('update users set role_id = roles.id from roles where roles.slug = users.role');
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
        });

        Schema::dropIfExists('roles');
    }
};
