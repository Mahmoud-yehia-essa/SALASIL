<?php

namespace App\Channels;

use App\Models\User;
use App\Services\FcmPushService;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Laravel Notification Channel that automatically dispatches an external
 * Firebase Cloud Messaging (FCM v1) Push Notification + App Icon Badge count
 * right after the notification is stored in the user's in-app Bell inbox.
 */
class FcmChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (!($notifiable instanceof User)) {
            return;
        }

        if (!method_exists($notification, 'toArray')) {
            return;
        }

        try {
            $payload = $notification->toArray($notifiable);
            if (!is_array($payload)) {
                return;
            }

            $payload['notification_id'] = (string) ($notification->id ?? '');
            FcmPushService::sendToUser($notifiable, $payload);
        } catch (\Throwable $e) {
            // Never disrupt core business logic or database notifications if FCM fails
            Log::warning('FcmChannel send skipped: ' . $e->getMessage());
        }
    }
}
