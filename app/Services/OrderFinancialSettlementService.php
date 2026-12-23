<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\ScheduledTrip;
use App\Models\ScheduledTripDriverInvitation;
use App\Models\ScheduledTripOrder;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Notifications\CustomerActivityNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Shared, atomic, idempotent financial settlement service for:
 * 1) 50% upon loading + 50% upon delivery (split_50_50) and 100% upon delivery (full_after) driver payouts.
 * 2) Transport company beneficiary routing (`resolvePayoutBeneficiaryUserId`).
 * 3) Customer wallet auto-refunds when an Admin or API cancels/deletes a paid ScheduledTripOrder.
 */
class OrderFinancialSettlementService
{
    /**
     * Resolve per-truck driver price & payment type ('full_after' | 'split_50_50').
     */
    public static function resolveDriverPricing(
        ?ScheduledTrip $trip,
        ?ScheduledTripOrder $order = null,
        ?ScheduledTripDriverInvitation $inv = null
    ): array {
        $driverPrice = 0.0;
        if ($inv && floatval($inv->offered_price) > 0) {
            $driverPrice = floatval($inv->offered_price);
        } elseif ($order && isset($order->driver_price) && $order->driver_price !== null && floatval($order->driver_price) > 0) {
            $driverPrice = floatval($order->driver_price);
        } elseif ($trip && $trip->driver_price !== null && floatval($trip->driver_price) > 0) {
            $driverPrice = floatval($trip->driver_price);
        } elseif ($trip && floatval($trip->price) > 0) {
            $driverPrice = floatval($trip->price);
        } elseif ($order && floatval($order->trip_price) > 0) {
            $driverPrice = floatval($order->trip_price);
        }

        if ($order && isset($order->driver_payment_type) && in_array($order->driver_payment_type, ['full_after', 'split_50_50'], true)) {
            $paymentType = $order->driver_payment_type;
        } elseif ($trip && in_array($trip->driver_payment_type, ['full_after', 'split_50_50'], true)) {
            $paymentType = $trip->driver_payment_type;
        } else {
            $paymentType = 'full_after';
        }

        return [
            'driver_price' => round($driverPrice, 3),
            'payment_type' => $paymentType,
        ];
    }

