<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SystemLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_log_page_is_available_to_admins_only(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $member = User::factory()->create(['role' => 'member']);

        $this->actingAs($admin)->get(route('admin.system-logs.index'))->assertOk();
        $this->actingAs($member)->get(route('admin.system-logs.index'))->assertForbidden();
    }

    public function test_system_log_can_be_filtered_by_action_and_shows_deleted_document(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $meeting = Meeting::factory()->create(['created_by' => $admin->id]);

        $this->actingAs($admin)->delete(route('meetings.destroy', $meeting));

        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'user.created',
            'description' => 'Menambahkan pengguna',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.system-logs.index', ['action' => 'meeting.deleted']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('logs.data', 1)
                ->where('logs.data.0.action', 'meeting.deleted')
                ->where('logs.data.0.meeting.title', $meeting->title)
                ->where('logs.data.0.meeting.deleted_at', fn ($value) => $value !== null)
            );
    }
}
