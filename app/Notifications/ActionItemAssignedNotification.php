<?php

namespace App\Notifications;

use App\Models\ActionItem;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ActionItemAssignedNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public ActionItem $actionItem)
    {
        $this->onQueue(config('queue.notification_queue', 'default'));
    }

    public function via(object $notifiable): array
    {
        $channels = [];

        if (! method_exists($notifiable, 'wantsInAppNotifications') || $notifiable->wantsInAppNotifications('action_item')) {
            $channels[] = 'database';
        }

        if (method_exists($notifiable, 'wantsEmailNotifications') && $notifiable->wantsEmailNotifications('action_item')) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    public function toArray(object $notifiable): array
    {
        $title = $this->actionItem->titleFor($notifiable instanceof User ? $notifiable : null);

        return [
            'title' => 'Action item baru',
            'message' => "Anda mendapat tugas \"{$title}\" dari notulen \"{$this->actionItem->meeting?->title}\".",
            'priority' => $this->actionItem->priority?->value,
            'url' => route('action-items.index'),
            'type' => 'action_item.assigned',
            'action_item_id' => $this->actionItem->id,
            'meeting_id' => $this->actionItem->meeting_id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $due = $this->actionItem->due_date?->format('d M Y') ?? 'belum ditentukan';
        $title = $this->actionItem->titleFor($notifiable instanceof User ? $notifiable : null);

        return (new MailMessage)
            ->subject('Action item baru: '.$title)
            ->greeting('Halo '.$notifiable->name.',')
            ->line("Anda ditetapkan sebagai PIC untuk \"{$title}\".")
            ->line('Notulen: '.($this->actionItem->meeting?->title ?? '-'))
            ->line('Tenggat: '.$due)
            ->line('Prioritas: '.($this->actionItem->priority?->label() ?? '-'))
            ->action('Lihat action item', route('action-items.index'));
    }
}
