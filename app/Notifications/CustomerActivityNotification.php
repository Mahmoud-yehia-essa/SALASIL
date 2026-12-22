<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class CustomerActivityNotification extends Notification
{
    use Queueable;

    public $payload;

    /**
     * Create a new notification instance.
     */
    public function __construct(array $payload)
    {
        $this->payload = $payload;
    }

    public function via(object $notifiable): array
    {
        return ['database', \App\Channels\FcmChannel::class];
    }

    public function toArray(object $notifiable): array
    {
        $title = $this->payload['title'] ?? 'Notification';
        $body  = $this->payload['body'] ?? '';
        [$autoTitleAr, $autoBodyAr] = \App\Services\NotificationTranslator::translate($title, $body);
        [$autoTitleUr, $autoBodyUr] = \App\Services\NotificationTranslator::translateUrdu($title, $body);

        return [
            'title'        => $title,
            'body'         => $body,
            'title_en'     => $this->payload['title_en'] ?? $title,
            'body_en'      => $this->payload['body_en'] ?? $body,
            'title_ar'     => $this->payload['title_ar'] ?? $autoTitleAr,
            'body_ar'      => $this->payload['body_ar'] ?? $autoBodyAr,
            'title_ur'     => $this->payload['title_ur'] ?? $autoTitleUr,
            'body_ur'      => $this->payload['body_ur'] ?? $autoBodyUr,
            'type'         => $this->payload['type'] ?? 'system',
            'reference_id' => $this->payload['reference_id'] ?? null,
            'action_route' => $this->payload['action_route'] ?? null,
            'metadata'     => $this->payload['metadata'] ?? null,
        ];
    }
}
