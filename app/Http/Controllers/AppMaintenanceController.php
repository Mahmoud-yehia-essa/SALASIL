<?php

namespace App\Http\Controllers;

use App\Models\AppMaintenance;
use Illuminate\Http\Request;

class AppMaintenanceController extends Controller
{
    /**
     * Display the Maintenance Mode management page with independent controls for:
     * - Customer App (iOS & Android)
     * - Driver App (iOS & Android)
     */
    public function index(Request $request)
    {
        AppMaintenance::ensureDefaults();

        $records = AppMaintenance::all()->keyBy(function ($item) {
            return $item->app_type . '_' . $item->platform;
        });

        $activeTab = in_array($request->query('tab'), ['customer', 'driver'], true)
            ? $request->query('tab')
            : 'customer';

        return view('admin.backend.settings.app_maintenance', compact('records', 'activeTab'));
    }

    /**
     * Save maintenance configuration for a single (app_type, platform) pair.
     */
    public function save(Request $request)
    {
        $request->validate([
            'app_type' => 'required|in:customer,driver',
            'platform' => 'required|in:ios,android',
            'estimated_return' => 'nullable|string|max:120',
            'title_en' => 'nullable|string|max:255',
            'title_ar' => 'nullable|string|max:255',
            'title_ur' => 'nullable|string|max:255',
            'message_en' => 'nullable|string|max:5000',
            'message_ar' => 'nullable|string|max:5000',
            'message_ur' => 'nullable|string|max:5000',
        ]);

        $appType = $request->input('app_type');
        $platform = $request->input('platform');

        AppMaintenance::updateOrCreate(
            ['app_type' => $appType, 'platform' => $platform],
            [
                'is_maintenance' => $request->boolean('is_maintenance'),
                'estimated_return' => trim((string) $request->input('estimated_return', '')),
                'title_en' => trim((string) $request->input('title_en', '')),
                'title_ar' => trim((string) $request->input('title_ar', '')),
                'title_ur' => trim((string) $request->input('title_ur', '')),
                'message_en' => trim((string) $request->input('message_en', '')),
                'message_ar' => trim((string) $request->input('message_ar', '')),
                'message_ur' => trim((string) $request->input('message_ur', '')),
            ]
        );

        $appLabel = $appType === 'driver' ? 'Driver App' : 'Customer App';
        $platformLabel = strtoupper($platform);

        return redirect()
            ->route('admin.app.maintenance', ['tab' => $appType])
            ->with([
                'message' => "{$appLabel} ({$platformLabel}) maintenance settings saved successfully!",
                'alert-type' => 'success',
            ]);
    }

    /**
     * Quick emergency AJAX toggle for is_maintenance on a single (app_type, platform).
     */
    public function toggleAjax(Request $request)
    {
        $request->validate([
            'app_type' => 'required|in:customer,driver',
            'platform' => 'required|in:ios,android',
            'is_maintenance' => 'required|boolean',
        ]);

        AppMaintenance::ensureDefaults();

        $record = AppMaintenance::where('app_type', $request->input('app_type'))
            ->where('platform', $request->input('platform'))
            ->firstOrFail();

        $record->is_maintenance = $request->boolean('is_maintenance');
        $record->save();

        return response()->json([
            'status' => true,
            'is_maintenance' => $record->is_maintenance,
            'message' => ucfirst($record->app_type) . ' (' . strtoupper($record->platform) . '): ' . ($record->is_maintenance ? 'Maintenance Mode ON' : 'App Online'),
        ]);
    }
}
