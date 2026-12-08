<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Division;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_user_profile_and_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $branch = Branch::factory()->create();
        $division = Division::factory()->create(['branch_id' => $branch->id]);
        $user = User::factory()->create([
            'role' => 'member',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $user), [
                'name' => 'Nama Baru',
                'email' => 'nama.baru@mom.test',
                'password' => 'password-baru',
                'role' => 'member',
                'branch_id' => $branch->id,
                'division_id' => $division->id,
                'job_title' => 'Staf Baru',
                'is_active' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertSame('Nama Baru', $user->name);
        $this->assertSame('nama.baru@mom.test', $user->email);
        $this->assertSame('Staf Baru', $user->job_title);
        $this->assertTrue(Hash::check('password-baru', $user->password));
    }

    public function test_update_without_password_keeps_current_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();
        $currentPassword = $user->password;

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $user), [
                'name' => 'Nama Tanpa Password',
                'email' => $user->email,
                'password' => '',
                'role' => 'member',
                'branch_id' => null,
                'division_id' => null,
                'job_title' => null,
                'is_active' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame($currentPassword, $user->refresh()->password);
    }

    public function test_inline_update_without_name_and_email_still_works(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $branch = Branch::factory()->create();
        $division = Division::factory()->create(['branch_id' => $branch->id]);
        $user = User::factory()->create([
            'role' => 'member',
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $user), [
                'role' => 'spv',
                'branch_id' => $branch->id,
                'division_id' => $division->id,
                'job_title' => 'Supervisor',
                'is_active' => true,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('spv', $user->refresh()->role->value);
    }

    public function test_admin_can_delete_user_without_related_records(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $user))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_admin_cannot_delete_own_account(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $admin))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_admin_cannot_delete_super_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $superAdmin = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $superAdmin))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $superAdmin->id]);
    }

    public function test_user_with_meetings_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();

        Meeting::factory()->create(['created_by' => $user->id]);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $user))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_user_with_quick_notes_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create();

        $user->quickNotes()->create([
            'title' => 'Catatan cepat',
            'content' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
            'content_text' => 'Catatan cepat',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $user))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }
}
