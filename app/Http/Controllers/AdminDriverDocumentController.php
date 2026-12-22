<?php

namespace App\Http\Controllers;

use App\Models\DriverSharedDocument;
use App\Models\ScheduledTripOrder;
use App\Models\User;
use App\Services\DriverSharedDocumentService;
use Illuminate\Http\Request;

class AdminDriverDocumentController extends Controller
{
    /**
     * Admin screen to send documents/images directly to any driver at any time
     * and track driver read-receipts across all shared documents.
     */
    public function index(Request $request)
    {
        DriverSharedDocumentService::ensureTable();

        $excludeCompanyCopies = function ($q) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('driver_shared_documents', 'is_company_copy')) {
                $q->where(function ($sq) {
                    $sq->whereNull('is_company_copy')->orWhere('is_company_copy', 0);
                });
            }
        };

        $query = DriverSharedDocument::with(['driver.driverProfile', 'order', 'sender'])
            ->where($excludeCompanyCopies)
            ->latest();

        if ($request->filled('driver_id')) {
            $query->where('driver_id', (int) $request->driver_id);
        }

        if ($request->filled('sender_role')) {
            $query->where('sender_role', $request->sender_role);
        }

        if ($request->filled('seen_status')) {
            if ($request->seen_status === 'seen') {
                $query->whereNotNull('seen_at');
            } elseif ($request->seen_status === 'unread') {
                $query->whereNull('seen_at');
            }
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('note', 'like', "%{$search}%")
                  ->orWhere('doc_uid', 'like', "%{$search}%")
                  ->orWhereHas('driver', function ($dq) use ($search) {
                      $dq->where('fname', 'like', "%{$search}%")
                         ->orWhere('lname', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%")
                         ->orWhere('client_code', 'like', "%{$search}%");
                  })
                  ->orWhereHas('order', function ($oq) use ($search) {
                      $oq->where('order_number', 'like', "%{$search}%");
                  });
            });
        }

        $documents = $query->paginate(25)->withQueryString();

        $stats = [
            'total'         => DriverSharedDocument::where($excludeCompanyCopies)->count(),
            'admin_sent'    => DriverSharedDocument::where($excludeCompanyCopies)->where('sender_role', 'admin')->count(),
            'customer_sent' => DriverSharedDocument::where($excludeCompanyCopies)->where('sender_role', 'customer')->count(),
            'seen'          => DriverSharedDocument::where($excludeCompanyCopies)->whereNotNull('seen_at')->count(),
            'unread'        => DriverSharedDocument::where($excludeCompanyCopies)->whereNull('seen_at')->count(),
        ];

        $drivers = User::where('role', 'driver')
            ->with('driverProfile')
            ->orderBy('fname', 'asc')
            ->get();

        $orders = ScheduledTripOrder::with(['customer', 'driver'])
            ->whereNotIn('status', ['canceled', 'cancelled'])
            ->latest()
            ->take(200)
            ->get();

        $preselectedDriverId = $request->query('send_to_driver');
        $preselectedOrderId = $request->query('order_id');

        return view('admin.backend.driver_documents.shared_documents', compact(
            'documents',
            'stats',
            'drivers',
            'orders',
            'preselectedDriverId',
            'preselectedOrderId'
        ));
    }

    /**
     * Store & immediately dispatch a document/image from Administration to a driver (or all drivers on an order).
     */
    public function store(Request $request)
    {
        $request->validate([
            'driver_id' => 'required',
            'order_id'  => 'nullable|exists:scheduled_trip_orders,id',
            'title'     => 'required|string|max:255',
            'note'      => 'nullable|string|max:1000',
            'file'      => 'required|file|max:20480',
        ]);

        $adminUser = $request->user();
        $adminName = $adminUser
            ? (trim(($adminUser->fname ?? '') . ' ' . ($adminUser->lname ?? '')) ?: 'Salasil Administration')
            : 'Salasil Administration';

        $order = $request->filled('order_id')
            ? ScheduledTripOrder::with(['scheduledTrip.route.originCity', 'scheduledTrip.route.destinationCity', 'pickupCity', 'dropoffCity', 'customer'])->find($request->order_id)
            : null;

        $meta = [
            'title'       => trim($request->title),
            'note'        => $request->filled('note') ? trim($request->note) : null,
            'sender_role' => 'admin',
            'sender_id'   => $adminUser ? $adminUser->id : null,
            'sender_name' => $adminName,
        ];

        $driverInput = $request->input('driver_id');

        if ($driverInput === 'order_drivers' && $order) {
            $result = DriverSharedDocumentService::appendDocumentToOrder($order, $request->file('file'), $meta);
            $count = $result['notified_drivers_count'];
            $msg = "Document \"{$meta['title']}\" sent to Order #{$order->order_number}"
                . ($count > 0 ? " and notified {$count} driver(s)." : '.');
        } else {
            $driverId = (int) $driverInput;
            $driver = User::where('role', 'driver')->findOrFail($driverId);
            DriverSharedDocumentService::sendDirectAdminDocument($driverId, $request->file('file'), $meta, $order);
            $drvName = trim(($driver->fname ?? '') . ' ' . ($driver->lname ?? '')) ?: ('Driver #' . $driver->id);
            $msg = "Document \"{$meta['title']}\" sent to {$drvName} with instant notification.";
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status'  => 'success',
                'message' => $msg,
            ]);
        }

        return redirect()->route('admin.driver.shared.documents')->with([
            'message'    => $msg,
            'alert-type' => 'success',
        ]);
    }

    /**
     * Delete a shared document record.
     */
    public function destroy($id)
    {
        DriverSharedDocumentService::ensureTable();
        $row = DriverSharedDocument::find($id);
        if ($row) {
            $docUid = $row->doc_uid;
            if ($row->scheduled_trip_order_id) {
                $ord = ScheduledTripOrder::find($row->scheduled_trip_order_id);
                if ($ord && is_array($ord->documents)) {
                    $filtered = array_values(array_filter($ord->documents, function ($d) use ($docUid) {
                        return !is_array($d) || (($d['doc_id'] ?? '') !== $docUid);
                    }));
                    $ord->documents = count($filtered) ? $filtered : null;
                    $ord->save();
                }
            }
            DriverSharedDocument::where('doc_uid', $docUid)->where('id', '!=', $row->id)->delete();
            $row->delete();
        }

        return redirect()->back()->with([
            'message'    => 'Shared document removed successfully.',
            'alert-type' => 'info',
        ]);
    }
}
