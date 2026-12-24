<?php

namespace App\Notifications;

use App\Models\Meeting;
use App\Models\MeetingSignature;
use App\Notifications\Channels\PushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MeetingSignatureNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(
        public Meeting $meeting,
        public string $signerName,
        public string $role,
        public string $signedAt,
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
        $roleLabel = $this->role === MeetingSignature::ROLE_CREATOR ? 'Notulis' : 'Pemberi Persetujuan';

        return [
            'title' => 'Tanda tangan dokumen',
            'message' => "{$this->signerName} telah menandatangani \"{$this->meeting->title}\" sebagai {$roleLabel}.",
            'url' => route('meetings.show', $this->meeting).'#timeline',
            'type' => 'meeting.signature',
            'meeting_id' => $this->meeting->id,
            'actor_name' => $this->signerName,
            'role' => $this->role,
            'status' => 'signed',
            'status_label' => 'Ditandatangani',
            'signed_at' => $this->signedAt,
            'confidentiality' => $this->meeting->confidentiality?->value,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $roleLabel = $this->role === MeetingSignature::ROLE_CREATOR ? 'Notulis' : 'Pemberi Persetujuan';

        return (new MailMessage)
            ->subject('Tanda tangan dokumen: '.$this->meeting->title)
            ->greeting('Halo '.$notifiable->name.',')
            ->line("{$this->signerName} telah menandatangani \"{$this->meeting->title}\" sebagai {$roleLabel}.")
            ->action('Buka dokumen', route('meetings.show', $this->meeting));
    }

    public function toPush(object $notifiable): array
    {
        $roleLabel = $this->role === MeetingSignature::ROLE_CREATOR ? 'Notulis' : 'Pemberi Persetujuan';

        return [
            'title' => 'Tanda tangan dokumen',
            'body' => "{$this->signerName} menandatangani \"{$this->meeting->title}\" sebagai {$roleLabel}.",
            'data' => [
                'type' => 'meeting.signature',
                'meeting_id' => $this->meeting->id,
                'url' => route('meetings.show', $this->meeting).'#timeline',
                'status' => 'signed',
            ],
        ];
    }
}
