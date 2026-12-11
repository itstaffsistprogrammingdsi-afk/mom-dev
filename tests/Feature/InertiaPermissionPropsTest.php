<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InertiaPermissionPropsTest extends TestCase
{
    use RefreshDatabase;

    public function test_auth_user_payload_contains_role_id_role_name_permissions(): void
    {
        $role = Role::create([
            'name' => 'Auditor',
            'slug' => 'auditor',
            'description' => 'Membaca audit.',
            'base_role' => UserRole::Reader,
            'permissions' => [
                Permission::MeetingsView->value,
                Permission::AdminAudit->value,
            ],
            'is_system' => false,
        ]);
        $user = User::factory()->create([
            'role' => UserRole::Reader,
            'role_id' => $role->id,
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.role_id', $role->id)
                ->where('auth.user.role_name', 'Auditor')
                ->where('auth.user.permissions', fn ($permissions) => $permissions->contains(
                    Permission::AdminAudit->value,
                ))
            );
    }
}
