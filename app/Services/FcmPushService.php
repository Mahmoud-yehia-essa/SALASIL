<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserFcmToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Firebase Cloud Messaging (FCM) HTTP v1 API Push Notification Engine.
 * - Pure PHP RS256 OAuth2 JWT auth (works seamlessly on cPanel shared hosting without extra Composer packages).
 * - Automatically localizes push title/body to the recipient's locale (en / ar / ur).
 * - Automatically attaches the real-time unread bell count as external app icon Badge for iOS (APNs) & Android.
 * - Supports multi-device tokens via user_fcm_tokens + backwards-compatible users.firebase_token.
 * - Automatically prunes invalid / unregistered tokens.
 */
class FcmPushService
{
    public const ANDROID_CHANNEL_ID = 'salasil_high_importance_channel';

    /**
     * Load Firebase Service Account JSON credentials.
     */
    public static function getCredentials(): ?array
    {
        $path = config('services.fcm.credentials_path', storage_path('app/firebase/firebase-credentials.json'));
        if (!$path || !is_file($path) || !is_readable($path)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($path), true);
        if (!is_array($json) || empty($json['project_id']) || empty($json['client_email']) || empty($json['private_key'])) {
            return null;
        }

        return $json;
    }

    /**
     * Check Firebase configuration status (for Admin Panel diagnostics).
     */
    public static function status(bool $testOAuth = false): array
    {
        $creds = self::getCredentials();
        if (!$creds) {
            return [
                'configured'   => false,
                'project_id'   => null,
                'client_email' => null,
                'oauth_ok'     => false,
                'message'      => 'Firebase credentials JSON file not found at storage/app/firebase/firebase-credentials.json.',
            ];
        }

        $oauthOk = true;
        $message = 'Firebase FCM HTTP v1 is configured and ready.';
        if ($testOAuth) {
            $token = self::getAccessToken($creds);
            $oauthOk = !empty($token);
            $message = $oauthOk
                ? 'Firebase FCM HTTP v1 OAuth2 connection verified successfully.'
                : 'Credentials loaded, but OAuth2 token exchange failed. Check server internet/SSL access.';
        }

        return [
            'configured'   => true,
            'project_id'   => $creds['project_id'],
            'client_email' => $creds['client_email'],
            'oauth_ok'     => $oauthOk,
            'message'      => $message,
        ];
    }

