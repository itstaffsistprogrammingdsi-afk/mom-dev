<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RoleSchemaRepairTest extends TestCase
{
    use RefreshDatabase;

    public function test_repair_migration_restores_missing_columns_and_data(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn(['base_role', 'is_system', 'permissions']);
        });

        DB::table('roles')->insert([
            'name' => 'Peran Rusak',
            'slug' => 'peran-rusak',
            'description' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_11_000001_repair_roles_table.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('roles', 'base_role'));
        $this->assertTrue(Schema::hasColumn('roles', 'is_system'));
        $this->assertTrue(Schema::hasColumn('roles', 'permissions'));

        $role = DB::table('roles')->where('slug', 'peran-rusak')->first();

        $this->assertSame(UserRole::Member->value, $role->base_role);
        $this->assertFalse((bool) $role->is_system);
        $this->assertSame([], json_decode($role->permissions, true));

        $superAdmin = DB::table('roles')->where('slug', UserRole::SuperAdmin->value)->first();

        $this->assertSame(UserRole::SuperAdmin->value, $superAdmin->base_role);
        $this->assertTrue((bool) $superAdmin->is_system);
        $this->assertNotEmpty(json_decode($superAdmin->permissions, true));
    }
}
