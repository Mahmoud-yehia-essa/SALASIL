<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use Illuminate\Http\Request;

class PaymentControlController extends Controller
{
    public const KEY_IOS = 'enable_online_payments_ios';
    public const KEY_ANDROID = 'enable_online_payments_android';
    public const KEY_ALLOW_REVIEW_SETTLEMENT = 'allow_review_settlement_booking';
    public const KEY_DRIVER_BANK_WITHDRAWAL = 'enable_driver_bank_withdrawal';
    public const KEY_DRIVER_EARNINGS_WALLET = 'enable_driver_earnings_wallet';

    public const ALL_KEYS = [
        self::KEY_IOS => [
            'default' => '1',
            'label' => 'iOS Online Payments',
            'desc' => 'Enable/Disable all online payment methods on iOS (Customer & Driver)',
        ],
        self::KEY_ANDROID => [
            'default' => '1',
            'label' => 'Android Online Payments',
            'desc' => 'Enable/Disable all online payment methods on Android (Customer & Driver)',
        ],
        self::KEY_ALLOW_REVIEW_SETTLEMENT => [
            'default' => '0',
            'label' => 'Store Review Admin Settlement Booking',
            'desc' => 'Allow customers to complete trip bookings as Admin Settlement/Invoice even when wallet balance is 0',
        ],
        self::KEY_DRIVER_BANK_WITHDRAWAL => [
            'default' => '1',
            'label' => 'Driver Bank Withdrawal (IBAN)',
            'desc' => 'Show/Hide Withdraw to Bank (IBAN) in Driver App',
        ],
        self::KEY_DRIVER_EARNINGS_WALLET => [
            'default' => '1',
            'label' => 'Driver Wallet & Earnings Section',
            'desc' => 'Show/Hide entire Wallet, Earnings & Payouts section in Driver App',
        ],
    ];

    /**
     * Helper to read boolean setting for iOS or Android (default = true).
     */
    public static function isEnabledForPlatform(?string $platform): bool
    {
        $platform = strtolower(trim((string) $platform));

        if ($platform === 'ios') {
            return self::toBool(AppSetting::get(self::KEY_IOS, '1'));
        }

        if ($platform === 'android') {
            return self::toBool(AppSetting::get(self::KEY_ANDROID, '1'));
        }

        // If platform header/query is omitted, treat as enabled only when both platforms are enabled
        return self::toBool(AppSetting::get(self::KEY_IOS, '1'))
            && self::toBool(AppSetting::get(self::KEY_ANDROID, '1'));
    }

    /**
     * Resolve platform from request query/body/header and check whether online payments are enabled.
     */
    public static function isEnabledForRequest(Request $request): bool
    {
        $platform = strtolower(trim((string) (
            $request->input('platform')
            ?: $request->query('platform')
            ?: $request->header('X-Platform', '')
        )));

        if (in_array($platform, ['ios', 'android'], true)) {
            return self::isEnabledForPlatform($platform);
        }

        $ua = strtolower((string) $request->userAgent());
        if (str_contains($ua, 'iphone') || str_contains($ua, 'ipad') || str_contains($ua, 'darwin') || str_contains($ua, 'cfnetwork')) {
            return self::isEnabledForPlatform('ios');
        }
        if (str_contains($ua, 'android')) {
            return self::isEnabledForPlatform('android');
        }

        return self::isEnabledForPlatform(null);
    }

    public static function isReviewSettlementAllowed(): bool
    {
        return self::toBool(AppSetting::get(self::KEY_ALLOW_REVIEW_SETTLEMENT, '0'));
    }

    public static function isDriverBankWithdrawalEnabled(): bool
    {
        return self::toBool(AppSetting::get(self::KEY_DRIVER_BANK_WITHDRAWAL, '1'));
    }

    public static function isDriverEarningsWalletEnabled(): bool
    {
        return self::toBool(AppSetting::get(self::KEY_DRIVER_EARNINGS_WALLET, '1'));
    }