    /**
     * Register / update a device FCM token for a user.
     */
    public static function registerToken(
        User $user,
        string $token,
        ?string $platform = null,
        ?string $appType = null,
        ?string $deviceName = null
    ): void {
        $token = trim($token);
        if ($token === '' || strlen($token) < 20) {
            return;
        }

        // Keep legacy column synced for backwards compatibility
        if ($user->firebase_token !== $token) {
            $user->firebase_token = $token;
            $user->save();
        }

        try {
            if (!Schema::hasTable('user_fcm_tokens')) {
                return;
            }

            $platform = strtolower(trim((string) ($platform ?: 'unknown')));
            if (!in_array($platform, ['android', 'ios', 'web', 'unknown'], true)) {
                $platform = 'unknown';
            }

            $appType = strtolower(trim((string) ($appType ?: ($user->role === 'driver' ? 'driver' : 'customer'))));
            if (!in_array($appType, ['customer', 'driver', 'unknown'], true)) {
                $appType = $user->role === 'driver' ? 'driver' : 'customer';
            }

            $hash = hash('sha256', $token);

            UserFcmToken::updateOrCreate(
                ['token_hash' => $hash],
                [
                    'user_id'      => $user->id,
                    'token'        => $token,
                    'platform'     => $platform,
                    'app_type'     => $appType,
                    'device_name'  => $deviceName ? mb_substr(trim($deviceName), 0, 150) : null,
                    'last_used_at' => now(),
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('FCM registerToken skipped: ' . $e->getMessage());
        }
    }

    /**
     * Remove a device FCM token (e.g. on logout).
     */
    public static function removeToken(?User $user = null, ?string $token = null): void
    {
        $token = $token ? trim($token) : null;

        try {
            if (Schema::hasTable('user_fcm_tokens')) {
                if ($token) {
                    UserFcmToken::where('token_hash', hash('sha256', $token))->delete();
                } elseif ($user) {
                    UserFcmToken::where('user_id', $user->id)->delete();
                }
            }
        } catch (\Throwable $e) {
            Log::warning('FCM removeToken error: ' . $e->getMessage());
        }

        if ($user) {
            if (!$token || $user->firebase_token === $token) {
                $user->firebase_token = null;
                $user->save();
            }
        }
    }

    /**
     * Collect all unique active FCM tokens for a given user.
     */
    public static function getTokensForUser(User $user): array
    {
        $tokens = [];

        try {
            if (Schema::hasTable('user_fcm_tokens')) {
                $rows = UserFcmToken::where('user_id', $user->id)
                    ->orderByDesc('last_used_at')
                    ->pluck('token')
                    ->all();
                foreach ($rows as $t) {
                    $t = trim((string) $t);
                    if ($t !== '' && strlen($t) >= 20) {
                        $tokens[$t] = $t;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Fallback to users.firebase_token
        }

        if (!empty($user->firebase_token)) {
            $t = trim((string) $user->firebase_token);
            if ($t !== '' && strlen($t) >= 20) {
                $tokens[$t] = $t;
            }
        }

        return array_values($tokens);
    }

    /**
     * Compute real-time unread bell notifications count for external app icon Badge.
     */
    public static function getUnreadCountForUser(int $userId): int
    {
        try {
            return (int) DB::table('notifications')
                ->where('notifiable_id', $userId)
                ->whereNull('read_at')
                ->count();
        } catch (\Throwable $e) {
            return 1;
        }
    }

    /**
     * Send push notification by user ID (safe wrapper for direct DB::table('notifications') sites).
     */
    public static function sendToUserId(int $userId, array $payload): array
    {
        if ($userId <= 0) {
            return ['sent' => 0, 'failed' => 0];
        }

        $user = User::find($userId);
        if (!$user) {
            return ['sent' => 0, 'failed' => 0];
        }

        return self::sendToUser($user, $payload);
    }

    /**
     * Send an FCM HTTP v1 push notification to all registered devices of a User.
     *
     * @return array{sent: int, failed: int, badge: int}
     */
    public static function sendToUser(User $user, array $payload): array
    {
        $tokens = self::getTokensForUser($user);
        $unreadCount = self::getUnreadCountForUser($user->id);
        $badgeCount = max(1, $unreadCount);

        if (empty($tokens)) {
            return ['sent' => 0, 'failed' => 0, 'badge' => $badgeCount];
        }

        $creds = self::getCredentials();
        if (!$creds) {
            return ['sent' => 0, 'failed' => count($tokens), 'badge' => $badgeCount];
        }

        $accessToken = self::getAccessToken($creds);
        if (!$accessToken) {
            return ['sent' => 0, 'failed' => count($tokens), 'badge' => $badgeCount];
        }

        // Resolve multilingual title & body based on user's saved locale
        $titleEn = (string) ($payload['title_en'] ?? $payload['title'] ?? 'SALASIL Notification');
        $bodyEn  = (string) ($payload['body_en'] ?? $payload['body'] ?? '');

        $titleAr = $payload['title_ar'] ?? null;
        $bodyAr  = $payload['body_ar'] ?? null;
        $titleUr = $payload['title_ur'] ?? null;
        $bodyUr  = $payload['body_ur'] ?? null;

        if ($titleAr === null || $bodyAr === null) {
            [$autoTitleAr, $autoBodyAr] = NotificationTranslator::translate($titleEn, $bodyEn);
            $titleAr = $titleAr ?? $autoTitleAr;
            $bodyAr  = $bodyAr ?? $autoBodyAr;
        }
        if ($titleUr === null || $bodyUr === null) {
            [$autoTitleUr, $autoBodyUr] = NotificationTranslator::translateUrdu($titleEn, $bodyEn);
            $titleUr = $titleUr ?? $autoTitleUr;
            $bodyUr  = $bodyUr ?? $autoBodyUr;
        }

        $locale = strtolower(trim((string) ($user->locale ?? 'en')));
        if (str_starts_with($locale, 'ar')) {
            $displayTitle = $titleAr ?: $titleEn;
            $displayBody  = $bodyAr ?: $bodyEn;
        } elseif (str_starts_with($locale, 'ur')) {
            $displayTitle = $titleUr ?: $titleEn;
            $displayBody  = $bodyUr ?: $bodyEn;
        } else {
            $displayTitle = $titleEn;
            $displayBody  = $bodyEn;
        }

        // FCM data values MUST all be strings
        $data = [
            'click_action'    => 'FLUTTER_NOTIFICATION_CLICK',
            'type'            => (string) ($payload['type'] ?? 'system'),
            'reference_id'    => (string) ($payload['reference_id'] ?? ''),
            'action_route'    => (string) ($payload['action_route'] ?? '/notifications_screen'),
            'notification_id' => (string) ($payload['notification_id'] ?? ''),
            'badge'           => (string) $badgeCount,
            'unread_count'    => (string) $unreadCount,
            'title_en'        => mb_substr($titleEn, 0, 240),
            'body_en'         => mb_substr($bodyEn, 0, 500),
            'title_ar'        => mb_substr((string) $titleAr, 0, 240),
            'body_ar'         => mb_substr((string) $bodyAr, 0, 500),
            'title_ur'        => mb_substr((string) $titleUr, 0, 240),
            'body_ur'         => mb_substr((string) $bodyUr, 0, 500),
        ];

        if (!empty($payload['metadata'])) {
            $metaJson = is_string($payload['metadata'])
                ? $payload['metadata']
                : json_encode($payload['metadata'], JSON_UNESCAPED_UNICODE);
            if ($metaJson && strlen($metaJson) <= 1500) {
                $data['metadata'] = $metaJson;
            }
        }

        $endpoint = "https://fcm.googleapis.com/v1/projects/{$creds['project_id']}/messages:send";
        $sent = 0;
        $failed = 0;

        foreach ($tokens as $deviceToken) {
            $message = [
                'message' => [
                    'token'        => $deviceToken,
                    'notification' => [
                        'title' => $displayTitle,
                        'body'  => $displayBody,
                    ],
                    'data'    => $data,
                    'android' => [
                        'priority'     => 'HIGH',
                        'notification' => [
                            'channel_id'              => self::ANDROID_CHANNEL_ID,
                            'sound'                   => 'default',
                            'notification_count'      => $badgeCount,
                            'default_vibrate_timings' => true,
                            'click_action'            => 'FLUTTER_NOTIFICATION_CLICK',
                        ],
                    ],
                    'apns' => [
                        'headers' => [
                            'apns-priority'  => '10',
                            'apns-push-type' => 'alert',
                        ],
                        'payload' => [
                            'aps' => [
                                'alert' => [
                                    'title' => $displayTitle,
                                    'body'  => $displayBody,
                                ],
                                'sound'           => 'default',
                                'badge'           => $badgeCount,
                                'mutable-content' => 1,
                            ],
                        ],
                    ],
                ],
            ];

            try {
                $response = Http::withToken($accessToken)
                    ->timeout(8)
                    ->connectTimeout(5)
                    ->acceptJson()
                    ->post($endpoint, $message);

                if ($response->successful()) {
                    $sent++;
                } else {
                    $failed++;
                    $respJson = $response->json();
                    $errorStatus = $respJson['error']['status'] ?? '';
                    $errorMsg    = $respJson['error']['message'] ?? $response->body();
                    $fcmCode     = '';
                    foreach (($respJson['error']['details'] ?? []) as $detail) {
                        if (!empty($detail['errorCode'])) {
                            $fcmCode = $detail['errorCode'];
                        }
                    }

                    // Automatically remove stale / uninstalled device tokens
                    if (
                        in_array($fcmCode, ['UNREGISTERED', 'INVALID_ARGUMENT'], true)
                        || in_array($errorStatus, ['NOT_FOUND', 'UNREGISTERED'], true)
                        || str_contains(strtolower((string) $errorMsg), 'not a valid fcm registration token')
                    ) {
                        self::removeToken($user, $deviceToken);
                    }

                    Log::warning("FCM v1 send failed for user #{$user->id}: [{$response->status()}] {$fcmCode} {$errorMsg}");
                }
            } catch (\Throwable $e) {
                $failed++;
                Log::warning("FCM v1 exception for user #{$user->id}: " . $e->getMessage());
            }
        }

        return ['sent' => $sent, 'failed' => $failed, 'badge' => $badgeCount];
    }

    /**
     * Obtain a Google OAuth2 Bearer access token for FCM v1 using RS256 Service Account JWT.
     */
    public static function getAccessToken(array $creds): ?string
    {
        $cacheKey = 'fcm_v1_oauth_token_' . md5($creds['project_id'] . '|' . $creds['client_email']);

        $cached = null;
        try {
            $cached = Cache::store('file')->get($cacheKey);
        } catch (\Throwable $e) {}
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $now = time();
            $header = self::base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claim  = self::base64UrlEncode(json_encode([
                'iss'   => $creds['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud'   => $creds['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                'iat'   => $now,
                'exp'   => $now + 3600,
            ]));

            $signingInput = $header . '.' . $claim;
            $signature = '';
            $privateKey = openssl_pkey_get_private($creds['private_key']);
            if ($privateKey === false) {
                Log::error('FCM v1: Invalid OpenSSL private key in credentials JSON.');
                return null;
            }

            $ok = openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);
            if (!$ok) {
                Log::error('FCM v1: openssl_sign failed.');
                return null;
            }

            $jwt = $signingInput . '.' . self::base64UrlEncode($signature);

            $tokenUri = $creds['token_uri'] ?? 'https://oauth2.googleapis.com/token';
            $resp = Http::asForm()
                ->timeout(8)
                ->connectTimeout(5)
                ->post($tokenUri, [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion'  => $jwt,
                ]);

            if (!$resp->successful()) {
                Log::error('FCM v1 OAuth2 failed: ' . $resp->status() . ' ' . $resp->body());
                return null;
            }

            $accessToken = $resp->json('access_token');
            $expiresIn   = (int) ($resp->json('expires_in') ?? 3600);

            if (is_string($accessToken) && $accessToken !== '') {
                try {
                    Cache::store('file')->put($cacheKey, $accessToken, max(300, $expiresIn - 300));
                } catch (\Throwable $e) {}
                return $accessToken;
            }
        } catch (\Throwable $e) {
            Log::error('FCM v1 OAuth2 exception: ' . $e->getMessage());
        }

        return null;
    }

    protected static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
