<?php

namespace App\Notifications\Channels;

use App\Services\Push\PushNotificationService;
use Illuminate\Notifications\Notification;

class PushChannel
{
    public function __construct(private readonly PushNotificationService $push) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toPush') || ! method_exists($notifiable, 'deviceTokens')) {
            return;
        }

        $payload = $notification->toPush($notifiable);

        if (is_array($payload)) {
            $this->push->send($notifiable, $payload);
        }
    }
}
