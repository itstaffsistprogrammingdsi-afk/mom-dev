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

class ActionItemEncryptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_encrypted_task_is_stored_as_ciphertext_and_only_visible_to_authorized_users(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $pic = User::factory()->create(['role' => 'member']);
        $other = User::factory()->create(['role' => 'member']);
        $admin = User::factory()->create(['role' => 'admin']);
        $meeting = $this->meeting($creator);

        $item = $this->encryptedItem($meeting, $pic, $creator);
        $fresh = $item->fresh();

        $this->assertTrue($fresh->is_encrypted);
        $this->assertNull($fresh->getRawOriginal('title'));
        $this->assertNull($fresh->getRawOriginal('description'));
        $this->assertStringNotContainsString('akuisisi', (string) $fresh->encrypted_payload);
        $this->assertArrayNotHasKey('encrypted_payload', $fresh->toArray());

        $this->assertSame('Rahasia akuisisi', $fresh->titleFor($creator));
        $this->assertSame('Rahasia akuisisi', $fresh->titleFor($pic));
        $this->assertSame('Rahasia akuisisi', $fresh->titleFor($admin));
        $this->assertSame(ActionItem::MASKED_TITLE, $fresh->titleFor($other));

        $this->assertSame('Detail sensitif', $fresh->descriptionFor($pic));
        $this->assertNull($fresh->descriptionFor($other));
        $this->assertSame('Catatan sensitif', $fresh->notesFor($creator));
        $this->assertNull($fresh->notesFor($other));
    }

    public function test_meeting_page_masks_encrypted_task_for_other_viewers_and_shows_it_to_pic(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $pic = User::factory()->create(['role' => 'member']);
        $other = User::factory()->create(['role' => 'member']);
        $meeting = $this->meeting($creator);

        $this->encryptedItem($meeting, $pic, $creator);

        $this->actingAs($other)->get(route('meetings.show', $meeting))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('meeting.action_items.0.title', ActionItem::MASKED_TITLE)
                ->where('meeting.action_items.0.can_view_content', false)
                ->missing('meeting.action_items.0.feedback'));

        $this->actingAs($pic)->get(route('meetings.show', $meeting))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('meeting.action_items.0.title', 'Rahasia akuisisi')
                ->where('meeting.action_items.0.can_view_content', true));
    }

    public function test_task_index_masks_encrypted_title_for_other_viewers(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $pic = User::factory()->create(['role' => 'member']);
        $other = User::factory()->create(['role' => 'member']);
        $meeting = $this->meeting($creator);

        $this->encryptedItem($meeting, $pic, $creator);

        $this->actingAs($other)->get(route('action-items.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('items.data.0.title', ActionItem::MASKED_TITLE)
                ->where('items.data.0.can_view_content', false));
    }

    public function test_encrypted_task_cannot_be_edited_by_an_unrelated_editor(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $editor = User::factory()->create(['role' => 'notulis']);
        $pic = User::factory()->create(['role' => 'member']);
        $meeting = $this->meeting($creator);

        $item = $this->encryptedItem($meeting, $pic, $creator);

        $this->actingAs($editor)
            ->patch(route('action-items.update', $item), ['title' => 'Ubah paksa'])
            ->assertForbidden();

        $this->actingAs($editor)
            ->patch(route('action-items.status', $item), ['status' => 'done'])
            ->assertForbidden();

        $this->actingAs($editor)
            ->delete(route('action-items.destroy', $item))
            ->assertForbidden();

        $this->actingAs($pic)
            ->patch(route('action-items.status', $item), ['status' => 'in_progress'])
            ->assertRedirect();

        $this->assertSame('in_progress', $item->fresh()->status->value);
    }

    public function test_creator_can_remove_encryption_and_restore_plaintext(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $pic = User::factory()->create(['role' => 'member']);
        $meeting = $this->meeting($creator);

        $item = $this->encryptedItem($meeting, $pic, $creator);

        $this->actingAs($creator)->patch(route('action-items.update', $item), [
            'title' => 'Judul terbuka',
            'description' => 'Deskripsi terbuka',
            'notes' => 'Catatan terbuka',
            'encrypt' => false,
        ])->assertRedirect();

        $fresh = $item->fresh();

        $this->assertFalse($fresh->is_encrypted);
        $this->assertSame('Judul terbuka', $fresh->getRawOriginal('title'));
        $this->assertNull($fresh->getRawOriginal('encrypted_payload'));
    }

    public function test_encrypted_task_cannot_be_pushed_to_tracko(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $pic = User::factory()->create(['role' => 'member']);
        $meeting = $this->meeting($creator);

        $item = $this->encryptedItem($meeting, $pic, $creator);

        $this->actingAs($creator)
            ->postJson(route('action-items.tracko.store', $item), [
                'board_id' => '00000000-0000-0000-0000-000000000000',
            ])
            ->assertStatus(422)
            ->assertJson(['message' => 'Tugas terenkripsi tidak dapat dikirim ke Tracko.']);
    }

    public function test_search_does_not_match_encrypted_titles(): void
    {
        $creator = User::factory()->create(['role' => 'notulis']);
        $pic = User::factory()->create(['role' => 'member']);
        $meeting = $this->meeting($creator);

        $this->encryptedItem($meeting, $pic, $creator);

        $this->actingAs($creator)
            ->get(route('action-items.index', ['search' => 'Rahasia akuisisi']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('items.total', 0));
    }

    public function test_assignee_notification_contains_decrypted_title(): void
    {
        Notification::fake();

        $creator = User::factory()->create(['role' => 'notulis']);
        $pic = User::factory()->create(['role' => 'member']);
        $meeting = $this->meeting($creator);

        $this->encryptedItem($meeting, $pic, $creator);

        Notification::assertSentTo($pic, ActionItemAssignedNotification::class, function (ActionItemAssignedNotification $notification) use ($pic) {
            return str_contains($notification->toArray($pic)['message'], 'Rahasia akuisisi');
        });
    }

    private function meeting(User $creator): Meeting
    {
        return Meeting::factory()->create([
            'created_by' => $creator->id,
            'status' => MeetingStatus::Draft->value,
            'confidentiality' => Confidentiality::Open->value,
        ]);
    }

    private function encryptedItem(Meeting $meeting, User $pic, User $creator): ActionItem
    {
        $this->actingAs($creator)->post(route('action-items.store', $meeting), [
            'title' => 'Rahasia akuisisi',
            'description' => 'Detail sensitif',
            'notes' => 'Catatan sensitif',
            'pic_id' => $pic->id,
            'encrypt' => true,
        ])->assertRedirect();

        return ActionItem::query()
            ->where('meeting_id', $meeting->id)
            ->latest('id')
            ->firstOrFail();
    }
}
