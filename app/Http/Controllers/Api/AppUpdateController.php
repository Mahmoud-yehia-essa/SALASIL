<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppUpdate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class AppUpdateController extends Controller
{
    /**
     * Public mobile app update check endpoint.
     * GET /api/app-update/check?app_type=customer|driver&platform=ios|android&current_version=1.0.0
     */
    public function check(Request $request)
    {
        $appType = strtolower(trim((string) $request->query('app_type', '')));
        $platform = strtolower(trim((string) (
            $request->query('platform') ?: $request->header('X-Platform', '')
        )));
        $currentVersion = trim((string) $request->query('current_version', ''));

        if (!in_array($appType, ['customer', 'driver'], true) || !in_array($platform, ['ios', 'android'], true)) {
            return response()->json([
                'status' => false,
                'message' => 'Invalid app_type or platform parameter.',
            ], 422);
        }

        $record = Schema::hasTable('app_updates')
            ? AppUpdate::where('app_type', $appType)->where('platform', $platform)->first()
            : null;

        if (!$record) {
            return response()
                ->json([
                    'status' => true,
                    'data' => [
                        'app_type' => $appType,
                        'platform' => $platform,
                        'is_active' => false,
                        'update_available' => false,
                        'is_force_update' => false,
                        'latest_version' => '1.0.0',
                        'current_version' => $currentVersion,
                        'store_url' => '',
                        'title' => ['en' => '', 'ar' => '', 'ur' => ''],
                        'description' => ['en' => '', 'ar' => '', 'ur' => ''],
                    ],
                ], 200)
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        }

        $updateAvailable = $record->isUpdateRequiredFor($currentVersion);

        return response()
            ->json([
                'status' => true,
                'data' => [
                    'app_type' => $record->app_type,
                    'platform' => $record->platform,
                    'is_active' => (bool) $record->is_active,
                    'update_available' => $updateAvailable,
                    'is_force_update' => (bool) $record->is_force_update,
                    'latest_version' => $record->latest_version ?: '1.0.0',
                    'current_version' => $currentVersion,
                    'store_url' => $record->store_url ?? '',
                    'title' => [
                        'en' => $record->title_en ?? '',
                        'ar' => $record->title_ar ?? '',
                        'ur' => $record->title_ur ?? '',
                    ],
                    'description' => [
                        'en' => $record->description_en ?? '',
                        'ar' => $record->description_ar ?? '',
                        'ur' => $record->description_ur ?? '',
                    ],
                ],
            ], 200)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }
}
