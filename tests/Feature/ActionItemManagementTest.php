<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Enums\MeetingStatus;
use App\Models\ActionItem;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\ActionItemAssignedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ActionItemManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_creator_can_create_update_and_delete_action_item(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($notulis)
            ->post(route('action-items.store', $meeting), [
                'title' => 'Susun laporan',
                'due_date' => now()->addWeek()->toDateString(),
            ])
            ->assertRedirect();

        $item = ActionItem::query()->where('meeting_id', $meeting->id)->firstOrFail();

        $this->actingAs($notulis)
            ->patch(route('action-items.update', $item), [
                'title' => 'Susun laporan final',
                'due_date' => now()->addDays(2)->toDateString(),
                'status' => 'in_progress',
            ])
            ->assertRedirect();

        $this->assertSame('Susun laporan final', $item->fresh()->title);

        $this->actingAs($notulis)
            ->delete(route('action-items.destroy', $item))
            ->assertRedirect();

        $this->assertDatabaseMissing('action_items', ['id' => $item->id]);
    }

    public function test_updating_status_to_done_sets_completed_at(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $item = ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'status' => 'new',
            'completed_at' => null,
        ]);

        $this->actingAs($notulis)
            ->patch(route('action-items.update', $item), [
                'title' => $item->title,
                'status' => 'done',
            ])
            ->assertRedirect();

        $this->assertNotNull($item->fresh()->completed_at);

        $this->actingAs($notulis)
            ->patch(route('action-items.update', $item), [
                'title' => $item->title,
                'status' => 'in_progress',
            ])
            ->assertRedirect();

        $this->assertNull($item->fresh()->completed_at);
    }

    public function test_action_item_due_today_is_not_overdue(): void
    {
        $item = ActionItem::factory()->create([
            'due_date' => today(),
            'status' => 'new',
        ]);

        $this->assertFalse($item->is_overdue);
    }

    public function test_index_lists_action_items_without_board_data(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $meeting = Meeting::factory()->create([
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'status' => 'new',
            'due_date' => now()->addDays(3),
        ]);

        $this->actingAs($user)
            ->get(route('action-items.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('ActionItems/Index')
                ->has('items.data', 1)
                ->missing('board')
                ->missing('view')
            );
    }

    public function test_status_change_records_who_changed_it_and_when(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $item = ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'status' => 'new',
        ]);

        $this->actingAs($notulis)
            ->patch(route('action-items.status', $item), ['status' => 'in_progress'])
            ->assertRedirect();

        $item->refresh();

        $this->assertSame($notulis->id, $item->status_changed_by);
        $this->assertNotNull($item->status_changed_at);

        $this->actingAs($notulis)
            ->get(route('action-items.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('items.data.0.status_changed_by.id', $notulis->id)
                ->has('items.data.0.status_changed_at')
            );
    }

    public function test_unrelated_member_cannot_delete_action_item(): void
    {
        $owner = User::factory()->create(['role' => 'notulis']);
        $member = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create([
            'created_by' => $owner->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $item = ActionItem::factory()->create(['meeting_id' => $meeting->id]);

        $this->actingAs($member)
            ->delete(route('action-items.destroy', $item))
            ->assertForbidden();
    }

    public function test_pic_without_meeting_access_cannot_be_assigned(): void
    {
        Notification::fake();

        $owner = User::factory()->create(['role' => 'notulis']);
        $pic = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create([
            'created_by' => $owner->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Restricted->value,
        ]);

        $this->actingAs($owner)
            ->post(route('action-items.store', $meeting), [
                'title' => 'Tugas lintas divisi',
                'pic_id' => $pic->id,
            ])
            ->assertSessionHasErrors('pic_id');

        $this->assertDatabaseMissing('action_items', [
            'meeting_id' => $meeting->id,
            'title' => 'Tugas lintas divisi',
        ]);
        Notification::assertNothingSent();
    }

    public function test_priority_defaults_to_medium_and_can_be_changed(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($notulis)
            ->post(route('action-items.store', $meeting), [
                'title' => 'Tugas tanpa prioritas',
            ])
            ->assertRedirect();

        $item = ActionItem::query()->where('meeting_id', $meeting->id)->firstOrFail();
        $this->assertSame('medium', $item->priority->value);

        $this->actingAs($notulis)
            ->patch(route('action-items.update', $item), [
                'title' => $item->title,
                'priority' => 'urgent',
            ])
            ->assertRedirect();

        $this->assertSame('urgent', $item->fresh()->priority->value);
    }

    public function test_invalid_priority_is_rejected(): void
    {
        $notulis = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $notulis->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($notulis)
            ->post(route('action-items.store', $meeting), [
                'title' => 'Tugas prioritas salah',
                'priority' => 'critical',
            ])
            ->assertSessionHasErrors('priority');

        $this->assertDatabaseMissing('action_items', ['title' => 'Tugas prioritas salah']);
    }

    public function test_index_filters_and_orders_action_items_by_priority(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $meeting = Meeting::factory()->create([
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $low = ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'title' => 'Prioritas rendah',
            'priority' => 'low',
            'status' => 'new',
            'due_date' => now()->addDays(2),
        ]);
        $urgent = ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'title' => 'Prioritas mendesak',
            'priority' => 'urgent',
            'status' => 'new',
            'due_date' => now()->addDays(5),
        ]);

        $this->actingAs($user)
            ->get(route('action-items.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('ActionItems/Index')
                ->has('items.data', 2)
                ->where('items.data.0.id', $urgent->id)
                ->where('items.data.1.id', $low->id)
            );

        $this->actingAs($user)
            ->get(route('action-items.index', ['priority' => 'low']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('ActionItems/Index')
                ->has('items.data', 1)
                ->where('items.data.0.id', $low->id)
            );
    }

    public function test_index_scope_mine_only_lists_tasks_assigned_to_user(): void
    {
        $viewer = User::factory()->create(['role' => 'member']);
        $other = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create([
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $mine = ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'pic_id' => $viewer->id,
            'pic_name' => $viewer->name,
            'status' => 'new',
        ]);
        ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'pic_id' => $other->id,
            'pic_name' => $other->name,
            'status' => 'new',
        ]);
        ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'pic_id' => null,
            'pic_name' => 'Wafiq',
            'status' => 'new',
        ]);

        $this->actingAs($viewer)
            ->get(route('action-items.index', ['scope' => 'mine']))
            ->assertInertia(fn (Assert $page) => $page
                ->component('ActionItems/Index')
                ->has('items.data', 1)
                ->where('items.data.0.id', $mine->id)
                ->where('filters.scope', 'mine')
                ->where('scopeCounts.mine', 1)
                ->where('scopeCounts.all', 3)
                ->where('scopeCounts.unlinked', 1)
            );

        $this->actingAs($viewer)
            ->get(route('action-items.index', ['scope' => 'all']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('items.data', 3)
                ->where('filters.scope', 'all')
            );
    }

    public function test_authorized_user_can_link_plain_text_pic_to_account(): void
    {
        Notification::fake();

        $owner = User::factory()->create(['role' => 'notulis']);
        $pic = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create([
            'created_by' => $owner->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $item = ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'pic_id' => null,
            'pic_name' => 'Wafiq',
            'status' => 'new',
        ]);

        $this->actingAs($owner)
            ->patch(route('action-items.pic', $item), ['pic_id' => $pic->id])
            ->assertRedirect()
            ->assertSessionHas('success');

        $item->refresh();

        $this->assertSame($pic->id, $item->pic_id);
        $this->assertSame($pic->name, $item->pic_name);
        Notification::assertSentTo($pic, ActionItemAssignedNotification::class);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'action_item.pic_linked',
            'auditable_id' => $item->id,
        ]);
    }

    public function test_member_cannot_link_pic_without_edit_access(): void
    {
        $owner = User::factory()->create(['role' => 'notulis']);
        $member = User::factory()->create(['role' => 'member']);
        $pic = User::factory()->create(['role' => 'member']);
        $meeting = Meeting::factory()->create([
            'created_by' => $owner->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
        $item = ActionItem::factory()->create([
            'meeting_id' => $meeting->id,
            'pic_id' => null,
            'pic_name' => 'Wafiq',
        ]);

        $this->actingAs($member)
            ->patch(route('action-items.pic', $item), ['pic_id' => $pic->id])
            ->assertForbidden();
    }
}
