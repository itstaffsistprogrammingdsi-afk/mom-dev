<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Enums\UserRole;
use App\Models\ActionItem;
use App\Models\Division;
use App\Models\Meeting;
use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RoleScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_view_all_meetings_including_secret(): void
    {
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $meeting = Meeting::factory()->create([
            'confidentiality' => Confidentiality::Secret->value,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('meetings.show', $meeting))
            ->assertOk();
    }

    public function test_manager_can_view_restricted_meeting_in_managed_division(): void
    {
        $division = Division::factory()->create();
        $manager = User::factory()->create([
            'role' => UserRole::Manager,
            'division_id' => $division->id,
        ]);
        $meeting = Meeting::factory()->create([
            'division_id' => $division->id,
            'confidentiality' => Confidentiality::Restricted->value,
        ]);

        $this->actingAs($manager)
            ->get(route('meetings.show', $meeting))
            ->assertOk();
    }

    public function test_manager_cannot_view_restricted_meeting_outside_managed_division(): void
    {
        $managerDivision = Division::factory()->create();
        $otherDivision = Division::factory()->create();
        $manager = User::factory()->create([
            'role' => UserRole::Manager,
            'division_id' => $managerDivision->id,
        ]);
        $meeting = Meeting::factory()->create([
            'division_id' => $otherDivision->id,
            'confidentiality' => Confidentiality::Restricted->value,
        ]);

        $this->actingAs($manager)
            ->get(route('meetings.show', $meeting))
            ->assertForbidden();
    }

    public function test_manager_can_assign_task_to_member_of_managed_division(): void
    {
        Notification::fake();

        $division = Division::factory()->create();
        $manager = User::factory()->create([
            'role' => UserRole::Manager,
            'division_id' => $division->id,
        ]);
        $member = User::factory()->create([
            'role' => UserRole::Member,
            'division_id' => $division->id,
        ]);
        $meeting = Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $manager->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($manager)
            ->post(route('action-items.store', $meeting), [
                'title' => 'Tugas untuk anggota divisi',
                'pic_id' => $member->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('action_items', [
            'meeting_id' => $meeting->id,
            'pic_id' => $member->id,
        ]);
    }

    public function test_manager_cannot_assign_task_outside_managed_division(): void
    {
        Notification::fake();

        $division = Division::factory()->create();
        $otherDivision = Division::factory()->create();
        $manager = User::factory()->create([
            'role' => UserRole::Manager,
            'division_id' => $division->id,
        ]);
        $outsider = User::factory()->create([
            'role' => UserRole::Member,
            'division_id' => $otherDivision->id,
        ]);
        $meeting = Meeting::factory()->create([
            'division_id' => $division->id,
            'created_by' => $manager->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($manager)
            ->post(route('action-items.store', $meeting), [
                'title' => 'Tugas lintas divisi',
                'pic_id' => $outsider->id,
            ])
            ->assertSessionHasErrors('pic_id');

        $this->assertDatabaseMissing('action_items', [
            'meeting_id' => $meeting->id,
            'title' => 'Tugas lintas divisi',
        ]);
    }

    public function test_super_admin_can_assign_task_to_any_user(): void
    {
        Notification::fake();

        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $outsider = User::factory()->create(['role' => UserRole::Member]);
        $meeting = Meeting::factory()->create([
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Restricted->value,
        ]);

        $this->actingAs($superAdmin)
            ->post(route('action-items.store', $meeting), [
                'title' => 'Tugas lintas divisi',
                'pic_id' => $outsider->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $item = ActionItem::query()->where('meeting_id', $meeting->id)->firstOrFail();
        $this->assertSame($outsider->id, $item->pic_id);
        $this->assertSame($meeting->id, $item->meeting_id);
    }

    public function test_admin_cannot_grant_or_modify_super_admin_accounts(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $member = User::factory()->create(['role' => UserRole::Member]);

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $member), ['role' => UserRole::SuperAdmin->value])
            ->assertForbidden();

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $superAdmin), ['role' => UserRole::Admin->value])
            ->assertForbidden();
    }

    public function test_super_admin_seeder_uses_configured_account(): void
    {
        config([
            'services.super_admin.name' => 'Super Admin Meet-Go',
            'services.super_admin.email' => 'superadmin@tracko.local',
            'services.super_admin.password' => 'password-yang-kuat',
        ]);

        $this->seed(SuperAdminSeeder::class);

        $user = User::query()->where('email', 'superadmin@tracko.local')->firstOrFail();

        $this->assertSame(UserRole::SuperAdmin, $user->role);
        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue($user->is_active);
    }
}