    /**
     * Sanitize external payment gateway names (KNET, Visa, Mastercard, Apple Pay)
     * from FAQ / Terms text when online payments are disabled during App Store / Play Store review.
     */
    public static function sanitizeGatewayMentions(string $text): string
    {
        if (trim($text) === '') {
            return $text;
        }

        $patterns = [
            '/K-?NET\s*,?\s*/iu',
            '/Credit\s+and\s+Debit\s+Cards\s*\(Visa,?\s*MasterCard\)\s*,?\s*/iu',
            '/Visa\s*\/?\s*MasterCard\s*,?\s*/iu',
            '/Credit\s+Card(s)?\s*,?\s*/iu',
            '/Apple\s*Pay\s*,?\s*(and\s+)?/iu',
            '/Google\s*Pay\s*,?\s*(and\s+)?/iu',
            '/كي\s*نت\s*(\(K-?NET\))?\s*[،,]?\s*(و)?/iu',
            '/(و)?البطاقات\s+الائتمانية\s+وبطاقات\s+السحب\s+الآلي\s*\(فيزا\s+وماستركارد\)\s*[،,]?\s*/iu',
            '/(و)?البطاقات\s+البنكية\s*[،,]?\s*/iu',
            '/(و)?فيزا\s*(وماستركارد)?\s*[،,]?\s*/iu',
            '/(و)?أبل\s*باي\s*[،,]?\s*/iu',
            '/کے\s*نیٹ\s*[،,]?\s*/iu',
            '/ویزا\s*(اور\s*ماسٹر\s*کارڈ)?\s*[،,]?\s*/iu',
        ];

        $cleaned = preg_replace($patterns, '', $text);
        $cleaned = preg_replace('/\s{2,}/u', ' ', (string) $cleaned);
        $cleaned = str_replace(['via , or', 'via or', 'عبر و'], ['via', 'via', 'عبر '], (string) $cleaned);

        return trim((string) $cleaned);
    }

    public static function toBool($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        $str = strtolower(trim((string) $value));
        return in_array($str, ['1', 'true', 'yes', 'on'], true);
    }

    public static function getAllFlags(): array
    {
        $result = [];
        foreach (self::ALL_KEYS as $key => $meta) {
            $result[$key] = self::toBool(AppSetting::get($key, $meta['default']));
        }
        return $result;
    }

    /**
     * Show Payment Gateways & Store Review Mode control page.
     */
    public function EditSettings()
    {
        $settings = self::getAllFlags();
        return view('admin.backend.settings.payment_controls', compact('settings'));
    }

    /**
     * Update all payment & store review settings via form POST.
     */
    public function UpdateSettings(Request $request)
    {
        foreach (self::ALL_KEYS as $key => $meta) {
            $val = $request->boolean($key) ? '1' : '0';
            AppSetting::set(
                $key,
                $val,
                'payments',
                'boolean',
                $meta['desc']
            );
        }

        $notification = [
            'message' => 'Payment & Store Review controls updated successfully!',
            'alert-type' => 'success',
        ];

        return redirect()->back()->with($notification);
    }

    /**
     * Instant AJAX toggle for any individual key, platform, or 1-click Store Review / Live preset.
     */
    public function ToggleAjax(Request $request)
    {
        if ($request->filled('preset')) {
            $preset = $request->input('preset');
            if ($preset === 'store_review') {
                $presetMap = [
                    self::KEY_IOS => '0',
                    self::KEY_ANDROID => '0',
                    self::KEY_ALLOW_REVIEW_SETTLEMENT => '1',
                    self::KEY_DRIVER_BANK_WITHDRAWAL => '0',
                    self::KEY_DRIVER_EARNINGS_WALLET => '0',
                ];
                $msg = 'Store Review Mode activated (All payment gateways & driver payouts hidden; zero-balance review booking enabled).';
            } elseif ($preset === 'live_production') {
                $presetMap = [
                    self::KEY_IOS => '1',
                    self::KEY_ANDROID => '1',
                    self::KEY_ALLOW_REVIEW_SETTLEMENT => '0',
                    self::KEY_DRIVER_BANK_WITHDRAWAL => '1',
                    self::KEY_DRIVER_EARNINGS_WALLET => '1',
                ];
                $msg = 'Full Live Production Mode activated (All payment methods & driver wallet/withdrawals enabled).';
            } else {
                return response()->json(['status' => false, 'message' => 'Invalid preset.'], 422);
            }

            foreach ($presetMap as $k => $v) {
                AppSetting::set($k, $v, 'payments', 'boolean', self::ALL_KEYS[$k]['desc']);
            }

            return response()->json([
                'status' => true,
                'settings' => self::getAllFlags(),
                'message' => $msg,
            ]);
        }

        $settingKey = $request->input('key');
        if (!$settingKey && $request->filled('platform')) {
            $settingKey = $request->input('platform') === 'ios' ? self::KEY_IOS : self::KEY_ANDROID;
        }

        if (!$settingKey || !array_key_exists($settingKey, self::ALL_KEYS)) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid payment control key.',
            ], 422);
        }

        $enabled = $request->boolean('enabled') ? '1' : '0';
        $meta = self::ALL_KEYS[$settingKey];

        AppSetting::set(
            $settingKey,
            $enabled,
            'payments',
            'boolean',
            $meta['desc']
        );

        return response()->json([
            'status' => true,
            'key' => $settingKey,
            'enabled' => $enabled === '1',
            'settings' => self::getAllFlags(),
            'message' => $meta['label'] . ': ' . ($enabled === '1' ? 'Enabled' : 'Disabled'),
        ]);
    }
}
