<?php

namespace App\Notifications;

use App\Models\Meeting;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MeetingEditRequestedNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(
        public Meeting $meeting,
        public User $requester,
    ) {
        $this->onQueue(config('queue.notification_queue', 'default'));
    }

    public function via(object $notifiable): array
    {
        $channels = [];

        if (! method_exists($notifiable, 'wantsInAppNotifications') || $notifiable->wantsInAppNotifications('meeting')) {
            $channels[] = 'database';
        }

        if (method_exists($notifiable, 'wantsEmailNotifications') && $notifiable->wantsEmailNotifications('meeting')) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Permintaan akses edit',
            'message' => "{$this->requester->name} meminta akses edit untuk \"{$this->meeting->title}\".",
            'url' => route('meetings.show', $this->meeting),
            'type' => 'meeting.edit_requested',
            'meeting_id' => $this->meeting->id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Permintaan akses edit: '.$this->meeting->title)
            ->greeting('Halo '.$notifiable->name.',')
            ->line("{$this->requester->name} meminta izin untuk menyunting dokumen \"{$this->meeting->title}\".")
            ->line('Buka dokumen untuk menyetujui atau menolak permintaan tersebut.')
            ->action('Buka dokumen', route('meetings.show', $this->meeting));
    }
}
