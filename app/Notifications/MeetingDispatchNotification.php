<?php

namespace App\Notifications;

use App\Models\Meeting;
use App\Models\MeetingDispatch;
use App\Notifications\Channels\PushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MeetingDispatchNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(
        public Meeting $meeting,
        public MeetingDispatch $dispatch,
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
        return match ($this->dispatch->kind) {
            'direct' => 'Pesan langsung dokumen',
            'forward' => 'Dokumen diteruskan secara personal',
            default => 'Balasan komunikasi dokumen',
        };
    }

    public function toArray(object $notifiable): array
    {
        $body = mb_strimwidth($this->dispatch->body, 0, 240, '…');

        return [
            'title' => $this->title(),
            'message' => "{$this->dispatch->sender_name} · {$this->meeting->title}: {$body}",
            'url' => route('meetings.show', $this->meeting).'#komunikasi',
            'type' => 'meeting.dispatch',
            'meeting_id' => $this->meeting->id,
            'dispatch_id' => $this->dispatch->id,
            'dispatch_kind' => $this->dispatch->kind,
            'is_official' => $this->dispatch->is_official,
            'sender_name' => $this->dispatch->sender_name,
            'subject' => $this->dispatch->subject,
            'body' => $this->dispatch->body,
            'approval_id' => $this->dispatch->approval_id,
            'confidentiality' => $this->meeting->confidentiality?->value,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title().': '.$this->meeting->title)
            ->greeting('Halo '.$notifiable->name.',')
            ->line("{$this->dispatch->sender_name} mengirim pesan pada dokumen \"{$this->meeting->title}\".")
            ->line($this->dispatch->subject ?: $this->dispatch->body)
            ->action('Buka dokumen', route('meetings.show', $this->meeting).'#komunikasi');
    }

    public function toPush(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'body' => $this->dispatch->sender_name.' · '.$this->meeting->title,
            'data' => [
                'type' => 'meeting.dispatch',
                'meeting_id' => $this->meeting->id,
                'dispatch_id' => $this->dispatch->id,
                'url' => route('meetings.show', $this->meeting).'#komunikasi',
            ],
        ];
    }
}
