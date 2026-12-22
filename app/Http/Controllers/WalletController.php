<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use App\Models\WalletTransaction;
use App\Models\User;
use App\Models\Shipment;
use App\Models\ScheduledTrip;

class WalletController extends Controller
{
    /**
     * Display all user wallets, current balances, and transaction history.
     */
    public function AllWallets(Request $request)
    {
        $usersQuery = User::whereIn('role', ['user', 'customer', 'individual_customer', 'company_customer', 'driver'])->orderBy('fname', 'asc');

        if ($request->filled('role')) {
            if (in_array($request->role, ['customer', 'individual_customer'], true)) {
                $usersQuery->whereIn('role', ['customer', 'individual_customer', 'user']);
            } else {
                $usersQuery->where('role', $request->role);
            }
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $usersQuery->where(function($q) use ($search) {
                $q->where('fname', 'like', "%{$search}%")
                  ->orWhere('lname', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $users = $usersQuery->get();

        // Calculate balances for each user (fallback to users.credit when no transaction row exists yet)
        foreach ($users as $user) {
            $lastTxn = WalletTransaction::where('user_id', $user->id)->latest('id')->first();
            $user->current_balance = $lastTxn ? (float) $lastTxn->balance_after : (float) ($user->credit ?? 0.00);
            $user->txns_count       = WalletTransaction::where('user_id', $user->id)->count();
            $user->last_activity    = $lastTxn ? $lastTxn->created_at->format('Y-m-d H:i') : '—';
        }

        // Global Statistics
        $totalDeposits = WalletTransaction::whereIn('type', ['deposit', 'trip_earnings', 'refund'])->sum('amount');
        $totalDeductions = WalletTransaction::whereIn('type', ['withdrawal', 'commission_deduction'])->sum('amount');

        $stats = [
            'total_wallets'    => $users->count(),
            'total_balance'    => $users->sum('current_balance'),
            'total_deposits'   => $totalDeposits,
            'total_deductions' => $totalDeductions,
        ];

        // All recent transactions for tab
        $recentTransactions = WalletTransaction::with(['user', 'shipment', 'scheduledTrip'])->latest()->limit(100)->get();

        // Driver Bank Withdrawal Requests (structured columns + backward-compatible description parsing)
        $hasTrackingCols = Schema::hasColumn('wallet_transactions', 'withdrawal_status');
        $rawWithdrawals = WalletTransaction::with('user')
            ->where('type', 'withdrawal')
            ->where(function ($q) use ($hasTrackingCols) {
                $q->where('description', 'like', '%Bank Withdrawal Request%');
                if ($hasTrackingCols) {
                    $q->orWhereNotNull('withdrawal_status');
                }
            })
            ->latest('id')
            ->limit(100)
            ->get();

        $withdrawalRequests = [];
        $pendingWithdrawalsCount = 0;

        foreach ($rawWithdrawals as $w) {
            $desc = (string) ($w->description ?? '');
            $bankName = ($hasTrackingCols && !empty($w->bank_name)) ? trim((string) $w->bank_name) : '—';
            $iban = ($hasTrackingCols && !empty($w->iban)) ? trim((string) $w->iban) : '—';
            $holder = ($hasTrackingCols && !empty($w->account_holder)) ? trim((string) $w->account_holder) : '—';

            if ($bankName === '—' && preg_match('/Bank Withdrawal Request\s*·\s*([^·]+)/i', $desc, $bm)) {
                $bankName = trim($bm[1]);
            }
            if ($iban === '—' && preg_match('/IBAN:\s*([^·]+)/i', $desc, $im)) {
                $iban = trim($im[1]);
            }
            if ($holder === '—' && preg_match('/Holder:\s*([^·]+)/i', $desc, $hm)) {
                $holder = trim($hm[1]);
            }

            $storedStatus = ($hasTrackingCols && !empty($w->withdrawal_status))
                ? strtolower(trim((string) $w->withdrawal_status))
                : '';

            if ($storedStatus !== '') {
                $wStatus = $storedStatus;
            } elseif (stripos($desc, 'Rejected') !== false) {
                $wStatus = 'rejected';
            } elseif (stripos($desc, 'Transferred') !== false || stripos($desc, 'Completed') !== false) {
                $wStatus = 'transferred';
            } else {
                $wStatus = 'pending';
            }

            if ($wStatus === 'pending' || $wStatus === 'processing') {
                $pendingWithdrawalsCount++;
            }

            $proofFile = ($hasTrackingCols && !empty($w->transfer_proof_file)) ? (string) $w->transfer_proof_file : null;
            $proofUrl = $proofFile ? asset('upload/withdrawal_proofs/' . $proofFile) : null;
            $proofIsPdf = $proofFile ? (strtolower(pathinfo($proofFile, PATHINFO_EXTENSION)) === 'pdf') : false;
            $transferRef = ($hasTrackingCols && !empty($w->transfer_reference)) ? (string) $w->transfer_reference : null;
            $adminNote = ($hasTrackingCols && !empty($w->admin_note)) ? (string) $w->admin_note : null;
            $processedAt = ($hasTrackingCols && !empty($w->processed_at)) ? \Carbon\Carbon::parse($w->processed_at) : null;

            $refNumber = 'WDR-' . ($w->created_at ? $w->created_at->format('Y-md') : date('Y-md')) . '-' . str_pad((string) $w->id, 4, '0', STR_PAD_LEFT);

            $withdrawalRequests[] = (object) [
                'id'                 => $w->id,
                'ref_number'         => $refNumber,
                'user'               => $w->user,
                'amount'             => (float) $w->amount,
                'balance_after'      => (float) $w->balance_after,
                'bank_name'          => $bankName,
                'iban'               => $iban,
                'holder'             => $holder,
                'description'        => $desc,
                'status'             => $wStatus,
                'transfer_reference' => $transferRef,
                'proof_file'         => $proofFile,
                'proof_url'          => $proofUrl,
                'proof_is_pdf'       => $proofIsPdf,
                'admin_note'         => $adminNote,
                'processed_at'       => $processedAt,
                'created_at'         => $w->created_at,
            ];
        }

        $stats['pending_withdrawals'] = $pendingWithdrawalsCount;

        return view('admin.backend.wallet.all_wallets', compact(
            'users',
            'stats',
            'recentTransactions',
            'withdrawalRequests',
            'pendingWithdrawalsCount'
        ));
    }

    /**
     * Show form to record a deposit or withdrawal transaction for a user.
     */
    public function AddTransaction(Request $request)
    {
        $users = User::whereIn('role', ['user', 'customer', 'individual_customer', 'company_customer', 'driver'])->orderBy('fname', 'asc')->get();
        $selectedUserId = $request->user_id ?: null;

        $shipments = Shipment::orderBy('id', 'desc')->limit(100)->get(['id', 'shipment_name']);
        $trips     = ScheduledTrip::with(['route.originCity', 'route.destinationCity'])->orderBy('id', 'desc')->limit(100)->get();

        return view('admin.backend.wallet.add_transaction', compact('users', 'selectedUserId', 'shipments', 'trips'));
    }

    /**
     * Store new transaction and recalculate balance_after.
     */
    public function StoreTransaction(Request $request)
    {
        $request->validate([
            'user_id'           => 'required|exists:users,id',
            'type'              => 'required|in:deposit,withdrawal,trip_earnings,commission_deduction,refund',
            'amount'            => 'required|numeric|min:0.01',
            'description'       => 'nullable|string|max:255',
            'shipment_id'       => 'nullable|exists:shipments,id',
            'scheduled_trip_id' => 'nullable|exists:scheduled_trips,id',
        ]);

        $userId = $request->user_id;
        $amount = (float) $request->amount;
        $type   = $request->type;

        $targetUser = User::find($userId);
        $lastTxn = WalletTransaction::where('user_id', $userId)->latest('id')->first();
        $currentBalance = $lastTxn ? (float) $lastTxn->balance_after : (float) ($targetUser->credit ?? 0.00);

        if (in_array($type, ['deposit', 'trip_earnings', 'refund'])) {
            $newBalance = round($currentBalance + $amount, 3);
        } else {
            $newBalance = round($currentBalance - $amount, 3);
        }

        $txn = WalletTransaction::create([
            'user_id'           => $userId,
            'amount'            => $amount,
            'type'              => $type,
            'balance_after'     => $newBalance,
            'description'       => $request->description ?: (ucfirst(str_replace('_', ' ', $type)) . ' transaction'),
            'shipment_id'       => $request->shipment_id ?: null,
            'scheduled_trip_id' => $request->scheduled_trip_id ?: null,
        ]);
        $targetUser = User::find($userId);
        if ($targetUser) {
            $targetUser->credit = $newBalance;
            $targetUser->save();
        }


        try {
            if ($targetUser = User::find($userId)) {
                $isCredit = in_array($type, ['deposit', 'trip_earnings', 'refund']);
                $targetUser->notify(new \App\Notifications\CustomerActivityNotification([
                    'title'        => $isCredit ? 'Wallet Balance Credited' : 'Wallet Deduction',
                    'body'         => ($request->description ?: ucfirst(str_replace('_', ' ', $type))) . ' — Amount: ' . number_format($amount, 3) . ' KWD (Balance: ' . number_format($newBalance, 3) . ' KWD)',
                    'type'         => 'payment',
                    'reference_id' => 'TXN-' . $txn->id,
                    'action_route' => '/profile_screen',
                ]));
            }
        } catch (\Throwable $ignoreWalletNotif) {}

        $notification = [
            'message'    => 'Wallet Transaction Recorded! New Balance: KWD ' . number_format($newBalance, 2),
            'alert-type' => 'success'
        ];

        return redirect()->route('all.wallets')->with($notification);
    }

    /**
     * Show form to edit transaction.
     */
    public function EditTransaction($id)
    {
        $transaction = WalletTransaction::with(['user', 'shipment', 'scheduledTrip'])->findOrFail($id);
        $users       = User::whereIn('role', ['user', 'customer', 'individual_customer', 'company_customer', 'driver'])->orderBy('fname', 'asc')->get();
        $shipments   = Shipment::orderBy('id', 'desc')->limit(100)->get(['id', 'shipment_name']);
        $trips       = ScheduledTrip::with(['route.originCity', 'route.destinationCity'])->orderBy('id', 'desc')->limit(100)->get();

        return view('admin.backend.wallet.edit_transaction', compact('transaction', 'users', 'shipments', 'trips'));
    }

    /**
     * Update transaction and recalculate balance history for user.
     */
    public function UpdateTransaction(Request $request)
    {
        $id  = $request->id;
        $txn = WalletTransaction::findOrFail($id);

        $request->validate([
            'user_id'           => 'required|exists:users,id',
            'type'              => 'required|in:deposit,withdrawal,trip_earnings,commission_deduction,refund',
            'amount'            => 'required|numeric|min:0.01',
            'description'       => 'nullable|string|max:255',
            'shipment_id'       => 'nullable|exists:shipments,id',
            'scheduled_trip_id' => 'nullable|exists:scheduled_trips,id',
        ]);

        $oldUserId = $txn->user_id;

        $txn->update([
            'user_id'           => $request->user_id,
            'type'              => $request->type,
            'amount'            => $request->amount,
            'description'       => $request->description,
            'shipment_id'       => $request->shipment_id ?: null,
            'scheduled_trip_id' => $request->scheduled_trip_id ?: null,
        ]);

        // Recalculate ledger for user(s)
        $this->recalculateUserLedger($oldUserId);
        if ($oldUserId != $request->user_id) {
            $this->recalculateUserLedger($request->user_id);
        }

        $notification = [
            'message'    => 'Wallet Transaction #' . $id . ' Updated & Ledger Recalculated!',
            'alert-type' => 'success'
        ];

        return redirect()->route('all.wallets')->with($notification);
    }

    /**
     * Delete transaction and recalculate balance history.
     */
    public function DeleteTransaction($id)
    {
        $txn = WalletTransaction::findOrFail($id);
        $userId = $txn->user_id;
        $txn->delete();

        $this->recalculateUserLedger($userId);

        $notification = [
            'message'    => 'Wallet Transaction Deleted & Balance Recalculated!',
            'alert-type' => 'success'
        ];

        return redirect()->back()->with($notification);
    }

    /**
     * AJAX: Fetch complete transaction ledger for a user for Modal Drawer.
     */
    public function GetUserWalletLogAjax($user_id)
    {
        $user = User::find($user_id);
        if (!$user) {
            return response()->json(['status' => 'error', 'message' => 'User not found.'], 404);
        }

        $txns = WalletTransaction::with(['shipment', 'scheduledTrip'])
                                 ->where('user_id', $user_id)
                                 ->orderBy('id', 'desc')
                                 ->get();

        $lastTxn = $txns->first();
        $currentBalance = $lastTxn ? (float) $lastTxn->balance_after : 0.00;

        $list = [];
        foreach ($txns as $t) {
            $list[] = [
                'id'            => $t->id,
                'type'          => $t->type,
                'type_label'    => ucfirst(str_replace('_', ' ', $t->type)),
                'amount'        => number_format($t->amount, 2),
                'balance_after' => number_format($t->balance_after, 2),
                'description'   => $t->description ?: '—',
                'shipment'      => $t->shipment ? ('Shipment #' . $t->shipment->id) : null,
                'scheduled_trip'=> $t->scheduledTrip ? ('Trip #' . $t->scheduledTrip->id) : null,
                'date'          => $t->created_at ? $t->created_at->format('Y-m-d H:i') : '—',
            ];
        }

        return response()->json([
            'status' => 'success',
            'user'   => [
                'id'              => $user->id,
                'name'            => $user->fname . ' ' . ($user->lname ?? ''),
                'email'           => $user->email,
                'role'            => ucfirst(str_replace('_', ' ', $user->role)),
                'current_balance' => number_format($currentBalance, 2),
            ],
            'transactions' => $list
        ]);
    }

    /**
     * Confirm a pending driver bank withdrawal request as Transferred with MANDATORY payment proof upload.
     */
    public function ApproveWithdrawal(Request $request, $id)
    {
        $request->validate([
            'proof_file'   => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
            'transfer_ref' => 'nullable|string|max:120',
            'admin_note'   => 'nullable|string|max:255',
        ], [
            'proof_file.required' => 'Please attach a bank transfer proof document (Image or PDF) before confirming payment.',
            'proof_file.mimes'    => 'Proof file must be a JPG, PNG, WEBP image or PDF document.',
            'proof_file.max'      => 'Proof file size must not exceed 10MB.',
        ]);

        $txn = WalletTransaction::with('user')->where('type', 'withdrawal')->findOrFail($id);
        $desc = (string) ($txn->description ?? '');
        $hasTrackingCols = Schema::hasColumn('wallet_transactions', 'withdrawal_status');

        $alreadyRejected = ($hasTrackingCols && $txn->withdrawal_status === 'rejected')
            || stripos($desc, 'Rejected') !== false;
        if ($alreadyRejected) {
            return redirect()->route('all.wallets', ['tab' => 'withdrawals'])->with([
                'message'    => 'This withdrawal request was already rejected and refunded.',
                'alert-type' => 'warning',
            ]);
        }

        $alreadyTransferred = ($hasTrackingCols && $txn->withdrawal_status === 'transferred')
            || stripos($desc, 'Transferred') !== false
            || stripos($desc, 'Completed') !== false;

        if (!$alreadyTransferred) {
            // Save mandatory payment proof file
            $file = $request->file('proof_file');
            $uploadDir = public_path('upload/withdrawal_proofs');
            if (!File::exists($uploadDir)) {
                File::makeDirectory($uploadDir, 0755, true, true);
            }
            $ext = strtolower((string) ($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'jpg'));
            $fileName = date('YmdHi') . '_wdr_' . $txn->id . '_' . uniqid() . '.' . $ext;
            $file->move($uploadDir, $fileName);

            $cpanelDir = base_path('../public_html/upload/withdrawal_proofs');
            if (is_dir(base_path('../public_html')) && realpath($uploadDir) !== realpath($cpanelDir)) {
                if (!File::exists($cpanelDir)) {
                    File::makeDirectory($cpanelDir, 0755, true, true);
                }
                @copy($uploadDir . '/' . $fileName, $cpanelDir . '/' . $fileName);
            }

            $transferRef = trim((string) $request->input('transfer_ref', ''));
            $adminNote = trim((string) $request->input('admin_note', ''));
            $suffix = ' · Transferred' . ($transferRef !== '' ? " (Ref: {$transferRef})" : '') . ' [' . now()->format('Y-m-d H:i') . ']';
            $txn->description = Str::limit($desc . $suffix, 255, '');

            if ($hasTrackingCols) {
                $txn->withdrawal_status = 'transferred';
                $txn->transfer_reference = $transferRef !== '' ? $transferRef : null;
                $txn->transfer_proof_file = $fileName;
                $txn->admin_note = $adminNote !== '' ? $adminNote : null;
                $txn->processed_at = now();
            }
            $txn->save();

            try {
                if ($txn->user) {
                    $refNumber = 'WDR-' . ($txn->created_at ? $txn->created_at->format('Y-md') : date('Y-md')) . '-' . str_pad((string) $txn->id, 4, '0', STR_PAD_LEFT);
                    $txn->user->notify(new \App\Notifications\CustomerActivityNotification([
                        'title'        => "Bank Transfer Completed · {$refNumber}",
                        'body'         => 'Your withdrawal of ' . number_format((float) $txn->amount, 3) . ' KWD has been transferred to your bank account. Transfer proof receipt is now available in Earnings & Payouts.' . ($transferRef !== '' ? " Reference: {$transferRef}." : ''),
                        'type'         => 'payment',
                        'reference_id' => $refNumber,
                        'action_route' => '/driver_earnings_screen',
                    ]));
                }
            } catch (\Throwable $ignoreNotif) {
            }
        }

        return redirect()->route('all.wallets', ['tab' => 'withdrawals'])->with([
            'message'    => 'Bank transfer confirmed with payment proof attached and driver notified!',
            'alert-type' => 'success',
        ]);
    }

    /**
     * Reject a pending driver bank withdrawal request and refund the deducted amount back to wallet.
     */
    public function RejectWithdrawal(Request $request, $id)
    {
        $reason = trim((string) $request->input('reason', ''));
        $hasTrackingCols = Schema::hasColumn('wallet_transactions', 'withdrawal_status');

        $outcome = DB::transaction(function () use ($id, $reason, $hasTrackingCols) {
            $txn = WalletTransaction::where('type', 'withdrawal')->lockForUpdate()->findOrFail($id);
            $desc = (string) ($txn->description ?? '');

            if (($hasTrackingCols && $txn->withdrawal_status === 'rejected') || stripos($desc, 'Rejected') !== false) {
                return ['already' => 'rejected', 'txn' => $txn];
            }
            if (($hasTrackingCols && $txn->withdrawal_status === 'transferred') || stripos($desc, 'Transferred') !== false || stripos($desc, 'Completed') !== false) {
                return ['already' => 'transferred', 'txn' => $txn];
            }

            $user = User::where('id', $txn->user_id)->lockForUpdate()->first();
            $lastTxn = WalletTransaction::where('user_id', $txn->user_id)->latest('id')->first();
            $currentBalance = $lastTxn ? (float) $lastTxn->balance_after : ($user ? (float) ($user->credit ?? 0.0) : 0.0);
            $refundAmount = (float) $txn->amount;
            $newBalance = round($currentBalance + $refundAmount, 3);

            $suffix = ' · Rejected' . ($reason !== '' ? " ({$reason})" : '') . ' [' . now()->format('Y-m-d H:i') . ']';
            $txn->description = Str::limit($desc . $suffix, 255, '');
            if ($hasTrackingCols) {
                $txn->withdrawal_status = 'rejected';
                $txn->admin_note = $reason !== '' ? $reason : null;
                $txn->processed_at = now();
            }
            $txn->save();

            $refNumber = 'WDR-' . ($txn->created_at ? $txn->created_at->format('Y-md') : date('Y-md')) . '-' . str_pad((string) $txn->id, 4, '0', STR_PAD_LEFT);
            $refundDesc = "Refund for rejected withdrawal {$refNumber}" . ($reason !== '' ? " · {$reason}" : '');

            WalletTransaction::create([
                'user_id'       => $txn->user_id,
                'amount'        => $refundAmount,
                'type'          => 'refund',
                'balance_after' => $newBalance,
                'description'   => Str::limit($refundDesc, 255, ''),
            ]);

            if ($user) {
                $user->credit = $newBalance;
                $user->save();
            }

            return [
                'already'     => null,
                'txn'         => $txn,
                'user'        => $user,
                'new_balance' => $newBalance,
                'ref_number'  => $refNumber,
            ];
        });

        if ($outcome['already'] === 'rejected') {
            return redirect()->route('all.wallets', ['tab' => 'withdrawals'])->with([
                'message'    => 'This withdrawal request was already rejected and refunded.',
                'alert-type' => 'warning',
            ]);
        }
        if ($outcome['already'] === 'transferred') {
            return redirect()->route('all.wallets', ['tab' => 'withdrawals'])->with([
                'message'    => 'Cannot reject a withdrawal that was already transferred.',
                'alert-type' => 'error',
            ]);
        }

        try {
            if (!empty($outcome['user'])) {
                $outcome['user']->notify(new \App\Notifications\CustomerActivityNotification([
                    'title'        => "Withdrawal Rejected & Refunded · {$outcome['ref_number']}",
                    'body'         => 'Your withdrawal request of ' . number_format((float) $outcome['txn']->amount, 3) . ' KWD was rejected and refunded to your wallet.' . ($reason !== '' ? " Reason: {$reason}." : '') . ' Current balance: ' . number_format((float) $outcome['new_balance'], 3) . ' KWD.',
                    'type'         => 'payment',
                    'reference_id' => $outcome['ref_number'],
                    'action_route' => '/driver_earnings_screen',
                ]));
            }
        } catch (\Throwable $ignoreNotif) {
        }

        return redirect()->route('all.wallets', ['tab' => 'withdrawals'])->with([
            'message'    => 'Withdrawal rejected and KWD ' . number_format((float) $outcome['txn']->amount, 3) . ' refunded to driver wallet!',
            'alert-type' => 'success',
        ]);
    }

    /**
     * Helper: Recalculate all balance_after values for a user in chronological order.
     */
    private function recalculateUserLedger($userId)
    {
        $txns = WalletTransaction::where('user_id', $userId)->orderBy('id', 'asc')->get();
        $runningBalance = 0.00;

        foreach ($txns as $t) {
            $amt = (float) $t->amount;
            if (in_array($t->type, ['deposit', 'trip_earnings', 'refund'])) {
                $runningBalance += $amt;
            } else {
                $runningBalance -= $amt;
            }
            $t->balance_after = $runningBalance;
            $t->save();
        }

        $targetUser = User::find($userId);
        if ($targetUser) {
            $targetUser->credit = $runningBalance;
            $targetUser->save();
        }
    }
}