    /**
     * Atomically & idempotently credit a single driver invitation for phase 'upfront' (50% on loading) or 'final' (delivery).
     */
    public static function creditInvitationPhase(
        int $driverId,
        ?ScheduledTripDriverInvitation $inv,
        ?ScheduledTrip $trip,
        ?ScheduledTripOrder $order,
        string $phase
    ): float {
        $pricing = self::resolveDriverPricing($trip, $order, $inv);
        $totalPayout = (float) $pricing['driver_price'];
        $paymentType = $pricing['payment_type'];

        if ($totalPayout <= 0 || $driverId <= 0) {
            return 0.0;
        }
        if ($paymentType !== 'split_50_50' && $phase === 'upfront') {
            return 0.0;
        }

        $notifyTarget = null;
        $notifyPayload = null;

        $credited = (float) DB::transaction(function () use (
            $driverId,
            $inv,
            $trip,
            $order,
            $phase,
            $totalPayout,
            $paymentType,
            &$notifyTarget,
            &$notifyPayload
        ) {
            $lockedInv = $inv ? ScheduledTripDriverInvitation::where('id', $inv->id)->lockForUpdate()->first() : null;
            $executingDriver = User::where('id', $driverId)->first();
            $beneficiaryId = TransportCompanyService::resolvePayoutBeneficiaryUserId($driverId, $lockedInv);
            $driver = User::where('id', $beneficiaryId)->lockForUpdate()->first();
            if (!$driver) {
                return 0.0;
            }

            $execDriverSuffix = '';
            if ($executingDriver && $beneficiaryId !== $driverId) {
                $execName = trim(($executingDriver->fname ?? '') . ' ' . ($executingDriver->lname ?? '')) ?: ('Driver #' . $executingDriver->id);
                $execCode = $executingDriver->client_code ? " [{$executingDriver->client_code}]" : '';
                $execDriverSuffix = " · Executed by {$execName}{$execCode}";
            }

            $upfrontHalf = round($totalPayout * 0.5, 3);
            $ordCode = $order ? ($order->order_number ?: ('STO-' . $order->id)) : ('TRP-' . ($trip ? $trip->id : '0'));
            $refText = $order ? ('order #' . $ordCode) : ('scheduled trip #' . ($trip ? $trip->id : '0'));

            if ($phase === 'upfront') {
                if ($lockedInv && $lockedInv->upfront_paid_at) {
                    return 0.0;
                }

                $alreadyUpfront = WalletTransaction::where('user_id', $driver->id)
                    ->where('type', 'trip_earnings')
                    ->where(function ($q) use ($lockedInv, $order, $trip) {
                        if ($lockedInv) {
                            $q->where('scheduled_trip_invitation_id', $lockedInv->id)
                              ->where('description', 'like', '%50% start%');
                        } elseif ($order) {
                            $q->where('scheduled_trip_order_id', $order->id)
                              ->where('description', 'like', '%50% start%');
                        } elseif ($trip) {
                            $q->where('scheduled_trip_id', $trip->id)
                              ->where('description', 'like', '%50% start%');
                        }
                    })
                    ->exists();

                if ($alreadyUpfront) {
                    if ($lockedInv && !$lockedInv->upfront_paid_at) {
                        $lockedInv->upfront_paid_at = now();
                        $lockedInv->save();
                    }
                    return 0.0;
                }

                $creditAmount = $upfrontHalf;
                $desc = 'Upfront 50% start payout upon loading for ' . $refText . ' (الدفعة الأولى 50% عند التحميل)';
            } else {
                if ($lockedInv && $lockedInv->final_paid_at) {
                    return 0.0;
                }

                $paidQuery = WalletTransaction::where('user_id', $driver->id)
                    ->where('type', 'trip_earnings');

                if ($lockedInv) {
                    $paidQuery->where('scheduled_trip_invitation_id', $lockedInv->id);
                } elseif ($order) {
                    $paidQuery->where(function ($q) use ($order) {
                        $q->where('scheduled_trip_order_id', $order->id)
                          ->orWhere('description', 'like', '%order #' . $order->id . '%')
                          ->orWhere('description', 'like', '%' . $order->order_number . '%');
                    });
                } elseif ($trip) {
                    $paidQuery->where('scheduled_trip_id', $trip->id);
                }

                $alreadyPaidTotal = (float) $paidQuery->sum('amount');
                $creditAmount = round(max(0.0, $totalPayout - $alreadyPaidTotal), 3);

                if ($creditAmount <= 0.004) {
                    if ($lockedInv && !$lockedInv->final_paid_at) {
                        $lockedInv->final_paid_at = now();
                        $lockedInv->save();
                    }
                    return 0.0;
                }

                $desc = ($paymentType === 'split_50_50' && $alreadyPaidTotal > 0)
                    ? 'Final 50% completion payout for ' . $refText . ' (الدفعة النهائية 50% عند التسليم)'
                    : 'Earnings for completing delivery for ' . $refText . ' (أرباح إكمال الرحلة وتسليم الشحنة)';
            }

            $newBal = round((float) ($driver->credit ?? 0.0) + $creditAmount, 3);
            $driver->credit = $newBal;
            $driver->save();

            if ($driver->driverProfile) {
                $driver->driverProfile->wallet_balance = $newBal;
                $driver->driverProfile->save();
            }

            $txn = WalletTransaction::create([
                'user_id'                      => $driver->id,
                'scheduled_trip_id'            => $trip ? $trip->id : null,
                'scheduled_trip_order_id'      => $order ? $order->id : null,
                'scheduled_trip_invitation_id' => $lockedInv ? $lockedInv->id : null,
                'amount'                       => $creditAmount,
                'type'                         => 'trip_earnings',
                'balance_after'                => $newBal,
                'description'                  => $desc . $execDriverSuffix,
            ]);

            if ($lockedInv) {
                if ($phase === 'upfront') {
                    $lockedInv->upfront_paid_at = now();
                } else {
                    $lockedInv->final_paid_at = now();
                }
                $lockedInv->save();
            }

            $fmtAmt = number_format($creditAmount, 3);
            $fmtBal = number_format($newBal, 3);
            $notifyTarget = $driver;

            if ($phase === 'upfront') {
                $notifyPayload = [
                    'type'         => 'payment',
                    'title'        => "50% Loading Payout Credited · +{$fmtAmt} KWD",
                    'title_en'     => "50% Loading Payout Credited · +{$fmtAmt} KWD",
                    'title_ar'     => "تم إيداع دفعة التحميل 50% · +{$fmtAmt} د.ك",
                    'title_ur'     => "لوڈنگ کا 50% معاوضہ جمع ہو گیا · +{$fmtAmt} د.ك",
                    'body'         => "First 50% installment ({$fmtAmt} KWD) for #{$ordCode} has been credited to your Salasil Wallet upon loading. Updated balance: {$fmtBal} KWD.",
                    'body_en'      => "First 50% installment ({$fmtAmt} KWD) for #{$ordCode} has been credited to your Salasil Wallet upon loading. Updated balance: {$fmtBal} KWD.",
                    'body_ar'      => "تم إيداع الدفعة الأولى 50% ({$fmtAmt} د.ك) للطلب #{$ordCode} في محفظة سلاسل بعد تأكيد التحميل. رصيدك الحالي: {$fmtBal} د.ك.",
                    'body_ur'      => "آرڈر #{$ordCode} کی لوڈنگ مکمل ہونے پر پہلی 50% قسط ({$fmtAmt} د.ك) آپ کے سلاسل والٹ میں جمع کر دی گئی ہے۔ نیا بیلنس: {$fmtBal} د.ك۔",
                    'reference_id' => $ordCode,
                    'action_route' => '/driver_earnings_screen',
                    'metadata'     => [
                        'event'          => 'split_50_upfront_payout',
                        'wallet_txn_id'  => $txn->id,
                        'order_id'       => $order ? $order->id : null,
                        'order_number'   => $ordCode,
                        'amount_kwd'     => $creditAmount,
                        'new_balance_kwd'=> $newBal,
                    ],
                ];
            } else {
                $isSecondHalf = ($paymentType === 'split_50_50' && $creditAmount < ($totalPayout - 0.01));
                $notifyPayload = [
                    'type'         => 'payment',
                    'title'        => ($isSecondHalf ? "Final 50% Delivery Payout · +{$fmtAmt} KWD" : "Trip Earnings Credited · +{$fmtAmt} KWD"),
                    'title_en'     => ($isSecondHalf ? "Final 50% Delivery Payout · +{$fmtAmt} KWD" : "Trip Earnings Credited · +{$fmtAmt} KWD"),
                    'title_ar'     => ($isSecondHalf ? "تم إيداع دفعة التسليم النهائية 50% · +{$fmtAmt} د.ك" : "تم إيداع أرباح الرحلة · +{$fmtAmt} د.ك"),
                    'title_ur'     => ($isSecondHalf ? "ڈیلیوری کی آخری 50% قسط جمع · +{$fmtAmt} د.ك" : "ٹرپ کی آمدنی جمع ہو گئی · +{$fmtAmt} د.ك"),
                    'body'         => ($isSecondHalf
                        ? "Remaining 50% installment ({$fmtAmt} KWD) for #{$ordCode} has been credited upon delivery completion. Updated balance: {$fmtBal} KWD."
                        : "Trip payout ({$fmtAmt} KWD) for #{$ordCode} has been credited to your Salasil Wallet. Updated balance: {$fmtBal} KWD."),
                    'body_en'      => ($isSecondHalf
                        ? "Remaining 50% installment ({$fmtAmt} KWD) for #{$ordCode} has been credited upon delivery completion. Updated balance: {$fmtBal} KWD."
                        : "Trip payout ({$fmtAmt} KWD) for #{$ordCode} has been credited to your Salasil Wallet. Updated balance: {$fmtBal} KWD."),
                    'body_ar'      => ($isSecondHalf
                        ? "تم إيداع الدفعة النهائية المتبقية 50% ({$fmtAmt} د.ك) للطلب #{$ordCode} بعد إتمام التسليم. رصيدك الحالي: {$fmtBal} د.ك."
                        : "تم إيداع أرباح الرحلة ({$fmtAmt} د.ك) للطلب #{$ordCode} في محفظة سلاسل الخاصة بك. رصيدك الحالي: {$fmtBal} د.ك."),
                    'body_ur'      => ($isSecondHalf
                        ? "ڈیلیوری مکمل ہونے پر آرڈر #{$ordCode} کی بقیہ 50% قسط ({$fmtAmt} د.ك) آپ کے سلاسل والٹ میں جمع کر دی گئی ہے۔ نیا بیلنس: {$fmtBal} د.ك۔"
                        : "آرڈر #{$ordCode} کا معاوضہ ({$fmtAmt} د.ك) آپ کے سلاسل والٹ میں جمع کر دیا گیا ہے۔ نیا بیلنس: {$fmtBal} د.ك۔"),
                    'reference_id' => $ordCode,
                    'action_route' => '/driver_earnings_screen',
                    'metadata'     => [
                        'event'          => $isSecondHalf ? 'split_50_final_payout' : 'full_trip_payout',
                        'wallet_txn_id'  => $txn->id,
                        'order_id'       => $order ? $order->id : null,
                        'order_number'   => $ordCode,
                        'amount_kwd'     => $creditAmount,
                        'new_balance_kwd'=> $newBal,
                    ],
                ];
            }

            return $creditAmount;
        });

        if ($credited > 0 && $notifyTarget && $notifyPayload) {
            $sendPayoutPush = \App\Http\Controllers\PaymentControlController::isDriverEarningsWalletEnabled()
                && (\App\Http\Controllers\PaymentControlController::isEnabledForPlatform('ios')
                    || \App\Http\Controllers\PaymentControlController::isEnabledForPlatform('android'));
            if ($sendPayoutPush) {
                try {
                    $notifyTarget->notify(new CustomerActivityNotification($notifyPayload));
                } catch (\Throwable $e) {
                    Log::warning('Driver payout notification warning: ' . $e->getMessage());
                }
            }
        }

        return $credited;
    }

