<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\QuoteFeedback;
use App\Services\AdminNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class QuoteFeedbackController extends Controller
{
    /**
     * Store customer quote/rate feedback ("Not the right option?" reasons) and notify admins.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'reason_code'       => 'nullable|string|max:40',
            'reason_label'      => 'required|string|max:255',
            'scheduled_trip_id' => 'nullable|integer',
            'from_city'         => 'nullable|string|max:120',
            'to_city'           => 'nullable|string|max:120',
            'truck_type'        => 'nullable|string|max:120',
            'quoted_price'      => 'nullable|numeric',
            'currency'          => 'nullable|string|max:16',
            'locale'            => 'nullable|string|max:10',
            'user_name'         => 'nullable|string|max:150',
            'user_email'        => 'nullable|string|max:150',
            'user_phone'        => 'nullable|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $authUser = $request->user('sanctum');

        $userName = $authUser
            ? trim(($authUser->fname ?? '') . ' ' . ($authUser->lname ?? ''))
            : trim((string) $request->input('user_name', ''));

        $feedback = QuoteFeedback::create([
            'user_id'           => $authUser?->id,
            'user_name'         => $userName !== '' ? $userName : null,
            'user_email'        => $authUser?->email ?: ($request->input('user_email') ?: null),
            'user_phone'        => $authUser?->phone ?: ($request->input('user_phone') ?: null),
            'scheduled_trip_id' => $request->filled('scheduled_trip_id') ? (int) $request->scheduled_trip_id : null,
            'from_city'         => $request->input('from_city') ?: null,
            'to_city'           => $request->input('to_city') ?: null,
            'truck_type'        => $request->input('truck_type') ?: null,
            'quoted_price'      => $request->filled('quoted_price') ? (float) $request->quoted_price : null,
            'currency'          => $request->input('currency') ?: 'KWD',
            'reason_code'       => $request->input('reason_code') ?: 'other',
            'reason_label'      => trim((string) $request->input('reason_label')),
            'locale'            => strtolower(substr(trim((string) ($request->input('locale') ?: $request->header('Accept-Language') ?: 'ar')), 0, 2)),
            'status'            => 'new',
        ]);

        try {
            AdminNotificationService::newQuoteFeedback($feedback);
        } catch (\Throwable $ignoreNotif) {}

        return response()->json([
            'status'  => true,
            'message' => 'Feedback submitted successfully.',
            'data'    => $feedback,
        ], 201);
    }
}
