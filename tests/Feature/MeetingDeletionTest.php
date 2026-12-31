<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Models\AuditLog;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MeetingDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_delete_document_and_deletion_is_logged(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $meeting = Meeting::factory()->create(['created_by' => $admin->id]);

        $response = $this->actingAs($admin)->delete(route('meetings.destroy', $meeting));

        $response->assertRedirect(route('meetings.index'));
        $this->assertSoftDeleted('meetings', ['id' => $meeting->id]);

        $log = AuditLog::query()->where('action', 'meeting.deleted')->firstOrFail();

        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($meeting->id, $log->auditable_id);
        $this->assertSame($meeting->id, $log->meeting_id);
        $this->assertSame($meeting->title, $log->changes['meeting_title'] ?? null);
    }

    public function test_non_admin_cannot_delete_document(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create();

        $this->actingAs($member)
            ->delete(route('meetings.destroy', $meeting))
            ->assertForbidden();

        $this->assertNotSoftDeleted('meetings', ['id' => $meeting->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'meeting.deleted']);
    }

    public function test_show_page_exposes_delete_permission_for_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $meeting = Meeting::factory()->create([
            'created_by' => $admin->id,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($admin)
            ->get(route('meetings.show', $meeting))
            ->assertInertia(fn (Assert $page) => $page->where('can.delete', true));
    }
}
