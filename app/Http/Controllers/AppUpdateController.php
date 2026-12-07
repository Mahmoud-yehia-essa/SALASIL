<?php

namespace App\Http\Controllers;

use App\Models\AppUpdate;
use Illuminate\Http\Request;

class AppUpdateController extends Controller
{
    /**
     * Display the App Updates management page with independent controls for:
     * - Customer App (iOS & Android)
     * - Driver App (iOS & Android)
     */
    public function index(Request $request)
    {
        AppUpdate::ensureDefaults();

        $records = AppUpdate::all()->keyBy(function ($item) {
            return $item->app_type . '_' . $item->platform;
        });

        $activeTab = in_array($request->query('tab'), ['customer', 'driver'], true)
            ? $request->query('tab')
            : 'customer';

        return view('admin.backend.settings.app_updates', compact('records', 'activeTab'));
    }

    /**
     * Save update configuration for a single (app_type, platform) pair.
     */
    public function save(Request $request)
    {
        $request->validate([
            'app_type' => 'required|in:customer,driver',
            'platform' => 'required|in:ios,android',
            'latest_version' => 'required|string|max:32',
            'store_url' => 'nullable|url|max:500',
            'title_en' => 'nullable|string|max:255',
            'title_ar' => 'nullable|string|max:255',
            'title_ur' => 'nullable|string|max:255',
            'description_en' => 'nullable|string|max:5000',
            'description_ar' => 'nullable|string|max:5000',
            'description_ur' => 'nullable|string|max:5000',
        ]);

        $appType = $request->input('app_type');
        $platform = $request->input('platform');

        AppUpdate::updateOrCreate(
            ['app_type' => $appType, 'platform' => $platform],
            [
                'is_active' => $request->boolean('is_active'),
                'is_force_update' => $request->boolean('is_force_update'),
                'latest_version' => AppUpdate::normalizeVersion($request->input('latest_version')) ?: '1.0.0',
                'store_url' => trim((string) $request->input('store_url', '')),
                'title_en' => trim((string) $request->input('title_en', '')),
                'title_ar' => trim((string) $request->input('title_ar', '')),
                'title_ur' => trim((string) $request->input('title_ur', '')),
                'description_en' => trim((string) $request->input('description_en', '')),
                'description_ar' => trim((string) $request->input('description_ar', '')),
                'description_ur' => trim((string) $request->input('description_ur', '')),
            ]
        );

        $appLabel = $appType === 'driver' ? 'Driver App' : 'Customer App';
        $platformLabel = strtoupper($platform);

        return redirect()
            ->route('admin.app.updates', ['tab' => $appType])
            ->with([
                'message' => "{$appLabel} ({$platformLabel}) update settings saved successfully!",
                'alert-type' => 'success',
            ]);
    }

    /**
     * Quick AJAX toggle for is_active on a single (app_type, platform).
     */
    public function toggleAjax(Request $request)
    {
        $request->validate([
            'app_type' => 'required|in:customer,driver',
            'platform' => 'required|in:ios,android',
            'is_active' => 'required|boolean',
        ]);

        AppUpdate::ensureDefaults();

        $record = AppUpdate::where('app_type', $request->input('app_type'))
            ->where('platform', $request->input('platform'))
            ->firstOrFail();

        $record->is_active = $request->boolean('is_active');
        $record->save();

        return response()->json([
            'status' => true,
            'is_active' => $record->is_active,
            'is_force_update' => $record->is_force_update,
            'message' => ucfirst($record->app_type) . ' (' . strtoupper($record->platform) . '): ' . ($record->is_active ? 'Update Active' : 'Update Off'),
        ]);
    }
}
