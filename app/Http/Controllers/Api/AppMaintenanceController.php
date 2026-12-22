<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppMaintenance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class AppMaintenanceController extends Controller
{
    /**
     * Public mobile app maintenance check endpoint.
     * GET /api/app-maintenance/check?app_type=customer|driver&platform=ios|android
     */
    public function check(Request $request)
    {
        $appType = strtolower(trim((string) $request->query('app_type', '')));
        $platform = strtolower(trim((string) (
            $request->query('platform') ?: $request->header('X-Platform', '')
        )));

        if (!in_array($appType, ['customer', 'driver'], true) || !in_array($platform, ['ios', 'android'], true)) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid app_type or platform parameter.',
            ], 422);
        }

        $record = Schema::hasTable('app_maintenances')
            ? AppMaintenance::where('app_type', $appType)->where('platform', $platform)->first()
            : null;

        if (!$record) {
            return response()
                ->json([
                    'status' => true,
                    'data' => [
                        'app_type' => $appType,
                        'platform' => $platform,
                        'is_maintenance' => false,
                        'estimated_return' => '',
                        'title' => ['en' => '', 'ar' => '', 'ur' => ''],
                        'message' => ['en' => '', 'ar' => '', 'ur' => ''],
                    ],
                ], 200)
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        }

        return response()
            ->json([
                'status' => true,
                'data' => [
                    'app_type' => $record->app_type,
                    'platform' => $record->platform,
                    'is_maintenance' => (bool) $record->is_maintenance,
                    'estimated_return' => $record->estimated_return ?? '',
                    'title' => [
                        'en' => $record->title_en ?? '',
                        'ar' => $record->title_ar ?? '',
                        'ur' => $record->title_ur ?? '',
                    ],
                    'message' => [
                        'en' => $record->message_en ?? '',
                        'ar' => $record->message_ar ?? '',
                        'ur' => $record->message_ur ?? '',
                    ],
                ],
            ], 200)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }
}
