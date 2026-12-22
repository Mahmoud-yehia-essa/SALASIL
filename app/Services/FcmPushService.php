<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserFcmToken;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Firebase Cloud Messaging (FCM) HTTP v1 API Push Notification Engine.
 * - Pure PHP RS256 OAuth2 JWT auth (works seamlessly on cPanel shared hosting without extra Composer packages).
 * - Self-healing schema (`ensureSchema`) auto-creates `user_fcm_tokens` and `push_notification_logs` on cPanel without SSH.
 * - Automatically localizes push title/body to each device's active locale (en / ar / ur).
 * - Automatically attaches the real-time unread bell count as external app icon Badge for iOS (APNs) & Android.
 * - Supports multi-device tokens via user_fcm_tokens + backwards-compatible users.firebase_token.
 * - Automatically prunes invalid / unregistered tokens.
 */
class FcmPushService
{
    public const ANDROID_CHANNEL_ID = 'salasil_high_importance_channel';

    protected static bool $schemaChecked = false;

    /**
     * Self-heal required FCM tables/columns so cPanel deployments work immediately without running artisan migrate.
     */
    public static function ensureSchema(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;

        try {
            if (!Schema::hasTable('user_fcm_tokens')) {
                Schema::create('user_fcm_tokens', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('user_id')->index();
                    $table->string('token', 512);
                    $table->char('token_hash', 64)->unique();
                    $table->string('platform', 20)->default('unknown')->index();
                    $table->string('app_type', 20)->default('unknown')->index();
                    $table->string('locale', 10)->nullable();
                    $table->string('device_name', 150)->nullable();
                    $table->timestamp('last_used_at')->nullable();
                    $table->timestamps();
                });
            } elseif (!Schema::hasColumn('user_fcm_tokens', 'locale')) {
                Schema::table('user_fcm_tokens', function (Blueprint $table) {
                    $table->string('locale', 10)->nullable()->after('app_type');
                });
            }

            if (!Schema::hasTable('push_notification_logs')) {
                Schema::create('push_notification_logs', function (Blueprint $table) {
                    $table->id();
                    $table->string('title_en', 255);
                    $table->string('title_ar', 255)->nullable();
                    $table->string('title_ur', 255)->nullable();
                    $table->text('body_en');
                    $table->text('body_ar')->nullable();
                    $table->text('body_ur')->nullable();
                    $table->string('type', 40)->default('system')->index();
                    $table->string('target_audience', 32)->default('all')->index();
                    $table->unsignedBigInteger('target_user_id')->nullable()->index();
                    $table->string('action_route', 120)->nullable();
                    $table->boolean('saved_to_bell')->default(true);
                    $table->unsignedInteger('total_recipients')->default(0);
                    $table->unsignedInteger('fcm_sent_count')->default(0);
                    $table->unsignedInteger('fcm_failed_count')->default(0);
                    $table->unsignedBigInteger('sent_by')->nullable();
                    $table->timestamps();
                });
            }
        } catch (\Throwable $e) {
            Log::warning('FCM ensureSchema skipped: ' . $e->getMessage());
        }
    }

    /**
     * Validate a decoded Firebase Service Account JSON array.
     */
    protected static function normalizeCredentialsArray(?array $json): ?array
    {
        if (!is_array($json) || empty($json['project_id']) || empty($json['client_email']) || empty($json['private_key'])) {
            return null;
        }

        $json['private_key'] = str_replace('\\n', "\n", (string) $json['private_key']);
        return $json;
    }

    /**
     * Load Firebase Service Account JSON credentials from env vars or file paths.
     */
    public static function getCredentials(): ?array
    {
        // 1. Direct JSON or Base64 JSON in .env (convenient for cPanel / Docker)
        $rawEnvJson = env('FIREBASE_CREDENTIALS_JSON');
        if (is_string($rawEnvJson) && trim($rawEnvJson) !== '') {
            $parsed = self::normalizeCredentialsArray(json_decode(trim($rawEnvJson), true));
            if ($parsed) {
                return $parsed;
            }
        }

        $b64Env = env('FIREBASE_CREDENTIALS_BASE64');
        if (is_string($b64Env) && trim($b64Env) !== '') {
            $decoded = base64_decode(trim($b64Env), true);
            if (is_string($decoded) && $decoded !== '') {
                $parsed = self::normalizeCredentialsArray(json_decode($decoded, true));
                if ($parsed) {
                    return $parsed;
                }
            }
        }

        // 2. Individual env variables
        $envProject = env('FIREBASE_PROJECT_ID');
        $envEmail   = env('FIREBASE_CLIENT_EMAIL');
        $envKey     = env('FIREBASE_PRIVATE_KEY');
        if ($envProject && $envEmail && $envKey) {
            $parsed = self::normalizeCredentialsArray([
                'project_id'   => trim((string) $envProject),
                'client_email' => trim((string) $envEmail),
                'private_key'  => (string) $envKey,
                'token_uri'    => env('FIREBASE_TOKEN_URI', 'https://oauth2.googleapis.com/token'),
            ]);
            if ($parsed) {
                return $parsed;
            }
        }

        // 3. File paths inside storage/app/firebase/
        $candidatePaths = array_unique(array_filter([
            config('services.fcm.credentials_path'),
            storage_path('app/firebase/firebase-credentials.json'),
            base_path('storage/app/firebase/firebase-credentials.json'),
        ]));

        foreach ($candidatePaths as $path) {
            if (is_string($path) && is_file($path) && is_readable($path)) {
                $parsed = self::normalizeCredentialsArray(json_decode((string) file_get_contents($path), true));
                if ($parsed) {
                    return $parsed;
                }
            }
        }

        return null;
    }

    /**
     * Validate and store a Firebase Service Account JSON file securely in storage/app/firebase/firebase-credentials.json.
     */
    public static function saveCredentialsJson(string $rawJson): array
    {
        $decoded = json_decode(trim($rawJson), true);
        $creds = self::normalizeCredentialsArray(is_array($decoded) ? $decoded : null);
        if (!$creds) {
            return [
                'ok'      => false,
                'message' => 'Invalid Firebase Service Account JSON. It must contain project_id, client_email, and private_key.',
            ];
        }

        $pkey = @openssl_pkey_get_private($creds['private_key']);
        if ($pkey === false) {
            return [
                'ok'      => false,
                'message' => 'The private_key inside the JSON could not be parsed by OpenSSL. Please upload the original Firebase Service Account JSON file.',
            ];
        }

        $targetPath = config('services.fcm.credentials_path') ?: storage_path('app/firebase/firebase-credentials.json');
        $dir = dirname($targetPath);
        if (!File::isDirectory($dir)) {
            File::makeDirectory($dir, 0750, true, true);
        }

        // Block any accidental web access if storage were ever web-exposed
        $htaccess = $dir . DIRECTORY_SEPARATOR . '.htaccess';
        if (!File::exists($htaccess)) {
            @file_put_contents($htaccess, "Order deny,allow\nDeny from all\n");
        }

        file_put_contents($targetPath, json_encode($creds, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        @chmod($targetPath, 0600);

        $cacheKey = 'fcm_v1_oauth_token_' . md5($creds['project_id'] . '|' . $creds['client_email']);
        try {
            Cache::store('file')->forget($cacheKey);
        } catch (\Throwable $e) {}

        $status = self::status(true);
        return [
            'ok'      => !empty($status['configured']) && !empty($status['oauth_ok']),
            'status'  => $status,
            'message' => $status['message'] ?? 'Credentials saved.',
        ];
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
                'message'      => 'Firebase Service Account JSON is missing on this server (storage/app/firebase/firebase-credentials.json). Upload it below to activate push notifications.',
            ];
        }

        $oauthOk = true;
        $message = 'Firebase FCM HTTP v1 is configured and ready.';
        if ($testOAuth) {
            $token = self::getAccessToken($creds);
            $oauthOk = !empty($token);
            $message = $oauthOk
                ? 'Firebase FCM HTTP v1 OAuth2 connection verified successfully (' . $creds['project_id'] . ').'
                : 'Credentials loaded, but Google OAuth2 token exchange failed. Check server internet/SSL access.';
        }

        return [
            'configured'   => true,
            'project_id'   => $creds['project_id'],
            'client_email' => $creds['client_email'],
            'oauth_ok'     => $oauthOk,
            'message'      => $message,
        ];
    }

    protected static function normalizeLocale(?string $locale): ?string
    {
        if (!$locale) {
            return null;
        }
        $clean = strtolower(trim($locale));
        if (str_starts_with($clean, 'ar')) {
            return 'ar';
        }
        if (str_starts_with($clean, 'ur')) {
            return 'ur';
        }
        if (str_starts_with($clean, 'en')) {
            return 'en';
        }
        return null;
    }

    /**
     * Register / update a device FCM token for a user.
     * Deduplicates tokens per physical device (`device_name` / `previous_token`) so a single
     * phone never accumulates multiple active tokens that deliver duplicate pushes.
     */
    public static function registerToken(
        User $user,
        string $token,
        ?string $platform = null,
        ?string $appType = null,
        ?string $deviceName = null,
        ?string $locale = null,
        ?string $previousToken = null
    ): void {
        $token = trim($token);
        if ($token === '' || strlen($token) < 20) {
            return;
        }

        self::ensureSchema();
        $normLocale = self::normalizeLocale($locale);
        $cleanDeviceName = $deviceName ? mb_substr(trim($deviceName), 0, 150) : null;
        $cleanPrevToken  = $previousToken ? trim($previousToken) : null;

        $userDirty = false;
        if ($user->firebase_token !== $token) {
            $user->firebase_token = $token;
            $userDirty = true;
        }
        if ($normLocale && Schema::hasColumn('users', 'locale') && $user->locale !== $normLocale) {
            $user->locale = $normLocale;
            $userDirty = true;
        }
        if ($userDirty) {
            try {
                $user->save();
            } catch (\Throwable $e) {}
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

            // 1. Explicitly drop previous rotated token for this device if provided
            if ($cleanPrevToken && $cleanPrevToken !== $token && strlen($cleanPrevToken) >= 20) {
                UserFcmToken::where('token_hash', hash('sha256', $cleanPrevToken))->delete();
            }

            // 2. Replace any older token belonging to the EXACT SAME device installation ID
            //    (and prune legacy null-device rows for the same user+platform+app_type that cause duplicate pushes on iOS/Android)
            if ($cleanDeviceName) {
                UserFcmToken::where('user_id', $user->id)
                    ->where('platform', $platform)
                    ->where('app_type', $appType)
                    ->where('token_hash', '!=', $hash)
                    ->where(function ($q) use ($cleanDeviceName) {
                        $q->where('device_name', $cleanDeviceName)
                          ->orWhereNull('device_name')
                          ->orWhere('device_name', '');
                    })
                    ->delete();
            }

            $attrs = [
                'user_id'      => $user->id,
                'token'        => $token,
                'platform'     => $platform,
                'app_type'     => $appType,
                'device_name'  => $cleanDeviceName,
                'last_used_at' => now(),
            ];
            if (Schema::hasColumn('user_fcm_tokens', 'locale')) {
                $attrs['locale'] = $normLocale ?: (self::normalizeLocale($user->locale ?? null) ?: 'en');
            }

            UserFcmToken::updateOrCreate(['token_hash' => $hash], $attrs);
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
        self::ensureSchema();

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
                try {
                    $user->save();
                } catch (\Throwable $e) {}
            }
        }
    }

    /**
     * Collect all unique active FCM tokens (with per-device locale) for a given user.
     * Prevents cross-app duplicates and never appends a stale legacy users.firebase_token
     * when active rows already exist in user_fcm_tokens.
     *
     * @return array<int, array{token: string, locale: string}>
     */
    public static function getDeviceEntriesForUser(User $user): array
    {
        self::ensureSchema();
        $fallbackLocale = self::normalizeLocale($user->locale ?? null) ?: 'en';
        $expectedAppType = ($user->role === 'driver') ? 'driver' : 'customer';
        $entries = [];
        $seenDeviceKeys = [];

        try {
            if (Schema::hasTable('user_fcm_tokens')) {
                $hasLocaleCol = Schema::hasColumn('user_fcm_tokens', 'locale');
                $cols = $hasLocaleCol
                    ? ['token', 'locale', 'platform', 'app_type', 'device_name']
                    : ['token', 'platform', 'app_type', 'device_name'];
                $rows = UserFcmToken::where('user_id', $user->id)
                    ->where(function ($q) use ($expectedAppType) {
                        $q->where('app_type', $expectedAppType)
                          ->orWhere('app_type', 'unknown')
                          ->orWhereNull('app_type');
                    })
                    ->orderByDesc('last_used_at')
                    ->orderByDesc('id')
                    ->get($cols);
                foreach ($rows as $row) {
                    $t = trim((string) $row->token);
                    if ($t === '' || strlen($t) < 20) {
                        continue;
                    }
                    // If multiple rows ever share the same device_name, only send to the newest one
                    $devName = trim((string) ($row->device_name ?? ''));
                    if ($devName !== '') {
                        $devKey = ($row->platform ?? 'unknown') . '|' . ($row->app_type ?? 'unknown') . '|' . $devName;
                        if (isset($seenDeviceKeys[$devKey])) {
                            continue;
                        }
                        $seenDeviceKeys[$devKey] = true;
                    }
                    $loc = $hasLocaleCol ? (self::normalizeLocale($row->locale ?? null) ?: $fallbackLocale) : $fallbackLocale;
                    $entries[$t] = ['token' => $t, 'locale' => $loc];
                }
            }
        } catch (\Throwable $e) {
            // Fallback to users.firebase_token
        }

        // Only fall back to legacy users.firebase_token if user_fcm_tokens has NO rows for this user
        if (empty($entries) && !empty($user->firebase_token)) {
            $t = trim((string) $user->firebase_token);
            if ($t !== '' && strlen($t) >= 20) {
                $entries[$t] = ['token' => $t, 'locale' => $fallbackLocale];
            }
        }

        return array_values($entries);
    }

    /**
     * Collect all unique active FCM token strings for a given user.
     */
    public static function getTokensForUser(User $user): array
    {
        return array_map(fn (array $entry) => $entry['token'], self::getDeviceEntriesForUser($user));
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
            return ['sent' => 0, 'failed' => 0, 'no_tokens' => true];
        }

        $user = User::find($userId);
        if (!$user) {
            return ['sent' => 0, 'failed' => 0, 'no_tokens' => true];
        }

        return self::sendToUser($user, $payload);
    }

    /**
     * Send an FCM HTTP v1 push notification to all registered devices of a User.
     *
     * @return array{sent: int, failed: int, badge: int, no_tokens?: bool, last_error?: string|null}
     */
    public static function sendToUser(User $user, array $payload): array
    {
        $deviceEntries = self::getDeviceEntriesForUser($user);
        $unreadCount = self::getUnreadCountForUser($user->id);
        $badgeCount = max(1, $unreadCount);

        if (empty($deviceEntries)) {
            return ['sent' => 0, 'failed' => 0, 'badge' => $badgeCount, 'no_tokens' => true, 'last_error' => null];
        }

        $creds = self::getCredentials();
        if (!$creds) {
            return [
                'sent'       => 0,
                'failed'     => count($deviceEntries),
                'badge'      => $badgeCount,
                'no_tokens'  => false,
                'last_error' => 'Firebase Service Account JSON is missing on server.',
            ];
        }

        $accessToken = self::getAccessToken($creds);
        if (!$accessToken) {
            return [
                'sent'       => 0,
                'failed'     => count($deviceEntries),
                'badge'      => $badgeCount,
                'no_tokens'  => false,
                'last_error' => 'Google OAuth2 token exchange failed.',
            ];
        }

        // Resolve multilingual title & body
        $titleEn = (string) ($payload['title_en'] ?? $payload['title'] ?? 'SALASIL Notification');
        $bodyEn  = (string) ($payload['body_en'] ?? $payload['body'] ?? '');

        // Build deterministic collapse ID (used for server dedup + iOS apns-collapse-id + Android notification tag)
        $rawNotifId = trim((string) ($payload['notification_id'] ?? ''));
        if ($rawNotifId !== '') {
            $collapseId = substr(preg_replace('/[^a-zA-Z0-9_-]/', '', $rawNotifId) ?: hash('sha256', $rawNotifId), 0, 60);
        } else {
            $collapseId = 'sl_' . substr(hash('sha256', $user->id . '|' . ($payload['type'] ?? 'system') . '|' . $titleEn . '|' . $bodyEn), 0, 32);
        }

        // Server-side 12-second idempotency guard: prevent accidental double-dispatch of the exact same notification
        try {
            $dedupCacheKey = 'fcm_send_dedup_' . hash('sha256', $user->id . '|' . $collapseId);
            if (!Cache::store('file')->add($dedupCacheKey, 1, 12)) {
                return [
                    'sent'         => 0,
                    'failed'       => 0,
                    'badge'        => $badgeCount,
                    'no_tokens'    => false,
                    'deduplicated' => true,
                    'last_error'   => null,
                ];
            }
        } catch (\Throwable $e) {}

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

        // FCM data values MUST all be strings
        $data = [
            'click_action'    => 'FLUTTER_NOTIFICATION_CLICK',
            'type'            => (string) ($payload['type'] ?? 'system'),
            'category'        => (string) ($payload['type'] ?? 'system'),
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
            $metaArr = is_array($payload['metadata']) ? $payload['metadata'] : null;
            if ($metaArr) {
                if (!empty($metaArr['order_id'])) {
                    $data['order_id'] = (string) $metaArr['order_id'];
                }
                if (!empty($metaArr['request_id'])) {
                    $data['request_id'] = (string) $metaArr['request_id'];
                }
                if (!empty($metaArr['invitation_id'])) {
                    $data['invitation_id'] = (string) $metaArr['invitation_id'];
                }
            }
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
        $lastError = null;

        foreach ($deviceEntries as $entry) {
            $deviceToken = $entry['token'];
            $locale = $entry['locale'] ?? 'en';

            if ($locale === 'ar') {
                $displayTitle = $titleAr ?: $titleEn;
                $displayBody  = $bodyAr ?: $bodyEn;
            } elseif ($locale === 'ur') {
                $displayTitle = $titleUr ?: $titleEn;
                $displayBody  = $bodyUr ?: $bodyEn;
            } else {
                $displayTitle = $titleEn;
                $displayBody  = $bodyEn;
            }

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
                            'tag'                     => $collapseId,
                            'sound'                   => 'default',
                            'notification_count'      => $badgeCount,
                            'default_vibrate_timings' => true,
                            'click_action'            => 'FLUTTER_NOTIFICATION_CLICK',
                        ],
                    ],
                    'apns' => [
                        'headers' => [
                            'apns-priority'    => '10',
                            'apns-push-type'   => 'alert',
                            'apns-collapse-id' => $collapseId,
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

                    $lastError = trim("{$fcmCode} {$errorMsg}");

                    // Automatically remove stale / uninstalled device tokens (do NOT delete valid tokens on APNs auth errors)
                    $lowerErr = strtolower((string) $errorMsg);
                    $isApnsServerConfigIssue = str_contains($lowerErr, 'apns')
                        || str_contains($lowerErr, 'auth error from apns')
                        || $fcmCode === 'THIRD_PARTY_AUTH_ERROR';

                    if (
                        !$isApnsServerConfigIssue
                        && (
                            in_array($fcmCode, ['UNREGISTERED'], true)
                            || in_array($errorStatus, ['NOT_FOUND', 'UNREGISTERED'], true)
                            || str_contains($lowerErr, 'not a valid fcm registration token')
                            || str_contains($lowerErr, 'requested entity was not found')
                        )
                    ) {
                        self::removeToken($user, $deviceToken);
                    }

                    Log::warning("FCM v1 send failed for user #{$user->id}: [{$response->status()}] {$fcmCode} {$errorMsg}");
                }
            } catch (\Throwable $e) {
                $failed++;
                $lastError = $e->getMessage();
                Log::warning("FCM v1 exception for user #{$user->id}: " . $e->getMessage());
            }
        }

        return [
            'sent'       => $sent,
            'failed'     => $failed,
            'badge'      => $badgeCount,
            'no_tokens'  => false,
            'last_error' => $lastError,
        ];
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
