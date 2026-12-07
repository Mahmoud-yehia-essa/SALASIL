<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PaymentControlController;
use App\Models\AppSetting;
use Illuminate\Http\Request;

class AppSettingsController extends Controller
{
    /**
     * Public mobile app configuration endpoint.
     * GET /api/settings/app?platform=ios|android
     *
     * Returns independent iOS & Android flags controlling visibility of
     * external online payment gateways (Visa, Mastercard, KNET, Apple Pay,
     * Add Card, and self-service online wallet top-up).
     */
    public function index(Request $request)
    {
        $iosEnabled = PaymentControlController::toBool(
            AppSetting::get(PaymentControlController::KEY_IOS, '1')
        );

        $androidEnabled = PaymentControlController::toBool(
            AppSetting::get(PaymentControlController::KEY_ANDROID, '1')
        );

        $platform = strtolower(trim((string) (
            $request->query('platform') ?: $request->header('X-Platform', '')
        )));

        if ($platform === 'ios') {
            $onlinePaymentsEnabled = $iosEnabled;
        } elseif ($platform === 'android') {
            $onlinePaymentsEnabled = $androidEnabled;
        } else {
            $onlinePaymentsEnabled = $iosEnabled && $androidEnabled;
        }

        return response()
            ->json([
                'status' => true,
                'message' => 'App settings retrieved successfully',
                'data' => [
                    'enable_online_payments_ios' => $iosEnabled,
                    'enable_online_payments_android' => $androidEnabled,
                    'online_payments_enabled' => $onlinePaymentsEnabled,
                    'platform' => $platform !== '' ? $platform : null,
                ],
            ], 200)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }
}
