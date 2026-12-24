<?php

namespace App\Notifications;

use App\Enums\MeetingEditRequestStatus;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MeetingEditRequestReviewedNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(
        public Meeting $meeting,
        public MeetingEditRequestStatus $status,
        public User $reviewer,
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
        $title = match ($this->status) {
            MeetingEditRequestStatus::Approved => 'Akses edit disetujui',
            MeetingEditRequestStatus::Rejected => 'Permintaan akses edit ditolak',
            MeetingEditRequestStatus::Revoked => 'Akses edit dicabut',
            default => 'Status akses edit diperbarui',
        };

        $message = match ($this->status) {
            MeetingEditRequestStatus::Approved => "Anda sekarang dapat menyunting \"{$this->meeting->title}\".",
            MeetingEditRequestStatus::Rejected => "Permintaan akses edit untuk \"{$this->meeting->title}\" ditolak.",
            MeetingEditRequestStatus::Revoked => "Akses edit Anda untuk \"{$this->meeting->title}\" telah dicabut.",
            default => "Status akses edit \"{$this->meeting->title}\" diperbarui.",
        };

        return [
            'title' => $title,
            'message' => $message,
            'url' => route('meetings.show', $this->meeting),
            'type' => 'meeting.edit_request_reviewed',
            'meeting_id' => $this->meeting->id,
            'status' => $this->status->value,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->status === MeetingEditRequestStatus::Approved
                ? 'Akses edit disetujui: '.$this->meeting->title
                : 'Status akses edit: '.$this->meeting->title)
            ->greeting('Halo '.$notifiable->name.',')
            ->action('Buka dokumen', route('meetings.show', $this->meeting));

        return match ($this->status) {
            MeetingEditRequestStatus::Approved => $mail
                ->line("{$this->reviewer->name} menyetujui permintaan akses edit Anda untuk \"{$this->meeting->title}\".")
                ->line('Anda sekarang dapat menyunting dokumen tersebut selama dokumen belum difinalkan atau dikunci.'),
            MeetingEditRequestStatus::Rejected => $mail
                ->line("{$this->reviewer->name} menolak permintaan akses edit Anda untuk \"{$this->meeting->title}\"."),
            MeetingEditRequestStatus::Revoked => $mail
                ->line("{$this->reviewer->name} mencabut akses edit Anda untuk \"{$this->meeting->title}\".")
                ->line('Anda tetap dapat membaca dokumen sesuai hak akses Anda.'),
            default => $mail->line("Status akses edit \"{$this->meeting->title}\" diperbarui."),
        };
    }
}
