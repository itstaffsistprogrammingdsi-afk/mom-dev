<?php

namespace App\Notifications;

use App\Models\Meeting;
use App\Models\MeetingComment;
use App\Notifications\Channels\PushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class MeetingCommentNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(
        public Meeting $meeting,
        public MeetingComment $comment,
        public string $reason = 'mention',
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

        if (method_exists($notifiable, 'deviceTokens')) {
            $channels[] = PushChannel::class;
        }

        return $channels;
    }

    private function title(): string
    {
        return $this->reason === 'reply' ? 'Balasan komentar dokumen' : 'Anda disebut dalam komentar';
    }

    public function toArray(object $notifiable): array
    {
        $body = mb_strimwidth($this->comment->body, 0, 240, '…');
        $anchor = $this->comment->anchor_label ? Str::limit($this->comment->anchor_label, 120, '…') : null;
        $message = "{$this->comment->author_name} · {$this->meeting->title}".($anchor ? " · {$anchor}" : '').": {$body}";

        return [
            'title' => $this->title(),
            'message' => $message,
            'url' => route('meetings.show', $this->meeting).'#komentar',
            'type' => 'meeting.comment',
            'meeting_id' => $this->meeting->id,
            'comment_id' => $this->comment->id,
            'parent_id' => $this->comment->parent_id,
            'reason' => $this->reason,
            'anchor_type' => $this->comment->anchor_type,
            'anchor_id' => $this->comment->anchor_id,
            'anchor_label' => $this->comment->anchor_label,
            'author_name' => $this->comment->author_name,
            'body' => $this->comment->body,
            'confidentiality' => $this->meeting->confidentiality?->value,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().': '.$this->meeting->title)
            ->greeting('Halo '.$notifiable->name.',')
            ->line("{$this->comment->author_name} menulis pada dokumen \"{$this->meeting->title}\".")
            ->line($this->comment->body)
            ->action('Buka komentar', route('meetings.show', $this->meeting).'#komentar');
    }

    public function toPush(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'body' => $this->comment->author_name.' · '.$this->meeting->title,
            'data' => [
                'type' => 'meeting.comment',
                'meeting_id' => $this->meeting->id,
                'comment_id' => $this->comment->id,
                'url' => route('meetings.show', $this->meeting).'#komentar',
            ],
        ];
    }
}