    /**
     * Synchronize driver payouts & customer wallet refunds when Admin or API updates a ScheduledTripOrder status.
     */
    public static function syncOrderStatusFinancials(ScheduledTripOrder $order, string $newStatus, string $previousStatus = ''): void
    {
        $status = strtolower(trim($newStatus));
        $trip = $order->scheduledTrip ?: ($order->scheduled_trip_id ? ScheduledTrip::find($order->scheduled_trip_id) : null);

        if (in_array($status, ['loaded', 'in_transit', 'delivered', 'completed'], true)) {
            $phase = in_array($status, ['delivered', 'completed'], true) ? 'final' : 'upfront';
            $invs = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                ->whereIn('status', ['accepted', 'completed'])
                ->get();

            if ($invs->isEmpty() && $order->driver_id) {
                $inv = ScheduledTripDriverInvitation::firstOrCreate(
                    [
                        'scheduled_trip_order_id' => $order->id,
                        'driver_id'               => (int) $order->driver_id,
                    ],
                    [
                        'scheduled_trip_id' => $order->scheduled_trip_id,
                        'offered_price'     => self::resolveDriverPricing($trip, $order)['driver_price'],
                        'channel'           => 'admin',
                        'status'            => $phase === 'final' ? 'completed' : 'accepted',
                        'driver_stage'      => $phase === 'final' ? 'delivered' : $status,
                        'accepted_at'       => now(),
                    ]
                );
                $invs = collect([$inv]);
            }

            foreach ($invs as $inv) {
                $inv->driver_stage = $phase === 'final' ? 'delivered' : $status;
                if ($phase === 'final') {
                    $inv->status = 'completed';
                    $inv->completed_at = $inv->completed_at ?: now();
                }
                $inv->save();
                self::creditInvitationPhase((int) $inv->driver_id, $inv, $trip, $order, $phase);
            }
            return;
        }

        if (in_array($status, ['canceled', 'cancelled'], true) && !in_array(strtolower($previousStatus), ['canceled', 'cancelled', 'delivered', 'completed'], true)) {
            self::refundCanceledOrderIfPaid($order, $trip);
        }
    }

