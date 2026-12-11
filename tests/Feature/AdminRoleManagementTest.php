<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminRoleManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_create_custom_role(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);

        $this->actingAs($superAdmin)
            ->post(route('admin.roles.store'), [
                'name' => 'Auditor',
                'description' => 'Membaca dan mengaudit.',
                'base_role' => UserRole::Reader->value,
                'permissions' => [Permission::MeetingsView->value, Permission::AdminAudit->value],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('roles', [
            'name' => 'Auditor',
            'slug' => 'auditor',
            'base_role' => UserRole::Reader->value,
            'is_system' => false,
        ]);
    }

    public function test_custom_role_cannot_use_super_admin_base(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);

        $this->actingAs($superAdmin)
            ->post(route('admin.roles.store'), [
                'name' => 'Super Duplikat',
                'base_role' => UserRole::SuperAdmin->value,
                'permissions' => [Permission::MeetingsView->value],
            ])
            ->assertSessionHasErrors('base_role');
    }

    public function test_admin_cannot_create_role(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->post(route('admin.roles.store'), [
                'name' => 'Role Admin',
                'base_role' => UserRole::Reader->value,
                'permissions' => [Permission::MeetingsView->value],
            ])
            ->assertForbidden();
    }

    public function test_super_admin_can_update_custom_role_permissions(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $role = Role::create([
            'name' => 'Auditor',
            'slug' => 'auditor',
            'base_role' => UserRole::Reader,
            'permissions' => [Permission::MeetingsView->value],
            'is_system' => false,
        ]);

        $this->actingAs($superAdmin)
            ->patch(route('admin.roles.update', $role), [
                'name' => 'Auditor Baru',
                'description' => 'Deskripsi baru',
                'permissions' => [Permission::MeetingsView->value, Permission::AdminAudit->value],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $role->refresh();
        $this->assertSame('Auditor Baru', $role->name);
        $this->assertSame('Deskripsi baru', $role->description);
        $this->assertSame(
            [Permission::MeetingsView->value, Permission::AdminAudit->value],
            $role->permissions,
        );
    }

    public function test_system_role_cannot_be_renamed_or_deleted(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $role = Role::forBase(UserRole::Notulis);

        $this->actingAs($superAdmin)
            ->patch(route('admin.roles.update', $role), [
                'name' => 'Notulis Baru',
                'permissions' => [Permission::MeetingsView->value],
            ])
            ->assertRedirect();

        $this->assertSame('Notulis', $role->refresh()->name);
        $this->assertSame([Permission::MeetingsView->value], $role->permissions);

        $this->actingAs($superAdmin)
            ->delete(route('admin.roles.destroy', $role))
            ->assertStatus(422);

        $this->assertDatabaseHas('roles', ['id' => $role->id]);
    }

    public function test_super_admin_role_permissions_are_immutable(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $role = Role::forBase(UserRole::SuperAdmin);
        $before = $role->permissions;

        $this->actingAs($superAdmin)
            ->patch(route('admin.roles.update', $role), [
                'permissions' => [Permission::MeetingsView->value],
            ])
            ->assertStatus(422);

        $this->assertSame($before, $role->refresh()->permissions);
    }

    public function test_role_with_users_cannot_be_deleted(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $role = Role::create([
            'name' => 'Auditor',
            'slug' => 'auditor',
            'base_role' => UserRole::Reader,
            'permissions' => [Permission::MeetingsView->value],
            'is_system' => false,
        ]);
        User::factory()->create(['role' => UserRole::Reader->value, 'role_id' => $role->id]);

        $this->actingAs($superAdmin)
            ->delete(route('admin.roles.destroy', $role))
            ->assertStatus(422);

        $this->assertDatabaseHas('roles', ['id' => $role->id]);
    }

    public function test_super_admin_can_delete_unused_custom_role(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $role = Role::create([
            'name' => 'Auditor',
            'slug' => 'auditor',
            'base_role' => UserRole::Reader,
            'permissions' => [Permission::MeetingsView->value],
            'is_system' => false,
        ]);

        $this->actingAs($superAdmin)
            ->delete(route('admin.roles.destroy', $role))
            ->assertRedirect();

        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    }

    public function test_roles_index_is_visible_to_admin_but_read_only(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', false)
                ->has('roles', 8)
                ->has('permissions')
            );
    }

    public function test_admin_pages_handle_role_with_invalid_base_role(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);

        DB::table('roles')->insert([
            [
                'name' => 'Peran Warisan',
                'slug' => 'peran-warisan',
                'description' => 'Data lama dengan base role tidak valid.',
                'base_role' => 'nilai-tidak-valid',
                'permissions' => json_encode([Permission::MeetingsView->value]),
                'is_system' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Peran Spasi',
                'slug' => 'peran-spasi',
                'description' => 'Base role dengan spasi.',
                'base_role' => ' reader ',
                'permissions' => json_encode([Permission::MeetingsView->value]),
                'is_system' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->actingAs($superAdmin)
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('roles', function ($roles) {
                    $legacy = collect($roles)->firstWhere('slug', 'peran-warisan');
                    $spaced = collect($roles)->firstWhere('slug', 'peran-spasi');

                    return $legacy !== null
                        && $legacy['base_role'] === UserRole::Member->value
                        && $spaced !== null
                        && $spaced['base_role'] === UserRole::Reader->value;
                })
            );

        $this->actingAs($superAdmin)->get(route('admin.users.index'))->assertOk();
    }
}
