<?php

namespace App\Http\Controllers;

use App\Models\PushNotificationLog;
use App\Models\User;
use App\Models\UserFcmToken;
use App\Notifications\CustomerActivityNotification;
use App\Services\FcmPushService;
use App\Services\NotificationTranslator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class AdminPushNotificationController extends Controller
{
    /**
     * Admin Push Notifications Center (send broadcast / targeted push + view history).
     */
    public function index(Request $request)
    {
        $fcmStatus = FcmPushService::status(false);

        $hasLogsTable   = Schema::hasTable('push_notification_logs');
        $hasTokensTable = Schema::hasTable('user_fcm_tokens');

        $logs = $hasLogsTable
            ? PushNotificationLog::with(['targetUser', 'sender'])->latest()->take(50)->get()
            : collect();

        $users = User::whereIn('role', ['individual_customer', 'company_customer', 'driver'])
            ->orderBy('fname')
            ->get(['id', 'client_code', 'fname', 'lname', 'email', 'phone', 'role', 'firebase_token', 'locale']);

        $tokenUserIds = $hasTokensTable
            ? UserFcmToken::distinct('user_id')->pluck('user_id')->flip()->all()
            : [];

        $customersWithPush = 0;
        $driversWithPush   = 0;

        foreach ($users as $u) {
            $hasToken = !empty($u->firebase_token) || isset($tokenUserIds[$u->id]);
            $u->has_push_token = $hasToken;
            if ($hasToken) {
                if ($u->role === 'driver') {
                    $driversWithPush++;
                } else {
                    $customersWithPush++;
                }
            }
        }

        $stats = [
            'total_campaigns'     => $hasLogsTable ? PushNotificationLog::count() : 0,
            'active_devices'      => $hasTokensTable ? UserFcmToken::count() : ($customersWithPush + $driversWithPush),
            'customers_with_push' => $customersWithPush,
            'drivers_with_push'   => $driversWithPush,
        ];

        return view('admin.backend.push_notifications.index', compact(
            'fcmStatus',
            'logs',
            'users',
            'stats'
        ));
    }

    /**
     * Send push notification from Admin Panel to All / Customers / Drivers / Specific User.
     * Saves to in-app Bell notifications AND dispatches external FCM push with updated Badge count.
     */
    public function send(Request $request)
    {
        $request->validate([
            'target_audience' => 'required|in:all,customers,drivers,specific',
            'target_user_id'  => 'required_if:target_audience,specific|nullable|exists:users,id',
            'type'            => 'required|string|max:40',
            'title_en'        => 'required|string|max:255',
            'body_en'         => 'required|string|max:1500',
            'title_ar'        => 'nullable|string|max:255',
            'body_ar'         => 'nullable|string|max:1500',
            'title_ur'        => 'nullable|string|max:255',
            'body_ur'         => 'nullable|string|max:1500',
            'action_route'    => 'nullable|string|max:120',
            'save_to_bell'    => 'nullable|boolean',
        ]);

        $titleEn = trim($request->title_en);
        $bodyEn  = trim($request->body_en);

        [$autoTitleAr, $autoBodyAr] = NotificationTranslator::translate($titleEn, $bodyEn);
        [$autoTitleUr, $autoBodyUr] = NotificationTranslator::translateUrdu($titleEn, $bodyEn);

        $titleAr = $request->filled('title_ar') ? trim($request->title_ar) : $autoTitleAr;
        $bodyAr  = $request->filled('body_ar') ? trim($request->body_ar) : $autoBodyAr;
        $titleUr = $request->filled('title_ur') ? trim($request->title_ur) : $autoTitleUr;
        $bodyUr  = $request->filled('body_ur') ? trim($request->body_ur) : $autoBodyUr;

        $audience   = $request->target_audience;
        $saveToBell = $request->has('save_to_bell') ? (bool) $request->save_to_bell : true;
        $actionRoute = $request->filled('action_route') ? trim($request->action_route) : '/notifications_screen';

        // Resolve recipients
        $recipientQuery = User::query();
        if ($audience === 'specific') {
            $recipientQuery->where('id', (int) $request->target_user_id);
        } elseif ($audience === 'drivers') {
            $recipientQuery->where('role', 'driver');
        } elseif ($audience === 'customers') {
            $recipientQuery->whereIn('role', ['individual_customer', 'company_customer']);
        } else {
            $recipientQuery->whereIn('role', ['individual_customer', 'company_customer', 'driver']);
        }

        $recipients = $recipientQuery->get();

        $payload = [
            'title'        => $titleEn,
            'body'         => $bodyEn,
            'title_en'     => $titleEn,
            'body_en'      => $bodyEn,
            'title_ar'     => $titleAr,
            'body_ar'      => $bodyAr,
            'title_ur'     => $titleUr,
            'body_ur'      => $bodyUr,
            'type'         => $request->type,
            'reference_id' => 'ADMIN-PUSH-' . time(),
            'action_route' => $actionRoute,
            'metadata'     => [
                'source'   => 'admin_push_panel',
                'audience' => $audience,
            ],
        ];

        $totalRecipients = $recipients->count();
        $fcmSent   = 0;
        $fcmFailed = 0;

        foreach ($recipients as $user) {
            if ($saveToBell) {
                // Save in Bell inbox directly (without double-sending via FcmChannel) so we can accurately count FCM stats
                $user->notifications()->create([
                    'id'   => (string) \Illuminate\Support\Str::uuid(),
                    'type' => CustomerActivityNotification::class,
                    'data' => $payload,
                ]);
            }

            $res = FcmPushService::sendToUser($user, $payload);
            $fcmSent   += (int) ($res['sent'] ?? 0);
            $fcmFailed += (int) ($res['failed'] ?? 0);
        }

        if (Schema::hasTable('push_notification_logs')) {
            PushNotificationLog::create([
                'title_en'         => $titleEn,
                'title_ar'         => $titleAr,
                'title_ur'         => $titleUr,
                'body_en'          => $bodyEn,
                'body_ar'          => $bodyAr,
                'body_ur'          => $bodyUr,
                'type'             => $request->type,
                'target_audience'  => $audience,
                'target_user_id'   => $audience === 'specific' ? (int) $request->target_user_id : null,
                'action_route'     => $actionRoute,
                'saved_to_bell'    => $saveToBell,
                'total_recipients' => $totalRecipients,
                'fcm_sent_count'   => $fcmSent,
                'fcm_failed_count' => $fcmFailed,
                'sent_by'          => Auth::id(),
            ]);
        }

        $msg = "Notification dispatched to {$totalRecipients} recipient(s) — FCM Push delivered to {$fcmSent} device(s)"
            . ($fcmFailed > 0 ? " ({$fcmFailed} failed/stale)." : '.');

        return redirect()->route('admin.push.notifications')->with([
            'message'    => $msg,
            'alert-type' => 'success',
        ]);
    }

    /**
     * AJAX test Firebase OAuth2 connection.
     */
    public function testConnection()
    {
        return response()->json(FcmPushService::status(true));
    }

    /**
     * Delete a campaign log entry.
     */
    public function destroy($id)
    {
        if (Schema::hasTable('push_notification_logs')) {
            $log = PushNotificationLog::find($id);
            if ($log) {
                $log->delete();
            }
        }

        return redirect()->back()->with([
            'message'    => 'Push notification log deleted successfully.',
            'alert-type' => 'success',
        ]);
    }
}
