<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_roles_are_seeded_with_default_permissions(): void
    {
        $this->assertSame(8, Role::query()->where('is_system', true)->count());

        $notulis = Role::forBase(UserRole::Notulis);
        $this->assertTrue($notulis->hasPermission(Permission::MeetingsCreate->value));
        $this->assertFalse($notulis->hasPermission(Permission::AdminManage->value));
    }

    public function test_default_permissions_match_the_matrix(): void
    {
        $reader = Role::forBase(UserRole::Reader);
        $this->assertTrue($reader->hasPermission(Permission::MeetingsView->value));
        $this->assertFalse($reader->hasPermission(Permission::MeetingsCreate->value));

        $admin = Role::forBase(UserRole::Admin);
        $this->assertTrue($admin->hasPermission(Permission::AdminManage->value));
        $this->assertFalse($admin->hasPermission(Permission::AdminRoles->value));
    }

    public function test_baseline_permissions_are_flagged(): void
    {
        $this->assertSame(
            [Permission::MeetingsView->value, Permission::NotificationsReceive->value],
            Permission::baselineValues(),
        );
    }
}
