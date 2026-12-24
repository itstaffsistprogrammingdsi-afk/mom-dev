<?php

namespace Tests\Feature;

use App\Enums\Confidentiality;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\MeetingFinalizedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_a_notification_marks_it_read_and_redirects_to_its_target(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $user->notifyNow(new MeetingFinalizedNotification($meeting));

        $notification = $user->notifications()->firstOrFail();

        $this->actingAs($user)
            ->post(route('notifications.read', $notification->id))
            ->assertRedirect(route('meetings.show', $meeting));

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_unread_count_endpoint_returns_current_count_after_reading_notifications(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $user->notifyNow(new MeetingFinalizedNotification($meeting));
        $notification = $user->notifications()->firstOrFail();

        $this->actingAs($user)
            ->getJson(route('notifications.unread-count'))
            ->assertOk()
            ->assertJson(['unread' => 1]);

        $notification->markAsRead();

        $this->actingAs($user)
            ->getJson(route('notifications.unread-count'))
            ->assertOk()
            ->assertJson(['unread' => 0]);
    }

    public function test_shared_unread_count_is_not_cached_after_a_new_notification(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('notifications.unread', 0));

        $user->notifyNow(new MeetingFinalizedNotification($meeting));

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('notifications.unread', 1));
    }

    public function test_notification_queue_uses_configured_queue(): void
    {
        $user = User::factory()->create(['role' => 'notulis']);
        $meeting = Meeting::factory()->create([
            'created_by' => $user->id,
            'confidentiality' => Confidentiality::Open->value,
        ]);

        Config::set('queue.notification_queue', 'default');

        $this->assertSame('default', (new MeetingFinalizedNotification($meeting))->queue);
    }
}