    /**
     * Synchronize driver payouts when Admin or API marks a ScheduledTrip as completed.
     */
    public static function syncTripCompletionFinancials(ScheduledTrip $trip): void
    {
        $invs = ScheduledTripDriverInvitation::with('scheduledTripOrder')
            ->where('scheduled_trip_id', $trip->id)
            ->whereIn('status', ['accepted', 'completed'])
            ->get();

        if ($invs->isEmpty() && $trip->driver_id) {
            $inv = ScheduledTripDriverInvitation::firstOrCreate(
                [
                    'scheduled_trip_id'       => $trip->id,
                    'driver_id'               => (int) $trip->driver_id,
                    'scheduled_trip_order_id' => null,
                ],
                [
                    'offered_price' => self::resolveDriverPricing($trip)['driver_price'],
                    'channel'       => 'admin',
                    'status'        => 'completed',
                    'driver_stage'  => 'delivered',
                    'accepted_at'   => now(),
                    'completed_at'  => now(),
                ]
            );
            $invs = collect([$inv]);
        }

        foreach ($invs as $inv) {
            $inv->status = 'completed';
            $inv->driver_stage = 'delivered';
            $inv->completed_at = $inv->completed_at ?: now();
            $inv->save();
            self::creditInvitationPhase((int) $inv->driver_id, $inv, $trip, $inv->scheduledTripOrder, 'final');
        }
    }

