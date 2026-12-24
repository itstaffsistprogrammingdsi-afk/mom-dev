<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use App\Services\Tracko\TrackoClient;
use App\Services\Tracko\TrackoUserLinker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Tests\TestCase;

class AdminUserRoleAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private function customRole(UserRole $base, array $permissions = []): Role
    {
        return Role::create([
            'name' => 'Custom '.$base->value.' '.Str::random(4),
            'slug' => 'custom-'.Str::lower(Str::random(8)),
            'base_role' => $base,
            'permissions' => $permissions,
            'is_system' => false,
        ]);
    }

    private function userPayload(array $overrides = []): array
    {
        return [
            'name' => 'User Baru',
            'email' => 'user.baru@example.test',
            'password' => 'password123',
            'branch_id' => null,
            'division_id' => null,
            'job_title' => null,
            'is_active' => true,
            ...$overrides,
        ];
    }

    public function test_admin_can_assign_custom_role_by_role_id(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $role = $this->customRole(UserRole::Reader, [Permission::MeetingsView->value]);

        $this->actingAs($admin)
            ->post(route('admin.users.store'), $this->userPayload(['role_id' => $role->id]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'user.baru@example.test')->firstOrFail();
        $this->assertSame($role->id, $user->role_id);
        $this->assertSame(UserRole::Reader, $user->role);
    }

    public function test_role_id_sets_base_role(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $role = $this->customRole(UserRole::Manager, [Permission::MeetingsView->value]);

        $this->actingAs($admin)
            ->post(route('admin.users.store'), $this->userPayload(['role_id' => $role->id]))
            ->assertRedirect();

        $user = User::query()->where('email', 'user.baru@example.test')->firstOrFail();
        $this->assertSame(UserRole::Manager, $user->role);
        $this->assertSame($role->id, $user->role_id);
    }

    public function test_kepala_cabang_custom_role_requires_branch(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $role = $this->customRole(UserRole::KepalaCabang, [Permission::MeetingsView->value]);

        $this->actingAs($admin)
            ->post(route('admin.users.store'), $this->userPayload(['role_id' => $role->id]))
            ->assertSessionHasErrors('branch_id');
    }

    public function test_admin_cannot_assign_super_admin_base_role(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $role = Role::forBase(UserRole::SuperAdmin);

        $this->actingAs($admin)
            ->post(route('admin.users.store'), $this->userPayload(['role_id' => $role->id]))
            ->assertForbidden();
    }

    public function test_super_admin_can_assign_super_admin_role(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $role = Role::forBase(UserRole::SuperAdmin);

        $this->actingAs($superAdmin)
            ->post(route('admin.users.store'), $this->userPayload(['role_id' => $role->id]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'user.baru@example.test')->firstOrFail();
        $this->assertSame(UserRole::SuperAdmin, $user->role);
        $this->assertSame($role->id, $user->role_id);
    }

    public function test_super_admin_is_created_without_branch_or_division_scope(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $branch = \App\Models\Branch::factory()->create();
        $division = \App\Models\Division::factory()->create(['branch_id' => $branch->id]);
        $role = Role::forBase(UserRole::SuperAdmin);

        $this->actingAs($superAdmin)
            ->post(route('admin.users.store'), $this->userPayload([
                'role_id' => $role->id,
                'branch_id' => $branch->id,
                'division_id' => $division->id,
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'user.baru@example.test')->firstOrFail();

        $this->assertSame(UserRole::SuperAdmin, $user->role);
        $this->assertNull($user->branch_id);
        $this->assertNull($user->division_id);
    }

    public function test_promoting_a_user_to_super_admin_clears_branch_and_division_scope(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $branch = \App\Models\Branch::factory()->create();
        $division = \App\Models\Division::factory()->create(['branch_id' => $branch->id]);
        $user = User::factory()->create([
            'role' => UserRole::Member,
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
        $role = Role::forBase(UserRole::SuperAdmin);

        $this->actingAs($superAdmin)
            ->patch(route('admin.users.update', $user), [
                'role_id' => $role->id,
                'branch_id' => $branch->id,
                'division_id' => $division->id,
                'is_active' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertSame(UserRole::SuperAdmin, $user->role);
        $this->assertNull($user->branch_id);
        $this->assertNull($user->division_id);
    }

    public function test_tracko_imported_user_gets_member_role_id(): void
    {
        config()->set('services.tracko.base_url', 'https://tracko.test/api');
        config()->set('services.tracko.mcp_key', 'test-key');

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $trackoUserId = (string) Str::uuid();

        $this->mock(TrackoClient::class, function (MockInterface $mock) use ($trackoUserId) {
            $mock->shouldReceive('assignmentDirectory')->once()->andReturn([
                [
                    'id' => $trackoUserId,
                    'name' => 'Imported User',
                    'email' => 'imported@example.test',
                ],
            ]);
        });

        app(TrackoUserLinker::class)->sync($admin);

        $imported = User::query()->where('email', 'imported@example.test')->firstOrFail();
        $this->assertSame(Role::forBase(UserRole::Member)->id, $imported->role_id);
        $this->assertSame(UserRole::Member, $imported->role);
    }

    public function test_existing_role_field_still_works(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->post(route('admin.users.store'), $this->userPayload(['role' => UserRole::Member->value]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'user.baru@example.test')->firstOrFail();
        $this->assertSame(Role::forBase(UserRole::Member)->id, $user->role_id);
        $this->assertSame(UserRole::Member, $user->role);
    }
}
