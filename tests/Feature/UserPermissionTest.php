<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_custom_role_permissions_are_used(): void
    {
        $role = Role::create([
            'name' => 'Auditor',
            'slug' => 'auditor',
            'base_role' => UserRole::Reader,
            'permissions' => [Permission::MeetingsView->value, Permission::AdminAudit->value],
            'is_system' => false,
        ]);

        $user = User::factory()->create(['role' => 'reader', 'role_id' => $role->id]);

        $this->assertTrue($user->hasPermission(Permission::AdminAudit->value));
        $this->assertFalse($user->hasPermission(Permission::MeetingsCreate->value));
        $this->assertSame($role->id, $user->role_id);
    }

    public function test_user_without_role_id_uses_persisted_system_role(): void
    {
        $notulis = Role::forBase(UserRole::Notulis);
        $notulis->update(['permissions' => [Permission::MeetingsView->value]]);

        $user = User::factory()->create(['role' => 'notulis']);
        $user->forceFill(['role_id' => null])->saveQuietly();

        $this->assertFalse($user->refresh()->hasPermission(Permission::MeetingsCreate->value));
    }

    public function test_baseline_permissions_always_true(): void
    {
        $role = Role::create([
            'name' => 'Kosong',
            'slug' => 'kosong',
            'base_role' => UserRole::Reader,
            'permissions' => [],
            'is_system' => false,
        ]);
        $user = User::factory()->create(['role' => 'reader', 'role_id' => $role->id]);

        $this->assertTrue($user->hasPermission(Permission::MeetingsView->value));
        $this->assertTrue($user->hasPermission(Permission::NotificationsReceive->value));
    }

    public function test_saving_user_syncs_role_id_and_base_role(): void
    {
        $role = Role::create([
            'name' => 'Admin Cabang',
            'slug' => 'admin-cabang',
            'base_role' => UserRole::KepalaCabang,
            'permissions' => [Permission::MeetingsView->value],
            'is_system' => false,
        ]);

        $user = User::factory()->create(['role' => 'member', 'role_id' => $role->id]);
        $this->assertSame(UserRole::KepalaCabang, $user->role);
        $this->assertSame($role->id, $user->role_id);

        $user2 = User::factory()->create(['role' => 'notulis', 'role_id' => null]);
        $this->assertSame(Role::forBase(UserRole::Notulis)->id, $user2->role_id);
    }

    public function test_can_write_minutes_follows_meetings_create(): void
    {
        $role = Role::create([
            'name' => 'Pembaca Plus',
            'slug' => 'pembaca-plus',
            'base_role' => UserRole::Reader,
            'permissions' => [Permission::MeetingsCreate->value],
            'is_system' => false,
        ]);
        $user = User::factory()->create(['role' => 'reader', 'role_id' => $role->id]);

        $this->assertTrue($user->canWriteMinutes());
    }

    public function test_registration_assigns_member_role_id(): void
    {
        $this->post(route('register'), [
            'name' => 'User Baru',
            'email' => 'user.baru@mom.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect();

        $user = User::query()->where('email', 'user.baru@mom.test')->firstOrFail();
        $this->assertSame(Role::forBase(UserRole::Member)->id, $user->role_id);
    }
}