    /**
     * Atomically refund any unrefunded customer wallet payment on a canceled/deleted order & restore capacity.
     */
    public static function refundCanceledOrderIfPaid(ScheduledTripOrder $order, ?ScheduledTrip $trip = null, bool $restoreCapacity = false): float
    {
        $refunded = 0.0;
        $newBalance = null;

        DB::transaction(function () use ($order, $trip, $restoreCapacity, &$refunded, &$newBalance) {
            ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                ->where('status', 'pending')
                ->update(['status' => 'canceled']);

            if ($restoreCapacity && $order->scheduled_trip_id) {
                $lockedTrip = ScheduledTrip::where('id', $order->scheduled_trip_id)->lockForUpdate()->first();
                $units = max(1, (int) ($order->number_of_trucks ?: $order->booked_capacity ?: 1));
                if ($lockedTrip && (int) ($lockedTrip->number_of_trucks ?? 0) > 0 && (int) ($lockedTrip->total_capacity ?? 0) > 0 && (int) ($lockedTrip->total_capacity ?? 0) < 999) {
                    $lockedTrip->available_capacity = min((int) $lockedTrip->total_capacity, (int) $lockedTrip->available_capacity + $units);
                    $lockedTrip->save();
                }
            }

            $orderTotal = round((float) ($order->total_price ?? 0), 3);
            if (strtolower((string) $order->payment_status) === 'paid' && $orderTotal > 0 && $order->customer_id) {
                $alreadyRefunded = (float) WalletTransaction::where('user_id', $order->customer_id)
                    ->where('scheduled_trip_order_id', $order->id)
                    ->where('type', 'refund')
                    ->sum('amount');

                // Note: external-driver refunds ALREADY decremented $order->total_price when issued,
                // so only skip if a full-order cancellation refund already occurred.
                $hasFullCancelRefund = WalletTransaction::where('user_id', $order->customer_id)
                    ->where('scheduled_trip_order_id', $order->id)
                    ->where('type', 'refund')
                    ->where('description', 'like', '%canceled%')
                    ->exists();

                if (!$hasFullCancelRefund && $orderTotal > 0) {
                    $lockedCustomer = User::where('id', $order->customer_id)->lockForUpdate()->first();
                    if ($lockedCustomer) {
                        $refunded = $orderTotal;
                        $lockedCustomer->increment('credit', $refunded);
                        $newBalance = round((float) $lockedCustomer->fresh()->credit, 3);

                        WalletTransaction::create([
                            'user_id'                 => $lockedCustomer->id,
                            'amount'                  => $refunded,
                            'type'                    => 'refund',
                            'balance_after'           => $newBalance,
                            'description'             => 'Full refund for canceled Scheduled Trip Order #' . ($order->order_number ?: $order->id),
                            'scheduled_trip_id'       => $order->scheduled_trip_id,
                            'scheduled_trip_order_id' => $order->id,
                        ]);
                    }
                }
            }

            $invoice = Invoice::where('scheduled_trip_order_id', $order->id)->lockForUpdate()->first();
            if ($invoice && $invoice->status !== 'canceled') {
                $invoice->status = 'canceled';
                $invoice->save();
            }
        });

        if ($refunded > 0 && $order->customer_id && ($cust = User::find($order->customer_id))) {
            try {
                $fmt = number_format($refunded, 3);
                $ordCode = $order->order_number ?: ('STO-' . $order->id);
                $cust->notify(new CustomerActivityNotification([
                    'type'         => 'payment',
                    'title'        => "Order Refund Credited · +{$fmt} KWD",
                    'title_en'     => "Order Refund Credited · +{$fmt} KWD",
                    'title_ar'     => "تم استرداد مبلغ الطلب للمحفظة · +{$fmt} د.ك",
                    'title_ur'     => "آرڈر کی رقم والٹ میں واپس · +{$fmt} د.ك",
                    'body'         => "{$fmt} KWD has been refunded to your Salasil Wallet for canceled order #{$ordCode}.",
                    'body_en'      => "{$fmt} KWD has been refunded to your Salasil Wallet for canceled order #{$ordCode}.",
                    'body_ar'      => "تمت إعادة مبلغ {$fmt} د.ك إلى محفظة سلاسل الخاصة بك للطلب الملغي #{$ordCode}.",
                    'body_ur'      => "منسوخ شدہ آرڈر #{$ordCode} کی رقم {$fmt} د.ك آپ کے سلاسل والٹ میں واپس کر دی گئی ہے۔",
                    'reference_id' => $ordCode,
                    'action_route' => '/profile_screen',
                ]));
            } catch (\Throwable $e) {}
        }

        return $refunded;
    }
}
