<?php

namespace App\Notifications;

use App\Models\ActionItem;
use App\Models\ActionItemFeedback;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class ActionItemResponseNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(
        public ActionItem $actionItem,
        public ActionItemFeedback $feedback,
        public User $responder,
    ) {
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
            'title' => 'Respons action item',
            'message' => "{$this->responder->name} merespons tugas \"{$title}\" pada dokumen \"{$this->actionItem->meeting?->title}\".",
            'url' => route('meetings.show', $this->actionItem->meeting_id),
            'type' => 'action_item.response',
            'action_item_id' => $this->actionItem->id,
            'meeting_id' => $this->actionItem->meeting_id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $visible = $this->actionItem->isContentVisibleTo($notifiable instanceof User ? $notifiable : null);
        $title = $this->actionItem->titleFor($notifiable instanceof User ? $notifiable : null);
        $body = $visible ? Str::limit($this->feedback->body, 280) : ActionItem::MASKED_TITLE;

        return (new MailMessage)
            ->subject('Respons baru pada action item: '.$title)
            ->greeting('Halo '.$notifiable->name.',')
            ->line("{$this->responder->name} merespons tugas \"{$title}\" pada dokumen \"{$this->actionItem->meeting?->title}\".")
            ->line('Status respons: '.($this->feedback->response_status?->label() ?? '-'))
            ->line('Respons: '.$body)
            ->action('Buka dokumen', route('meetings.show', $this->actionItem->meeting_id));
    }
}
