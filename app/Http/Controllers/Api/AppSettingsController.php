<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PaymentControlController;
use Illuminate\Http\Request;

class AppSettingsController extends Controller
{
    /**
     * Public mobile app configuration endpoint for Customer App & Driver App.
     * GET /api/settings/app?platform=ios|android
     */
    public function index(Request $request)
    {
        $flags = PaymentControlController::getAllFlags();
        $iosEnabled = $flags[PaymentControlController::KEY_IOS];
        $androidEnabled = $flags[PaymentControlController::KEY_ANDROID];
        $allowReviewSettlement = $flags[PaymentControlController::KEY_ALLOW_REVIEW_SETTLEMENT];
        $driverEarningsWallet = $flags[PaymentControlController::KEY_DRIVER_EARNINGS_WALLET];
        $driverBankWithdrawal = $flags[PaymentControlController::KEY_DRIVER_BANK_WITHDRAWAL] && $driverEarningsWallet;

        $platform = strtolower(trim((string) (
            $request->query('platform') ?: $request->header('X-Platform', '')
        )));

        if ($platform === 'ios') {
            $onlinePaymentsEnabled = $iosEnabled;
        } elseif ($platform === 'android') {
            $onlinePaymentsEnabled = $androidEnabled;
        } else {
            $onlinePaymentsEnabled = PaymentControlController::isEnabledForRequest($request);
        }

        return response()
            ->json([
                'status' => true,
                'message' => 'App settings retrieved successfully',
                'data' => [
                    'enable_online_payments_ios' => $iosEnabled,
                    'enable_online_payments_android' => $androidEnabled,
                    'online_payments_enabled' => $onlinePaymentsEnabled,
                    'allow_review_settlement_booking' => $allowReviewSettlement,
                    'enable_driver_bank_withdrawal' => $driverBankWithdrawal,
                    'enable_driver_bank_withdrawal_raw' => $flags[PaymentControlController::KEY_DRIVER_BANK_WITHDRAWAL],
                    'enable_driver_earnings_wallet' => $driverEarningsWallet,
                    'platform' => $platform !== '' ? $platform : null,
                ],
            ], 200)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }
}
