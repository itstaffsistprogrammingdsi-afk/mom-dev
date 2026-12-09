<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Enums\MeetingType;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Meeting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(UserRole $base, array $permissions): User
    {
        $role = Role::create([
            'name' => 'Custom '.$base->value.' '.Str::random(4),
            'slug' => 'custom-'.Str::lower(Str::random(8)),
            'base_role' => $base,
            'permissions' => $permissions,
            'is_system' => false,
        ]);

        return User::factory()->create([
            'role' => $base->value,
            'role_id' => $role->id,
        ]);
    }

    private function meeting(User $creator, array $attributes = []): Meeting
    {
        return Meeting::factory()->create([
            'created_by' => $creator->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
            ...$attributes,
        ]);
    }

    public function test_custom_role_without_meetings_create_cannot_create_meeting(): void
    {
        $user = $this->userWithRole(UserRole::Notulis, [Permission::MeetingsView->value]);

        $this->actingAs($user)
            ->post(route('meetings.store'), [
                'title' => 'Rapat Uji',
                'meeting_type' => MeetingType::Daily->value,
                'confidentiality' => Confidentiality::Open->value,
            ])
            ->assertForbidden();
    }

    public function test_custom_role_with_meetings_create_can_create_meeting(): void
    {
        $user = $this->userWithRole(UserRole::Notulis, [
            Permission::MeetingsView->value,
            Permission::MeetingsCreate->value,
        ]);

        $this->actingAs($user)
            ->post(route('meetings.store'), [
                'title' => 'Rapat Uji',
                'meeting_type' => MeetingType::Daily->value,
                'confidentiality' => Confidentiality::Open->value,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('meetings', ['title' => 'Rapat Uji']);
    }

    public function test_notulis_non_creator_can_still_autosave_visible_draft(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = $this->meeting($creator);

        $this->actingAs($notulis)
            ->patchJson(route('meetings.autosave', $meeting), [])
            ->assertOk();
    }

    public function test_ai_requires_permission_and_meeting_update(): void
    {
        $notulis = $this->userWithRole(UserRole::Notulis, [
            Permission::MeetingsView->value,
            Permission::MeetingsCreate->value,
        ]);
        $meeting = $this->meeting($notulis, ['content_text' => 'Isi rapat untuk diuji.']);

        $this->actingAs($notulis)
            ->post(route('meetings.ai.generate', $meeting))
            ->assertForbidden();

        $admin = $this->userWithRole(UserRole::Admin, [
            Permission::MeetingsView->value,
            Permission::MeetingsAi->value,
        ]);
        $final = $this->meeting($admin, [
            'status' => MeetingStatus::Final->value,
            'content_text' => 'Isi rapat final.',
        ]);

        $this->actingAs($admin)
            ->post(route('meetings.ai.generate', $final))
            ->assertForbidden();
    }

    public function test_action_item_requires_permission_and_meeting_update(): void
    {
        $notulis = $this->userWithRole(UserRole::Notulis, [
            Permission::MeetingsView->value,
            Permission::MeetingsCreate->value,
        ]);
        $meeting = $this->meeting($notulis);

        $this->actingAs($notulis)
            ->post(route('action-items.store', $meeting), ['title' => 'Tugas uji'])
            ->assertForbidden();

        $admin = $this->userWithRole(UserRole::Admin, [
            Permission::MeetingsView->value,
            Permission::ActionItemsManage->value,
        ]);
        $final = $this->meeting($admin, ['status' => MeetingStatus::Final->value]);

        $this->actingAs($admin)
            ->post(route('action-items.store', $final), ['title' => 'Tugas final'])
            ->assertForbidden();
    }

    public function test_admin_route_requires_admin_manage(): void
    {
        $admin = $this->userWithRole(UserRole::Admin, [Permission::MeetingsView->value]);

        $this->actingAs($admin)
            ->get(route('admin.divisions.index'))
            ->assertForbidden();

        $admin->roleModel->update([
            'permissions' => [Permission::MeetingsView->value, Permission::AdminManage->value],
        ]);
        $admin->refresh()->unsetRelation('roleModel');

        $this->actingAs($admin)
            ->get(route('admin.divisions.index'))
            ->assertOk();
    }

    public function test_branch_crud_stays_super_admin_only(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.branches.store'), ['name' => 'Cabang Uji'])
            ->assertForbidden();
    }

    public function test_meetings_view_and_notifications_are_baseline(): void
    {
        $user = $this->userWithRole(UserRole::Reader, []);

        $this->assertTrue($user->hasPermission(Permission::MeetingsView->value));
        $this->assertTrue($user->hasPermission(Permission::NotificationsReceive->value));

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk();
    }

    public function test_meeting_can_props_reflect_permissions(): void
    {
        $admin = $this->userWithRole(UserRole::Admin, [Permission::MeetingsView->value]);
        $meeting = $this->meeting($admin, ['status' => MeetingStatus::Final->value]);

        $this->actingAs($admin)
            ->get(route('meetings.show', $meeting))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.update', false)
                ->where('can.finalize', false)
                ->where('can.share', false)
                ->where('can.lock', false)
                ->where('can.generateAi', false)
            );
    }
}
