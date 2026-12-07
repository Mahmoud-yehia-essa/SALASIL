<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use Illuminate\Http\Request;

class PaymentControlController extends Controller
{
    public const KEY_IOS = 'enable_online_payments_ios';
    public const KEY_ANDROID = 'enable_online_payments_android';

    /**
     * Helper to read boolean setting with default = true (normal live mode).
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

        return true;
    }

    public static function toBool($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        $str = strtolower(trim((string) $value));
        return in_array($str, ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * Show Payment Gateways & Store Review Mode control page (iOS & Android).
     */
    public function EditSettings()
    {
        $settings = [
            self::KEY_IOS => self::toBool(AppSetting::get(self::KEY_IOS, '1')),
            self::KEY_ANDROID => self::toBool(AppSetting::get(self::KEY_ANDROID, '1')),
        ];

        return view('admin.backend.settings.payment_controls', compact('settings'));
    }

    /**
     * Update both iOS and Android payment gateway visibility settings.
     */
    public function UpdateSettings(Request $request)
    {
        $iosEnabled = $request->boolean(self::KEY_IOS) ? '1' : '0';
        $androidEnabled = $request->boolean(self::KEY_ANDROID) ? '1' : '0';

        AppSetting::set(
            self::KEY_IOS,
            $iosEnabled,
            'payments',
            'boolean',
            'Enable/Disable online payments on iOS'
        );

        AppSetting::set(
            self::KEY_ANDROID,
            $androidEnabled,
            'payments',
            'boolean',
            'Enable/Disable online payments on Android'
        );

        $notification = [
            'message' => 'Payment controls updated successfully!',
            'alert-type' => 'success',
        ];

        return redirect()->back()->with($notification);
    }

    /**
     * Instant AJAX toggle for a single platform (ios or android).
     */
    public function ToggleAjax(Request $request)
    {
        $request->validate([
            'platform' => 'required|in:ios,android',
            'enabled' => 'required|boolean',
        ]);

        $platform = $request->input('platform');
        $enabled = $request->boolean('enabled') ? '1' : '0';

        if ($platform === 'ios') {
            AppSetting::set(
                self::KEY_IOS,
                $enabled,
                'payments',
                'boolean',
                'Enable/Disable online payments on iOS'
            );
        } else {
            AppSetting::set(
                self::KEY_ANDROID,
                $enabled,
                'payments',
                'boolean',
                'Enable/Disable online payments on Android'
            );
        }

        return response()->json([
            'status' => true,
            'platform' => $platform,
            'enabled' => $enabled === '1',
            'message' => strtoupper($platform) . ': ' . ($enabled === '1' ? 'Enabled' : 'Disabled'),
        ]);
    }
}
