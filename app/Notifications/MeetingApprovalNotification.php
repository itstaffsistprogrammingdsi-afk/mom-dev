<?php

namespace App\Notifications;

use App\Enums\ApprovalStatus;
use App\Models\Meeting;
use App\Models\MeetingApproval;
use App\Notifications\Channels\PushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MeetingApprovalNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(
        public Meeting $meeting,
        public MeetingApproval $approval,
        public string $actorName,
        public ApprovalStatus $status,
        public ?string $reason,
        public string $actedAt,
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

    public function toArray(object $notifiable): array
    {
        $reasonText = filled($this->reason) ? ' Alasan: '.$this->reason : '';

        return [
            'title' => 'Persetujuan dokumen: '.$this->status->label(),
            'message' => "{$this->actorName} memberi status {$this->status->label()} untuk \"{$this->meeting->title}\".{$reasonText}",
            'url' => route('meetings.show', $this->meeting).'#approval',
            'type' => 'meeting.approval',
            'meeting_id' => $this->meeting->id,
            'approval_id' => $this->approval->id,
            'actor_name' => $this->actorName,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'reason' => $this->reason,
            'acted_at' => $this->actedAt,
            'confidentiality' => $this->meeting->confidentiality?->value,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Persetujuan dokumen: '.$this->meeting->title)
            ->greeting('Halo '.$notifiable->name.',')
            ->line("{$this->actorName} memberi status {$this->status->label()} untuk \"{$this->meeting->title}\".");

        if (filled($this->reason)) {
            $mail->line('Alasan: '.$this->reason);
        }

        return $mail->action('Buka dokumen', route('meetings.show', $this->meeting));
    }

    public function toPush(object $notifiable): array
    {
        return [
            'title' => 'Persetujuan: '.$this->status->label(),
            'body' => "{$this->actorName} · {$this->meeting->title}",
            'data' => [
                'type' => 'meeting.approval',
                'meeting_id' => $this->meeting->id,
                'approval_id' => $this->approval->id,
                'status' => $this->status->value,
                'url' => route('meetings.show', $this->meeting).'#approval',
            ],
        ];
    }
}
