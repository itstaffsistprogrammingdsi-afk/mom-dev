<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Division;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminBranchTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_create_branch_and_admin_cannot(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($superAdmin)->post(route('admin.branches.store'), [
            'name' => 'Immoderma Jangli',
            'code' => 'IMJ',
            'is_active' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('branches', ['name' => 'Immoderma Jangli', 'code' => 'IMJ']);

        $this->actingAs($admin)->post(route('admin.branches.store'), [
            'name' => 'Cabang Admin',
        ])->assertForbidden();
    }

    public function test_branch_with_divisions_cannot_be_deleted(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $branch = Branch::factory()->create();
        Division::factory()->create(['branch_id' => $branch->id]);

        $this->actingAs($superAdmin)
            ->delete(route('admin.branches.destroy', $branch))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('branches', ['id' => $branch->id]);
    }

    public function test_super_admin_can_create_division_and_duplicate_name_is_allowed_across_branches(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $firstBranch = Branch::factory()->create(['code' => 'DSIA']);
        $secondBranch = Branch::factory()->create(['code' => 'IMJA']);

        $this->actingAs($superAdmin)->post(route('admin.divisions.store'), [
            'branch_id' => $firstBranch->id,
            'name' => 'IT',
        ])->assertRedirect();

        $this->actingAs($superAdmin)->post(route('admin.divisions.store'), [
            'branch_id' => $secondBranch->id,
            'name' => 'IT',
        ])->assertRedirect();

        $this->assertDatabaseHas('divisions', ['branch_id' => $firstBranch->id, 'name' => 'IT']);
        $this->assertDatabaseHas('divisions', ['branch_id' => $secondBranch->id, 'name' => 'IT']);
    }

    public function test_division_head_must_be_in_same_branch(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $divisionB = Division::factory()->create(['branch_id' => $branchB->id]);
        $head = User::factory()->create(['division_id' => $divisionB->id]);

        $this->actingAs($superAdmin)->post(route('admin.divisions.store'), [
            'branch_id' => $branchA->id,
            'name' => 'Divisi Baru',
            'head_id' => $head->id,
        ])->assertSessionHasErrors('head_id');
    }

    public function test_division_with_users_cannot_be_deleted(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $division = Division::factory()->create();
        User::factory()->create(['division_id' => $division->id]);

        $this->actingAs($superAdmin)
            ->delete(route('admin.divisions.destroy', $division))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('divisions', ['id' => $division->id]);
    }

    public function test_admin_can_view_branch_and_manage_divisions(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        Branch::factory()->create();

        $this->actingAs($admin)->get(route('admin.branches.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canManage', false));

        $this->actingAs($admin)->get(route('admin.divisions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canManage', true));
    }

    public function test_user_branch_is_derived_from_division(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $branch = Branch::factory()->create();
        $division = Division::factory()->create(['branch_id' => $branch->id]);

        $this->actingAs($superAdmin)->post(route('admin.users.store'), [
            'name' => 'Anggota Baru',
            'email' => 'anggota@example.test',
            'password' => 'password123',
            'role' => UserRole::Member->value,
            'division_id' => $division->id,
            'is_active' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('users', [
            'email' => 'anggota@example.test',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);
    }

    public function test_branch_head_requires_branch_and_division_must_match_branch(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $divisionB = Division::factory()->create(['branch_id' => $branchB->id]);

        $this->actingAs($superAdmin)->post(route('admin.users.store'), [
            'name' => 'Kepala Cabang',
            'email' => 'kc@example.test',
            'password' => 'password123',
            'role' => UserRole::KepalaCabang->value,
        ])->assertSessionHasErrors('branch_id');

        $this->actingAs($superAdmin)->post(route('admin.users.store'), [
            'name' => 'Kepala Cabang',
            'email' => 'kc@example.test',
            'password' => 'password123',
            'role' => UserRole::KepalaCabang->value,
            'branch_id' => $branchA->id,
            'division_id' => $divisionB->id,
        ])->assertSessionHasErrors('division_id');
    }
}
