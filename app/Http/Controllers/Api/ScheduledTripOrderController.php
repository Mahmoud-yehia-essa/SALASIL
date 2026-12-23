<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ScheduledTripOrder;
use App\Models\ScheduledTrip;
use App\Models\ScheduledTripDriverInvitation;
use App\Models\Invoice;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\DriverSharedDocumentService;
use App\Support\TripTranslationHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ScheduledTripOrderController extends Controller
{
    /**
     * List all scheduled trip orders with filters & pagination.
     */
    public function index(Request $request)
    {
        $query = ScheduledTripOrder::with([
            'scheduledTrip.route.originCountry:id,name_ar,name_en,name_ur,code',
            'scheduledTrip.route.originCity:id,name_ar,name_en,name_ur',
            'scheduledTrip.route.destinationCountry:id,name_ar,name_en,name_ur,code',
            'scheduledTrip.route.destinationCity:id,name_ar,name_en,name_ur',
            'customer:id,fname,lname,phone,email,photo,client_code',
            'driver:id,fname,lname,phone,country_code,email,photo,client_code',
            'truckType',
            'truckSubType',
            'shipmentType',
            'shipmentNature',
            'pickupCountry:id,name_ar,name_en,name_ur',
            'pickupCity:id,name_ar,name_en,name_ur',
            'dropoffCountry:id,name_ar,name_en,name_ur',
            'dropoffCity:id,name_ar,name_en,name_ur',
            'invoice',
            'proofOfDelivery',
            'proofOfDeliveries',
            'driverInvitations.driver:id,fname,lname,phone,country_code,photo,client_code,is_verified',
            'driverInvitations.driver.driverProfile:id,user_id,plate_number,truck_type_id',
            'driverInvitations.driverTruck.truckType',
        ])->latest();

        // Scope non-admin customer requests strictly to their own orders
        $authUser = $request->user('sanctum') ?? $request->user();
        if ($authUser && in_array(strtolower((string) ($authUser->role ?? '')), ['individual_customer', 'company_customer', 'customer', 'user'], true)) {
            $query->where('customer_id', $authUser->id);
        }

        // Filters
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('scheduled_trip_id')) {
            $query->where('scheduled_trip_id', $request->scheduled_trip_id);
        }

        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        if ($request->filled('driver_id')) {
            $query->where('driver_id', $request->driver_id);
        }

        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }

        // Search
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                  ->orWhere('id', 'like', "%{$search}%")
                  ->orWhere('shipment_name', 'like', "%{$search}%")
                  ->orWhereHas('customer', function ($cq) use ($search) {
                      $cq->where('fname', 'like', "%{$search}%")
                         ->orWhere('lname', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%");
                  });
            });
        }

        $orders = $query->paginate($request->input('per_page', 20));

        return response()->json([
            'status'  => true,
            'message' => 'Scheduled trip orders retrieved successfully',
            'data'    => $orders
        ], 200);
    }

    /**
     * Get orders related to the authenticated user (as customer or driver).
     */
    public function myOrders(Request $request)
    {
        $user = $request->user('sanctum') ?? $request->user();

        $query = ScheduledTripOrder::with([
            'scheduledTrip.route.originCountry:id,name_ar,name_en,name_ur,code',
            'scheduledTrip.route.originCity:id,name_ar,name_en,name_ur',
            'scheduledTrip.route.destinationCountry:id,name_ar,name_en,name_ur,code',
            'scheduledTrip.route.destinationCity:id,name_ar,name_en,name_ur',
            'scheduledTrip.truckType',
            'customer:id,fname,lname,phone,email,photo,client_code',
            'driver:id,fname,lname,phone,country_code,email,photo,client_code',
            'truckType',
            'truckSubType',
            'shipmentType',
            'shipmentNature',
            'pickupCountry:id,name_ar,name_en,name_ur',
            'pickupCity:id,name_ar,name_en,name_ur',
            'dropoffCountry:id,name_ar,name_en,name_ur',
            'dropoffCity:id,name_ar,name_en,name_ur',
            'invoice',
            'proofOfDelivery',
            'proofOfDeliveries',
            'driverInvitations.driver:id,fname,lname,phone,country_code,photo,client_code,is_verified',
            'driverInvitations.driver.driverProfile:id,user_id,plate_number,truck_type_id',
            'driverInvitations.driverTruck.truckType',
        ])->latest();

        if ($user) {
            if ($user->role === 'driver') {
                $query->where('driver_id', $user->id);
            } else {
                $query->where('customer_id', $user->id);
            }
        } elseif ($request->filled('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        } elseif ($request->filled('driver_id')) {
            $query->where('driver_id', $request->driver_id);
        }

        // Status Filter
        if ($request->filled('status')) {
            $status = strtolower(trim($request->status));
            if ($status === 'active') {
                $query->whereIn('status', ['confirmed', 'arrived_pickup', 'loaded', 'in_transit', 'arrived_dropoff']);
            } elseif ($status === 'pending') {
                $query->whereIn('status', ['new']);
            } elseif ($status === 'delivered') {
                $query->whereIn('status', ['delivered', 'completed']);
            } elseif ($status === 'canceled' || $status === 'cancelled') {
                $query->whereIn('status', ['canceled']);
            } elseif ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        // Search Filter
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                  ->orWhere('id', 'like', "%{$search}%")
                  ->orWhere('shipment_name', 'like', "%{$search}%")
                  ->orWhere('goods_description', 'like', "%{$search}%")
                  ->orWhereHas('scheduledTrip.route.originCity', function ($oc) use ($search) {
                      $oc->where('name_en', 'like', "%{$search}%")->orWhere('name_ar', 'like', "%{$search}%");
                  })
                  ->orWhereHas('scheduledTrip.route.destinationCity', function ($dc) use ($search) {
                      $dc->where('name_en', 'like', "%{$search}%")->orWhere('name_ar', 'like', "%{$search}%");
                  })
                  ->orWhereHas('pickupCity', function ($pc) use ($search) {
                      $pc->where('name_en', 'like', "%{$search}%")->orWhere('name_ar', 'like', "%{$search}%");
                  })
                  ->orWhereHas('dropoffCity', function ($dc) use ($search) {
                      $dc->where('name_en', 'like', "%{$search}%")->orWhere('name_ar', 'like', "%{$search}%");
                  })
                  ->orWhereHas('truckType', function ($tt) use ($search) {
                      $tt->where('name_en', 'like', "%{$search}%")->orWhere('name_ar', 'like', "%{$search}%");
                  });
            });
        }

        $perPage = $request->input('per_page', 50);
        $paginated = $query->paginate($perPage);
        $paginated->getCollection()->transform(function ($order) {
            return $this->attachFleetProgress($order);
        });

        return response()->json([
            'status'     => true,
            'message'    => 'My scheduled trip orders retrieved successfully',
            'data'       => $paginated->items(),
            'pagination' => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
            ]
        ], 200);
    }

    /**
     * Get KPI statistics.
     */
    public function statistics()
    {
        $stats = [
            'total'       => ScheduledTripOrder::count(),
            'new'         => ScheduledTripOrder::where('status', 'new')->count(),
            'confirmed'   => ScheduledTripOrder::where('status', 'confirmed')->count(),
            'loaded'      => ScheduledTripOrder::where('status', 'loaded')->count(),
            'in_transit'  => ScheduledTripOrder::where('status', 'in_transit')->count(),
            'delivered'   => ScheduledTripOrder::where('status', 'delivered')->count(),
            'canceled'    => ScheduledTripOrder::where('status', 'canceled')->count(),
            'unpaid'      => ScheduledTripOrder::where('payment_status', 'unpaid')->count(),
            'paid'        => ScheduledTripOrder::where('payment_status', 'paid')->count(),
            'total_sales' => (float) ScheduledTripOrder::where('status', '!=', 'canceled')->sum('total_price'),
        ];

        return response()->json([
            'status'  => true,
            'message' => 'Scheduled trip orders statistics retrieved successfully',
            'data'    => $stats
        ], 200);
    }

    /**
     * Show single order details with relations.
     */
    public function show($id)
    {
        $order = ScheduledTripOrder::with([
            'scheduledTrip.route.originCountry',
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCountry',
            'scheduledTrip.route.destinationCity',
            'customer.companyProfile',
            'driver',
            'truckType',
            'truckSubType',
            'shipmentType',
            'shipmentNature',
            'pickupCountry',
            'pickupCity',
            'dropoffCountry',
            'dropoffCity',
            'invoice',
            'proofOfDelivery',
            'proofOfDeliveries',
            'driverInvitations.driver:id,fname,lname,phone,country_code,photo,client_code,is_verified',
            'driverInvitations.driver.driverProfile:id,user_id,plate_number,truck_type_id',
            'driverInvitations.driverTruck.truckType',
        ])->find($id);

        if (!$order) {
            return response()->json([
                'status'  => false,
                'message' => 'Scheduled trip order not found'
            ], 404);
        }

        $this->attachFleetProgress($order);

        return response()->json([
            'status'  => true,
            'message' => 'Scheduled trip order retrieved successfully',
            'data'    => $order
        ], 200);
    }

    /**
     * Append live fleet acceptance & driver assignment breakdown without leaking driver payout fields.
     */
    private function attachFleetProgress(ScheduledTripOrder $order): ScheduledTripOrder
    {
        $required = max(1, (int) ($order->number_of_trucks ?: $order->booked_capacity ?: 1));
        $acceptedInvitations = ($order->relationLoaded('driverInvitations')
            ? $order->driverInvitations
            : $order->driverInvitations()->with(['driver.driverProfile', 'driverTruck.truckType'])->get())
            ->whereIn('status', ['accepted', 'completed'])
            ->values();

        $acceptedCount = $acceptedInvitations->count();
        $podsCollection = $order->relationLoaded('proofOfDeliveries')
            ? $order->proofOfDeliveries
            : $order->proofOfDeliveries()->get();

        $buildPhotoUrl = function (?string $photo): ?string {
            if (empty($photo)) {
                return null;
            }
            if (str_starts_with($photo, 'http://') || str_starts_with($photo, 'https://')) {
                return $photo;
            }
            if (str_starts_with($photo, 'upload/')) {
                return url($photo);
            }
            return url('upload/user_images/' . ltrim($photo, '/'));
        };

        $assignedDrivers = $acceptedInvitations->values()->map(function ($inv, $idx) use ($order, $required, $podsCollection, $buildPhotoUrl) {
            $drv = $inv->driver;
            $drvName = $drv ? trim(($drv->fname ?? '') . ' ' . ($drv->lname ?? '')) : 'Driver';
            $plate = optional($inv->driverTruck)->plate_number
                ?: optional(optional($drv)->driverProfile)->plate_number;
            $fallbackStage = $inv->status === 'completed'
                ? 'delivered'
                : ($required > 1 ? 'confirmed' : ($order->status ?: 'confirmed'));
            $stage = $inv->driver_stage ?: $fallbackStage;
            $truckType = optional($inv->driverTruck)->truckType ?: $order->truckType ?: optional($order->scheduledTrip)->truckType;

            $matchedPod = $podsCollection->firstWhere('scheduled_trip_invitation_id', $inv->id);
            if (!$matchedPod && $inv->driver_id) {
                $matchedPod = $podsCollection
                    ->where('driver_id', $inv->driver_id)
                    ->sortByDesc('id')
                    ->first();
            }

            $formatDriverPhone = function ($userObj) {
                if (!$userObj) return null;
                $rawPhone = trim((string) ($userObj->phone ?? ''));
                if ($rawPhone === '') return null;
                $cc = trim((string) ($userObj->country_code ?? ''));
                if ($cc !== '' && !str_starts_with($rawPhone, '+') && !str_starts_with($rawPhone, '00')) {
                    $ccDigits = preg_replace('/[^0-9]/', '', $cc);
                    $phoneDigits = preg_replace('/[^0-9]/', '', $rawPhone);
                    if ($ccDigits !== '' && $phoneDigits !== '' && !str_starts_with($phoneDigits, $ccDigits)) {
                        return '+' . $ccDigits . $phoneDigits;
                    }
                }
                return $rawPhone;
            };

            return [
                'slot_number'       => $idx + 1,
                'invitation_id'     => $inv->id,
                'driver_id'         => $inv->driver_id,
                'driver_name'       => $drvName !== '' ? $drvName : 'Driver #' . $inv->driver_id,
                'driver_code'       => $drv->client_code ?? null,
                'driver_phone'      => $formatDriverPhone($drv),
                'driver_photo'      => $drv->photo ?? null,
                'driver_photo_url'  => $buildPhotoUrl($drv->photo ?? null),
                'is_verified'       => (bool) ($drv->is_verified ?? false),
                'truck_plate'       => $plate,
                'truck_type_en'     => $truckType->name_en ?? null,
                'truck_type_ar'     => $truckType->name_ar ?? null,
                'truck_type_ur'     => $truckType->name_ur ?? null,
                'status'            => $inv->status,
                'stage'             => $stage,
                'accepted_at'       => optional($inv->accepted_at ?? $inv->created_at)->toIso8601String(),
                'started_at'        => optional($inv->started_at)->toIso8601String(),
                'completed_at'      => optional($inv->completed_at)->toIso8601String(),
                'updated_at'        => optional($inv->updated_at)->toIso8601String(),
                'proof_of_delivery' => $matchedPod ? (function () use ($matchedPod) {
                    $podNotesTr = TripTranslationHelper::trilingual($matchedPod->notes);
                    return [
                        'id'                => $matchedPod->id,
                        'receiver_name'     => $matchedPod->receiver_name,
                        'receiver_phone'    => $matchedPod->receiver_phone,
                        'receiver_civil_id' => $matchedPod->receiver_civil_id,
                        'notes'             => $matchedPod->notes,
                        'notes_en'          => $podNotesTr['en'],
                        'notes_ar'          => $podNotesTr['ar'],
                        'notes_ur'          => $podNotesTr['ur'],
                        'signature_url'     => $matchedPod->signature_url,
                        'photos_urls'       => $matchedPod->photos_urls,
                        'delivered_at'      => optional($matchedPod->delivered_at ?? $matchedPod->created_at)->toIso8601String(),
                    ];
                })() : null,
            ];
        })->values()->all();

        // Legacy fallback: direct driver_id on order before invitation rows existed.
        // Never treat a stale driver_id on a brand-new/pending/canceled order as an accepted driver!
        $orderStatusLower = strtolower(trim((string) ($order->status ?? '')));
        $orderAllowsLegacyDriver = !in_array($orderStatusLower, ['new', 'pending', 'canceled', 'cancelled'], true);
        if ($acceptedCount === 0 && $order->driver_id && $orderAllowsLegacyDriver) {
            $acceptedCount = 1;
            $drv = $order->relationLoaded('driver') ? $order->driver : User::with('driverProfile')->find($order->driver_id);
            if ($drv) {
                $drvName = trim(($drv->fname ?? '') . ' ' . ($drv->lname ?? ''));
                $truckType = $order->truckType ?: optional($order->scheduledTrip)->truckType;
                $rawLegacyPhone = trim((string) ($drv->phone ?? ''));
                $legacyCc = preg_replace('/[^0-9]/', '', (string) ($drv->country_code ?? ''));
                $legacyDigits = preg_replace('/[^0-9]/', '', $rawLegacyPhone);
                $formattedLegacyPhone = ($rawLegacyPhone !== '' && $legacyCc !== '' && !str_starts_with($rawLegacyPhone, '+') && !str_starts_with($rawLegacyPhone, '00') && !str_starts_with($legacyDigits, $legacyCc))
                    ? ('+' . $legacyCc . $legacyDigits)
                    : ($rawLegacyPhone !== '' ? $rawLegacyPhone : null);

                $assignedDrivers[] = [
                    'invitation_id'    => null,
                    'driver_id'        => $drv->id,
                    'driver_name'      => $drvName !== '' ? $drvName : 'Driver #' . $drv->id,
                    'driver_code'      => $drv->client_code ?? null,
                    'driver_phone'     => $formattedLegacyPhone,
                    'driver_photo'     => $drv->photo ?? null,
                    'driver_photo_url' => $buildPhotoUrl($drv->photo ?? null),
                    'is_verified'      => (bool) ($drv->is_verified ?? false),
                    'truck_plate'      => optional($drv->driverProfile)->plate_number,
                    'truck_type_en'    => $truckType->name_en ?? null,
                    'truck_type_ar'    => $truckType->name_ar ?? null,
                    'truck_type_ur'    => $truckType->name_ur ?? null,
                    'status'           => 'accepted',
                    'stage'            => $order->status ?: 'confirmed',
                    'accepted_at'      => optional($order->updated_at ?? $order->created_at)->toIso8601String(),
                    'started_at'       => null,
                    'completed_at'     => null,
                ];
            }
        }

        // Append customer-assigned external drivers (non-app drivers managed directly by customer/admin)
        \App\Services\TransportCompanyService::ensureSchema();
        $rawExtDrivers = $order->external_drivers;
        if (is_string($rawExtDrivers)) {
            $decodedExt = json_decode($rawExtDrivers, true);
            $rawExtDrivers = is_array($decodedExt) ? $decodedExt : [];
        }
        $externalDrivers = is_array($rawExtDrivers) ? array_values(array_filter($rawExtDrivers, 'is_array')) : [];
        $defaultOrderTruckType = $order->truckType ?: optional($order->scheduledTrip)->truckType;

        foreach ($externalDrivers as $ext) {
            $extStatus = strtolower(trim((string) ($ext['status'] ?? 'accepted')));
            if ($extStatus === 'canceled' || $extStatus === 'cancelled') {
                continue;
            }
            $isExtCompleted = $extStatus === 'completed' || strtolower(trim((string) ($ext['stage'] ?? ''))) === 'delivered';
            $extStage = $isExtCompleted ? 'delivered' : ($ext['stage'] ?? 'in_transit');
            $acceptedCount++;

            $assignedDrivers[] = [
                'slot_number'            => count($assignedDrivers) + 1,
                'invitation_id'          => null,
                'driver_id'              => null,
                'is_external'            => true,
                'ext_id'                 => $ext['ext_id'] ?? ('ext_' . count($assignedDrivers)),
                'driver_name'            => trim((string) ($ext['driver_name'] ?? '')) ?: 'External Driver',
                'driver_code'            => null,
                'driver_phone'           => !empty($ext['driver_phone']) ? trim((string) $ext['driver_phone']) : null,
                'driver_photo'           => null,
                'driver_photo_url'       => null,
                'is_verified'            => false,
                'truck_plate'            => !empty($ext['truck_plate']) ? trim((string) $ext['truck_plate']) : null,
                'truck_type_en'          => $defaultOrderTruckType->name_en ?? null,
                'truck_type_ar'          => $defaultOrderTruckType->name_ar ?? null,
                'truck_type_ur'          => $defaultOrderTruckType->name_ur ?? null,
                'status'                 => $isExtCompleted ? 'completed' : 'accepted',
                'stage'                  => $extStage,
                'accepted_at'            => $ext['assigned_at'] ?? optional($order->updated_at)->toIso8601String(),
                'started_at'             => $ext['assigned_at'] ?? null,
                'completed_at'           => $ext['completed_at'] ?? null,
                'completed_by'           => $ext['completed_by'] ?? null,
                'refunded_driver_payout' => isset($ext['refunded_driver_payout']) ? (float) $ext['refunded_driver_payout'] : 0.0,
                'notes'                  => $ext['notes'] ?? null,
                'proof_of_delivery'      => $isExtCompleted ? [
                    'id'                => null,
                    'receiver_name'     => $ext['receiver_name'] ?? ($order->arrival_contact_name ?: null),
                    'receiver_phone'    => $order->arrival_contact_phone ?: null,
                    'receiver_civil_id' => null,
                    'notes'             => $ext['delivery_notes'] ?? ($ext['notes'] ?? null),
                    'notes_en'          => $ext['delivery_notes'] ?? ($ext['notes'] ?? null),
                    'notes_ar'          => $ext['delivery_notes'] ?? ($ext['notes'] ?? null),
                    'notes_ur'          => $ext['delivery_notes'] ?? ($ext['notes'] ?? null),
                    'signature_url'     => null,
                    'photos_urls'       => [],
                    'delivered_at'      => $ext['completed_at'] ?? null,
                ] : null,
            ];
        }

        // Collect pending direct customer invitations (by DR-XXXXX code) that are still awaiting captain response
        $allLoadedInvs = $order->relationLoaded('driverInvitations')
            ? $order->driverInvitations
            : $order->driverInvitations()->with(['driver.driverProfile', 'driverTruck.truckType'])->get();

        $pendingCutoff = now()->subHours(24);
        $pendingCustomerInvites = $allLoadedInvs
            ->filter(function ($inv) use ($pendingCutoff) {
                if ($inv->status !== 'pending') {
                    return false;
                }
                if (($inv->invited_by ?? null) !== 'customer') {
                    return false;
                }
                return !$inv->created_at || $inv->created_at->gt($pendingCutoff);
            })
            ->values()
            ->map(function ($inv) use ($defaultOrderTruckType, $buildPhotoUrl) {
                $drv = $inv->driver;
                $drvName = $drv ? trim(($drv->fname ?? '') . ' ' . ($drv->lname ?? '')) : ('Driver #' . $inv->driver_id);
                $plate = optional($inv->driverTruck)->plate_number
                    ?: optional(optional($drv)->driverProfile)->plate_number;
                $tType = optional($inv->driverTruck)->truckType ?: $defaultOrderTruckType;
                $rawPh = $drv ? trim((string) ($drv->phone ?? '')) : '';
                $cc = $drv ? preg_replace('/[^0-9]/', '', (string) ($drv->country_code ?? '')) : '';
                $phDigits = preg_replace('/[^0-9]/', '', $rawPh);
                $fmtPhone = ($rawPh !== '' && $cc !== '' && !str_starts_with($rawPh, '+') && !str_starts_with($rawPh, '00') && !str_starts_with($phDigits, $cc))
                    ? ('+' . $cc . $phDigits)
                    : ($rawPh !== '' ? $rawPh : null);

                return [
                    'invitation_id'    => $inv->id,
                    'driver_id'        => $inv->driver_id,
                    'driver_name'      => $drvName !== '' ? $drvName : ('Driver #' . $inv->driver_id),
                    'driver_code'      => $drv->client_code ?? null,
                    'driver_phone'     => $fmtPhone,
                    'driver_photo_url' => $buildPhotoUrl($drv->photo ?? null),
                    'is_verified'      => (bool) ($drv->is_verified ?? false),
                    'truck_plate'      => $plate,
                    'truck_type_en'    => $tType->name_en ?? null,
                    'truck_type_ar'    => $tType->name_ar ?? null,
                    'truck_type_ur'    => $tType->name_ur ?? null,
                    'offered_price'    => (float) ($inv->offered_price ?? 0),
                    'invited_at'       => optional($inv->created_at)->toIso8601String(),
                    'expires_at'       => optional($inv->created_at ? $inv->created_at->copy()->addHours(24) : null)->toIso8601String(),
                ];
            })
            ->values()
            ->all();

        $remaining = max(0, $required - $acceptedCount);
        $openSlots = max(0, $remaining - count($pendingCustomerInvites));
        $fleetReady = $acceptedCount >= $required || ($acceptedCount > 0 && (bool) optional($order->scheduledTrip)->fleet_override);
        $isCancelledOrTerminal = in_array($orderStatusLower, ['delivered', 'completed', 'canceled', 'cancelled'], true);
        $canCustomerCancel = !$isCancelledOrTerminal && $acceptedCount === 0;
        $perTruckRefundPreview = $this->resolvePerTruckDriverRefundAmount($order, $order->scheduledTrip, $required);

        $order->setAttribute('fleet_required', $required);
        $order->setAttribute('fleet_accepted', $acceptedCount);
        $order->setAttribute('fleet_remaining', $remaining);
        $order->setAttribute('fleet_open_slots', $openSlots);
        $order->setAttribute('fleet_ready', $fleetReady);
        $order->setAttribute('assigned_drivers', $assignedDrivers);
        $order->setAttribute('pending_invitations', $pendingCustomerInvites);
        $order->setAttribute('can_customer_cancel', $canCustomerCancel);
        $order->setAttribute('driver_payout_per_truck', $perTruckRefundPreview);

        if (!empty($order->shipment_name)) {
            $shipTitleTr = TripTranslationHelper::trilingual((string) $order->shipment_name);
            $order->setAttribute('shipment_name_en', $shipTitleTr['en']);
            $order->setAttribute('shipment_name_ar', $shipTitleTr['ar']);
            $order->setAttribute('shipment_name_ur', $shipTitleTr['ur']);
        }
        if (!empty($order->goods_description)) {
            $goodsDescTr = TripTranslationHelper::trilingual((string) $order->goods_description);
            $order->setAttribute('goods_description_en', $goodsDescTr['en']);
            $order->setAttribute('goods_description_ar', $goodsDescTr['ar']);
            $order->setAttribute('goods_description_ur', $goodsDescTr['ur']);
        }

        $normalizedDocs = DriverSharedDocumentService::normalizeOrderDocumentsList($order);
        $order->setAttribute('documents', $normalizedDocs);
        $order->setAttribute('shared_documents', $normalizedDocs);

        // Offer countdown & expiry metadata for multi-truck & standard orders
        \App\Services\TransportCompanyService::ensureSchema();
        $offerHours = (int) ($order->offer_duration_hours ?? 24);
        if ($offerHours <= 0) {
            $offerHours = 24;
        }
        $offerExpiresAt = !empty($order->offer_expires_at)
            ? \Carbon\Carbon::parse($order->offer_expires_at)
            : ($order->created_at ? $order->created_at->copy()->addHours($offerHours) : now()->addHours($offerHours));
        $offerRemainingSec = max(0, (int) now()->diffInSeconds($offerExpiresAt, false));
        $isCancelledOrDone = in_array(strtolower((string) $order->status), ['delivered', 'completed', 'canceled', 'cancelled'], true);
        $hasUnfilledSlots = !$isCancelledOrDone && $remaining > 0;

        $order->setAttribute('offer_duration_hours', $offerHours);
        $order->setAttribute('offer_expires_at', $offerExpiresAt->toIso8601String());
        $order->setAttribute('offer_remaining_seconds', $hasUnfilledSlots ? $offerRemainingSec : 0);
        $order->setAttribute('is_offer_expired', $hasUnfilledSlots && $offerRemainingSec <= 0);
        $order->setAttribute('is_offer_expiring_soon', $hasUnfilledSlots && $offerRemainingSec > 0 && $offerRemainingSec <= 7200);

        return $order;
    }

    /**
     * Store a new scheduled trip order.
     */
    public function store(Request $request)
    {
        $user = $request->user();

        $rules = [
            'scheduled_trip_id'     => 'required|exists:scheduled_trips,id',
            'customer_id'           => $user ? 'nullable|exists:users,id' : 'required|exists:users,id',
            'booked_capacity'       => 'nullable|integer|min:1',
            'shipment_name'         => 'nullable|string|max:255',
            'shipment_description'  => 'nullable|string',
            'shipment_type_id'      => 'nullable|exists:shipment_types,id',
            'shipment_nature_id'    => 'nullable|exists:shipment_natures,id',
            'length'                => 'nullable|numeric|min:0',
            'width'                 => 'nullable|numeric|min:0',
            'height'                => 'nullable|numeric|min:0',
            'weight'                => 'nullable|numeric|min:0',
            'packages_count'        => 'nullable|integer|min:1',
            'goods_description'     => 'nullable|string',
            'hs_code'               => 'nullable|string|max:50',
            'hs_code_description'   => 'nullable|string',
            'is_fragile'            => 'nullable|boolean',
            'truck_type_id'         => 'nullable|exists:truck_types,id',
            'truck_sub_type_id'     => 'nullable|exists:truck_sub_types,id',
            'number_of_trucks'      => 'nullable|integer|min:1',
            'special_equipment'     => 'nullable',
            'truck_notes'           => 'nullable|string',
            'pickup_country_id'     => 'nullable|exists:countries,id',
            'pickup_city_id'        => 'nullable|exists:cities,id',
            'pickup_area'           => 'nullable|string|max:255',
            'pickup_address'        => 'nullable|string|max:255',
            'pickup_lat'            => 'nullable|numeric',
            'pickup_lng'            => 'nullable|numeric',
            'loading_date'          => 'nullable|date',
            'loading_time'          => 'nullable',
            'loading_time_slot'     => 'nullable|string|max:100',
            'pickup_instructions'   => 'nullable|string',
            'dropoff_country_id'    => 'nullable|exists:countries,id',
            'dropoff_city_id'       => 'nullable|exists:cities,id',
            'dropoff_area'          => 'nullable|string|max:255',
            'dropoff_address'       => 'nullable|string|max:255',
            'dropoff_lat'           => 'nullable|numeric',
            'dropoff_lng'           => 'nullable|numeric',
            'receiving_date'        => 'nullable|date',
            'receiving_time'        => 'nullable',
            'receiving_time_slot'   => 'nullable|string|max:100',
            'delivery_instructions' => 'nullable|string',
            'loading_contact_name'  => 'nullable|string|max:255',
            'loading_contact_phone' => 'nullable|string|max:255',
            'arrival_contact_name'  => 'nullable|string|max:255',
            'arrival_contact_phone' => 'nullable|string|max:255',
            'customs_clearance'     => 'nullable|boolean',
            'payment_method'        => 'nullable|string|max:50',
            'documents'             => 'nullable|array',
            'initial_price'         => 'nullable|numeric|min:0',
            'total_price'           => 'nullable|numeric|min:0',
            'driver_price'          => 'nullable|numeric|min:0',
            'driver_payment_type'   => 'nullable|in:full_after,split_50_50',
            'notes'                 => 'nullable|string',
        ];

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors()
            ], 422);
        }

        $trip = ScheduledTrip::with('route')->findOrFail($request->scheduled_trip_id);

        $customerId = $request->filled('customer_id')
            ? $request->customer_id
            : ($user ? $user->id : null);

        $bookedUnits = max(1, (int) ($request->number_of_trucks ?: $request->booked_capacity ?: 1));

        // Pre-check capacity before computing order payload
        if (in_array(strtolower((string) $trip->status), ['completed', 'canceled', 'cancelled'])) {
            return response()->json([
                'status'  => false,
                'message' => 'This scheduled trip is no longer available for booking.',
            ], 422);
        }

        $isUnlimitedCapacity = ((int) ($trip->number_of_trucks ?? 0) <= 0
            || (int) ($trip->total_capacity ?? 0) <= 0
            || (int) ($trip->total_capacity ?? 0) >= 999);

        if (!$isUnlimitedCapacity && (int) $trip->available_capacity < $bookedUnits) {
            return response()->json([
                'status'  => false,
                'message' => "Only {$trip->available_capacity} truck(s) available for this trip.",
                'errors'  => [
                    'number_of_trucks' => ["Requested {$bookedUnits} truck(s), but only {$trip->available_capacity} remaining."],
                ],
            ], 422);
        }

        $tripPrice     = (float) $trip->price;
        $computedTotal = $tripPrice * $bookedUnits;
        if (!empty($trip->pricing_additions) && is_array($trip->pricing_additions)) {
            foreach ($trip->pricing_additions as $addition) {
                $val = floatval($addition['value'] ?? 0);
                $type = $addition['type'] ?? 'percentage';
                if ($type === 'percentage') {
                    $computedTotal += ($tripPrice * $bookedUnits) * ($val / 100.0);
                } else {
                    $computedTotal += $val * $bookedUnits;
                }
            }
        }

        $order = new ScheduledTripOrder();
        $order->order_number      = 'STO-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -4));
        $order->scheduled_trip_id = $trip->id;
        $order->customer_id       = $customerId;
        // A newly created order always starts unassigned until a driver explicitly accepts it.
        $order->driver_id         = null;

        // Step 2 — Cargo Details
        $order->shipment_name        = $request->shipment_name ?: ('Cargo for Scheduled Trip #' . $trip->id);
        $order->shipment_description = $request->shipment_description ?: $request->goods_description;
        $order->shipment_type_id     = $request->shipment_type_id ?: null;
        $order->shipment_nature_id   = $request->shipment_nature_id ?: null;
        $order->length               = $request->length ?: null;
        $order->width                = $request->width ?: null;
        $order->height               = $request->height ?: null;
        $order->weight               = $request->weight ?: null;
        $order->packages_count       = $request->packages_count ?? 1;
        $order->goods_description    = $request->goods_description ?: $request->shipment_description;
        $order->hs_code              = $request->hs_code ?: null;
        $order->hs_code_description  = $request->hs_code_description ?: null;
        $order->is_fragile           = $request->has('is_fragile') ? (int) $request->is_fragile : 0;

        // Step 3 — Truck Specs (inherits from trip if not specified)
        $order->truck_type_id     = $request->truck_type_id ?: $trip->truck_type_id;
        $order->truck_sub_type_id = $request->truck_sub_type_id ?: $trip->truck_sub_type_id;
        $order->number_of_trucks  = $bookedUnits;
        $order->special_equipment = $request->has('special_equipment')
            ? (is_array($request->special_equipment) ? $request->special_equipment : json_decode($request->special_equipment, true))
            : null;
        $order->truck_notes       = $request->truck_notes ?: null;

        // Step 4 — Pickup (inherits from route origin) & Schedule
        $order->pickup_country_id   = $request->pickup_country_id ?: ($trip->route ? $trip->route->origin_country_id : null);
        $order->pickup_city_id      = $request->pickup_city_id ?: ($trip->route ? $trip->route->origin_city_id : null);
        $order->pickup_area         = $request->pickup_area;
        $order->pickup_address      = $request->pickup_address ?: ($trip->route ? ($trip->route->origin_address ?: 'Pickup Pin') : 'Pickup Pin');
        $order->pickup_lat          = $request->pickup_lat ?: ($trip->route ? $trip->route->origin_lat : null);
        $order->pickup_lng          = $request->pickup_lng ?: ($trip->route ? $trip->route->origin_lng : null);
        $order->loading_date        = $request->loading_date ?: ($trip->trip_date ?: null);
        $order->loading_time        = $request->loading_time ?: ($trip->trip_time ?: null);
        $order->loading_time_slot   = $request->loading_time_slot ?: 'Morning (08:00 - 12:00)';
        $order->pickup_instructions = $request->pickup_instructions;

        // Step 5 — Delivery (inherits from route destination) & Schedule
        $order->dropoff_country_id    = $request->dropoff_country_id ?: ($trip->route ? $trip->route->destination_country_id : null);
        $order->dropoff_city_id       = $request->dropoff_city_id ?: ($trip->route ? $trip->route->destination_city_id : null);
        $order->dropoff_area          = $request->dropoff_area;
        $order->dropoff_address       = $request->dropoff_address ?: ($trip->route ? ($trip->route->destination_address ?: 'Delivery Pin') : 'Delivery Pin');
        $order->dropoff_lat           = $request->dropoff_lat ?: ($trip->route ? $trip->route->destination_lat : null);
        $order->dropoff_lng           = $request->dropoff_lng ?: ($trip->route ? $trip->route->destination_lng : null);
        $order->receiving_date        = $request->receiving_date ?: null;
        $order->receiving_time        = $request->receiving_time ?: null;
        $order->receiving_time_slot   = $request->receiving_time_slot ?: 'Evening (16:00 - 20:00)';
        $order->delivery_instructions = $request->delivery_instructions;

        // Step 6 — Contacts
        $order->loading_contact_name  = $request->loading_contact_name;
        $order->loading_contact_phone = $request->loading_contact_phone;
        $order->arrival_contact_name  = $request->arrival_contact_name;
        $order->arrival_contact_phone = $request->arrival_contact_phone;
        $order->loading_contact       = trim($request->loading_contact_name . ' — ' . $request->loading_contact_phone, ' — ') ?: '—';
        $order->arrival_contact       = trim($request->arrival_contact_name . ' — ' . $request->arrival_contact_phone, ' — ') ?: '—';

        // Step 7 — Uploaded Documents Handling
        $savedDocuments = [];
        if ($request->hasFile('order_documents_files')) {
            $files   = $request->file('order_documents_files');
            $titles  = $request->input('order_documents_titles', []);
            $reqList = $request->input('order_documents_is_required', []);

            if (!file_exists(public_path('upload/order_documents'))) {
                @mkdir(public_path('upload/order_documents'), 0777, true);
            }

            $targetDir = public_path('upload/order_documents');
            if (!file_exists($targetDir)) {
                @mkdir($targetDir, 0777, true);
            }
            $cpanelUpload = base_path('../public_html/upload/order_documents');

            foreach ($files as $idx => $file) {
                if ($file && $file->isValid()) {
                    $ext = $file->getClientOriginalExtension() ?: 'jpg';
                    $uniqueName = time() . '_' . uniqid() . '.' . $ext;
                    $file->move($targetDir, $uniqueName);

                    // Sync to cPanel public_html if distinct directory
                    if (is_dir(base_path('../public_html')) && realpath($targetDir) !== realpath($cpanelUpload)) {
                        if (!file_exists($cpanelUpload)) {
                            @mkdir($cpanelUpload, 0777, true);
                        }
                        @copy($targetDir . '/' . $uniqueName, $cpanelUpload . '/' . $uniqueName);
                    }

                    $sizeBytes = @filesize(public_path('upload/order_documents/' . $uniqueName));
                    $sizeFormatted = $sizeBytes > 1048576 ? round($sizeBytes / 1048576, 2) . ' MB' : round($sizeBytes / 1024, 1) . ' KB';

                    $relPath = 'upload/order_documents/' . $uniqueName;
                    $savedDocuments[] = [
                        'doc_id'          => 'doc_' . date('YmdHis') . '_' . strtolower(\Illuminate\Support\Str::random(8)),
                        'title'           => $titles[$idx] ?? ('Document ' . ($idx + 1)),
                        'sender_role'     => 'customer',
                        'sender_id'       => $customerId,
                        'file_name'       => $uniqueName,
                        'file_path'       => $relPath,
                        'file_url'        => url($relPath),
                        'original_name'   => $file->getClientOriginalName(),
                        'file_size'       => $sizeFormatted,
                        'file_type'       => strtolower($ext),
                        'is_required'     => isset($reqList[$idx]) && ($reqList[$idx] == '1' || $reqList[$idx] === true),
                        'uploaded_at'     => now()->format('Y-m-d H:i:s'),
                        'seen_by_drivers' => [],
                    ];
                }
            }
        } elseif ($request->has('documents') && is_array($request->documents)) {
            $savedDocuments = [];
            if (!file_exists(public_path('upload/order_documents'))) {
                @mkdir(public_path('upload/order_documents'), 0777, true);
            }
            foreach ($request->documents as $docItem) {
                if (is_array($docItem)) {
                    $fp = $docItem['file_path'] ?? '';
                    if (!empty($fp) && file_exists($fp) && !str_starts_with($fp, 'upload/order_documents')) {
                        $ext = pathinfo($fp, PATHINFO_EXTENSION) ?: 'jpg';
                        $uniqueName = time() . '_' . uniqid() . '.' . $ext;
                        @copy($fp, public_path('upload/order_documents/' . $uniqueName));
                        $docItem['file_path'] = 'upload/order_documents/' . $uniqueName;
                        $docItem['file_name'] = $uniqueName;
                    }
                    $savedDocuments[] = $docItem;
                }
            }
        }
        $order->documents = count($savedDocuments) ? $savedDocuments : null;

        // Step 8 — Pricing & Payment (Trip Fare + Additions + Driver Payout)
        $order->trip_price      = $tripPrice;
        $order->booked_capacity = $bookedUnits;

        $resolvedDriverPrice = null;
        if ($request->filled('driver_price') && is_numeric($request->driver_price) && (float) $request->driver_price > 0) {
            $resolvedDriverPrice = round((float) $request->driver_price, 2);
        } elseif ($trip->driver_price !== null && (float) $trip->driver_price > 0) {
            $resolvedDriverPrice = round((float) $trip->driver_price, 2);
        }

        if (\Illuminate\Support\Facades\Schema::hasColumn('scheduled_trip_orders', 'driver_price')) {
            $order->driver_price = $resolvedDriverPrice;
        }

        $effectiveDriverPerTruck = ($resolvedDriverPrice !== null && $resolvedDriverPrice > 0)
            ? $resolvedDriverPrice
            : $tripPrice;
        $driverPayoutTotal = round($effectiveDriverPerTruck * $bookedUnits, 3);
        $grandTotal = round($computedTotal + $driverPayoutTotal, 3);

        $order->initial_price = $computedTotal;
        $order->total_price   = $grandTotal;

        if (\Illuminate\Support\Facades\Schema::hasColumn('scheduled_trip_orders', 'driver_payment_type')) {
            $reqPayType = $request->input('driver_payment_type');
            $order->driver_payment_type = in_array($reqPayType, ['full_after', 'split_50_50'], true)
                ? $reqPayType
                : (in_array($trip->driver_payment_type, ['full_after', 'split_50_50'], true)
                    ? $trip->driver_payment_type
                    : 'full_after');
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('scheduled_trip_orders', 'offer_duration_hours')) {
            $offerHours = (int) ($request->input('offer_duration_hours', 24));
            if ($offerHours < 1 || $offerHours > 168) {
                $offerHours = 24;
            }
            $order->offer_duration_hours = $offerHours;
            if (\Illuminate\Support\Facades\Schema::hasColumn('scheduled_trip_orders', 'offer_expires_at')) {
                $order->offer_expires_at = now()->addHours($offerHours);
            }
        }
        $order->status           = 'new';
        $requestedMethod         = strtolower(trim((string) ($request->payment_method ?: 'credit')));
        $platformPaymentsEnabled = \App\Http\Controllers\PaymentControlController::isEnabledForRequest($request);
        $allowReviewSettlement   = !$platformPaymentsEnabled
            || \App\Http\Controllers\PaymentControlController::isReviewSettlementAllowed();
        $isSettlementRequested   = !$platformPaymentsEnabled
            || in_array($requestedMethod, ['admin_settlement', 'invoice', 'postpaid', 'billing'], true);
        $isCreditPayment         = !$isSettlementRequested
            && in_array($requestedMethod, ['credit', 'wallet', 'salasil_credit', 'salasil_wallet'], true);

        if ($isSettlementRequested && !$allowReviewSettlement) {
            return response()->json([
                'status'  => false,
                'message' => 'Scheduled trip bookings can only be paid using your Salasil Credit wallet balance.',
                'errors'  => [
                    'payment_method' => ['Only Salasil Credit wallet payment is accepted for scheduled trip bookings.'],
                ],
            ], 422);
        }

        if (!$isCreditPayment && !$isSettlementRequested) {
            return response()->json([
                'status'  => false,
                'message' => 'Scheduled trip bookings can only be paid using your Salasil Credit wallet balance.',
                'errors'  => [
                    'payment_method' => ['Only Salasil Credit wallet payment is accepted for scheduled trip bookings.'],
                ],
            ], 422);
        }

        $order->payment_method = $isSettlementRequested ? 'admin_settlement' : 'credit';
        $order->payment_status = $isSettlementRequested ? 'unpaid' : 'paid';
        $isLocalTrip = ($trip->route && strtolower((string) $trip->route->quote_type) === 'local')
            || ($order->pickup_country_id && $order->dropoff_country_id && (int) $order->pickup_country_id === (int) $order->dropoff_country_id)
            || ($trip->route && $trip->route->origin_country_id && $trip->route->destination_country_id && (int) $trip->route->origin_country_id === (int) $trip->route->destination_country_id);

        if (!empty($order->loading_date)) {
            $loadDate = \Carbon\Carbon::parse($order->loading_date)->startOfDay();
            $today    = \Carbon\Carbon::today();
            if ($loadDate->lte($today)) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Loading date cannot be on the same day. Please schedule at least 24 hours in advance.',
                    'errors'  => [
                        'loading_date' => ['Loading date cannot be on the same day. Please schedule at least 24 hours in advance.'],
                    ],
                ], 422);
            }

            if (!empty($order->loading_time)) {
                try {
                    $loadDateTime = \Carbon\Carbon::parse($loadDate->format('Y-m-d') . ' ' . trim((string) $order->loading_time));
                    if ($loadDateTime->lt(\Carbon\Carbon::now()->addHours(24)->subMinutes(5))) {
                        return response()->json([
                            'status'  => false,
                            'message' => 'Loading date & time must be at least 24 hours from now.',
                            'errors'  => [
                                'loading_time' => ['Loading date & time must be at least 24 hours from now.'],
                            ],
                        ], 422);
                    }
                } catch (\Throwable $ignoreTimeParse) {}
            }
        }

        if (!$isLocalTrip && !empty($order->loading_date) && !empty($order->receiving_date)) {
            $loadDate = \Carbon\Carbon::parse($order->loading_date)->startOfDay();
            $recDate  = \Carbon\Carbon::parse($order->receiving_date)->startOfDay();
            if ($recDate->lte($loadDate)) {
                return response()->json([
                    'status'  => false,
                    'message' => 'For international trips, expected receiving date must be at least 1 day after the loading date.',
                    'errors'  => [
                        'receiving_date' => ['For international trips, expected receiving date must be at least 1 day after the loading date.'],
                    ],
                ], 422);
            }
        }

        $order->customs_clearance = $isLocalTrip
            ? false
            : ($request->has('customs_clearance')
                ? (bool) $request->customs_clearance
                : (bool) ($trip->customs_clearance ?? true));
        $order->notes             = $request->notes ?: null;

        // Verify Salasil Credit wallet balance covers BOTH Trip Fare + Driver Payout
        $customer = $order->customer_id ? User::find($order->customer_id) : null;
        if (!$customer) {
            return response()->json([
                'status'  => false,
                'message' => 'Customer account not found. Please sign in again.',
            ], 401);
        }

        $customerCredit = (float) ($customer->credit ?? 0.0);
        if ($isCreditPayment && $customerCredit < (float) $order->total_price) {
            if ($allowReviewSettlement) {
                // Store Review fallback: seamlessly switch zero/insufficient wallet booking to Admin Settlement
                $isCreditPayment       = false;
                $order->payment_method = 'admin_settlement';
                $order->payment_status = 'unpaid';
            } else {
                return response()->json([
                    'status'  => false,
                    'message' => 'Insufficient Salasil Credit balance (رصيد المحفظة غير كافٍ لتغطية ثمن الرحلة وثمن السائق)',
                    'errors'  => [
                        'payment_method' => [
                            'Available balance: ' . number_format($customerCredit, 3)
                            . ' KWD, Required: ' . number_format($order->total_price, 3)
                            . ' KWD (Trip: ' . number_format($computedTotal, 3)
                            . ' + Driver: ' . number_format($driverPayoutTotal, 3) . ' KWD)'
                        ]
                    ]
                ], 422);
            }
        }

        $capacityError = null;
        DB::transaction(function () use ($order, $trip, $bookedUnits, $isCreditPayment, $customer, $computedTotal, $driverPayoutTotal, &$capacityError) {
            $lockedTrip = ScheduledTrip::where('id', $trip->id)->lockForUpdate()->first();
            $lockedIsUnlimited = $lockedTrip && (
                (int) ($lockedTrip->number_of_trucks ?? 0) <= 0
                || (int) ($lockedTrip->total_capacity ?? 0) <= 0
                || (int) ($lockedTrip->total_capacity ?? 0) >= 999
            );

            if (!$lockedTrip) {
                $capacityError = 'This scheduled trip is no longer available.';
                return;
            }

            if (!$lockedIsUnlimited && (int) $lockedTrip->available_capacity < $bookedUnits) {
                $avail = (int) $lockedTrip->available_capacity;
                $capacityError = "Only {$avail} truck(s) remaining for this trip.";
                return;
            }

            if ($isCreditPayment && $customer) {
                $lockedCustomer = User::where('id', $customer->id)->lockForUpdate()->first();
                $orderTotal = (float) $order->total_price;
                if (!$lockedCustomer || (float) ($lockedCustomer->credit ?? 0) < $orderTotal) {
                    $availCredit = $lockedCustomer ? (float) ($lockedCustomer->credit ?? 0) : 0.0;
                    $capacityError = 'Insufficient Salasil Credit balance. Available: '
                        . number_format($availCredit, 3) . ' KWD, Required: '
                        . number_format($orderTotal, 3) . ' KWD.';
                    return;
                }

                $order->save();

                if (!$lockedIsUnlimited) {
                    $lockedTrip->decrement('available_capacity', $bookedUnits);
                }

                $lockedCustomer->decrement('credit', $orderTotal);
                $newBalance = (float) $lockedCustomer->fresh()->credit;

                WalletTransaction::create([
                    'user_id'                 => $lockedCustomer->id,
                    'amount'                  => $orderTotal,
                    'type'                    => 'withdrawal',
                    'balance_after'           => $newBalance,
                    'description'             => 'Salasil Credit payment for Scheduled Trip Order #' . $order->order_number
                        . ' (Trip: ' . number_format($computedTotal, 2) . ' + Driver: ' . number_format($driverPayoutTotal, 2) . ' KWD)',
                    'scheduled_trip_id'       => $trip->id,
                    'scheduled_trip_order_id' => $order->id,
                ]);
            } else {
                $order->save();
                if (!$lockedIsUnlimited) {
                    $lockedTrip->decrement('available_capacity', $bookedUnits);
                }
            }

            // Auto Invoice (no hardcoded tax; tax is only applied if manually set in Admin Panel)
            $baseAmount  = (float) $order->total_price;
            $taxAmount   = 0.00;
            $finalAmount = $baseAmount;

            Invoice::create([
                'shipment_id'              => null,
                'scheduled_trip_id'        => $trip->id,
                'scheduled_trip_order_id'  => $order->id,
                'user_id'                  => $order->customer_id,
                'invoice_number'           => 'INV-' . date('Ymd') . '-STO' . sprintf('%04d', $order->id),
                'base_amount'              => $baseAmount,
                'tax_amount'               => $taxAmount,
                'discount'                 => 0.00,
                'total_amount'             => $finalAmount,
                'issued_at'                => now(),
                'due_date'                 => now()->addDays(7),
                'status'                   => $isCreditPayment ? 'paid' : 'unpaid',
                'notes'                    => 'Auto-generated invoice for Scheduled Trip Order #' . $order->order_number . ($isCreditPayment ? ' (Paid via Credit)' : ''),
            ]);
        });

        if ($capacityError !== null) {
            return response()->json([
                'status'  => false,
                'message' => $capacityError,
            ], 422);
        }

        try {
            if ($order->customer_id && ($notifUser = User::find($order->customer_id))) {
                $notifUser->notify(new \App\Notifications\CustomerActivityNotification([
                    'title'        => 'Scheduled Trip Order Placed #' . $order->order_number,
                    'body'         => 'Your order #' . $order->order_number . ' has been booked successfully for trip "' . ($trip->trip_name ?? 'Scheduled Trip') . '". Status: ' . ucfirst($order->status),
                    'type'         => 'order',
                    'reference_id' => $order->order_number,
                    'action_route' => '/orders_screen',
                    'metadata'     => [
                        'order_id'     => $order->id,
                        'order_number' => $order->order_number,
                        'status'       => $order->status,
                    ]
                ]));

                if ($platformPaymentsEnabled) {
                    $notifUser->notify(new \App\Notifications\CustomerActivityNotification([
                        'title'        => 'Invoice Generated #' . ('INV-' . date('Ymd') . '-STO' . sprintf('%04d', $order->id)),
                        'body'         => 'A new invoice has been generated for your order #' . $order->order_number . ' with total amount ' . number_format($finalAmount, 3) . ' KWD (' . ($isCreditPayment ? 'Paid via Credit' : 'Unpaid') . ').',
                        'type'         => 'invoice',
                        'reference_id' => 'INV-' . date('Ymd') . '-STO' . sprintf('%04d', $order->id),
                        'action_route' => '/invoices_screen',
                        'metadata'     => [
                            'order_id'       => $order->id,
                            'order_number'   => $order->order_number,
                            'amount'         => $finalAmount,
                            'payment_status' => $isCreditPayment ? 'paid' : 'unpaid',
                        ]
                    ]));
                }
            }
        } catch (\Throwable $ignoreOrderNotif) {}

        try {
            \App\Services\AdminNotificationService::newOrderCreated($order);
        } catch (\Throwable $ignoreAdminNotif) {}

        // Notify matching active drivers (Bell + FCM push) after HTTP response is flushed
        $newOrderId = (int) $order->id;
        app()->terminating(function () use ($newOrderId) {
            try {
                $this->notifyMatchingDriversOfNewOrder($newOrderId);
            } catch (\Throwable $ignoreDriverBroadcast) {}
        });

        $order->load(['scheduledTrip.route', 'customer', 'driver', 'truckType', 'invoice']);
        $this->attachFleetProgress($order);

        return response()->json([
            'status'  => true,
            'message' => 'Scheduled trip order created successfully',
            'data'    => $order
        ], 201);
    }

    /**
     * Update an existing scheduled trip order.
     */
    public function update(Request $request, $id)
    {
        $order = ScheduledTripOrder::find($id);
        if (!$order) {
            return response()->json([
                'status'  => false,
                'message' => 'Scheduled trip order not found'
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'shipment_name'         => 'nullable|string|max:255',
            'shipment_description'  => 'nullable|string',
            'goods_description'     => 'nullable|string',
            'hs_code'               => 'nullable|string|max:50',
            'hs_code_description'   => 'nullable|string',
            'length'                => 'nullable|numeric|min:0',
            'width'                 => 'nullable|numeric|min:0',
            'height'                => 'nullable|numeric|min:0',
            'weight'                => 'nullable|numeric|min:0',
            'packages_count'        => 'nullable|integer|min:1',
            'number_of_trucks'      => 'nullable|integer|min:1',
            'special_equipment'     => 'nullable',
            'truck_notes'           => 'nullable|string',
            'pickup_address'        => 'nullable|string|max:255',
            'pickup_lat'            => 'nullable|numeric',
            'pickup_lng'            => 'nullable|numeric',
            'dropoff_address'       => 'nullable|string|max:255',
            'dropoff_lat'           => 'nullable|numeric',
            'dropoff_lng'           => 'nullable|numeric',
            'loading_date'          => 'nullable|date',
            'loading_time'          => 'nullable',
            'loading_time_slot'     => 'nullable|string|max:100',
            'pickup_instructions'   => 'nullable|string',
            'receiving_date'        => 'nullable|date',
            'receiving_time'        => 'nullable',
            'receiving_time_slot'   => 'nullable|string|max:100',
            'delivery_instructions' => 'nullable|string',
            'loading_contact_name'  => 'nullable|string|max:255',
            'loading_contact_phone' => 'nullable|string|max:255',
            'arrival_contact_name'  => 'nullable|string|max:255',
            'arrival_contact_phone' => 'nullable|string|max:255',
            'customs_clearance'     => 'nullable|boolean',
            'driver_price'          => 'nullable|numeric|min:0',
            'driver_payment_type'   => 'nullable|in:full_after,split_50_50',
            'documents'             => 'nullable|array',
            'notes'                 => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors()
            ], 422);
        }

        $order->fill($request->only([
            'shipment_name',
            'shipment_description',
            'goods_description',
            'hs_code',
            'hs_code_description',
            'length',
            'width',
            'height',
            'weight',
            'packages_count',
            'number_of_trucks',
            'truck_notes',
            'pickup_area',
            'pickup_address',
            'pickup_lat',
            'pickup_lng',
            'loading_date',
            'loading_time',
            'loading_time_slot',
            'pickup_instructions',
            'dropoff_area',
            'dropoff_address',
            'dropoff_lat',
            'dropoff_lng',
            'receiving_date',
            'receiving_time',
            'receiving_time_slot',
            'delivery_instructions',
            'loading_contact_name',
            'loading_contact_phone',
            'arrival_contact_name',
            'arrival_contact_phone',
            'notes',
        ]));

        if ($request->has('special_equipment')) {
            $order->special_equipment = is_array($request->special_equipment)
                ? $request->special_equipment
                : json_decode($request->special_equipment, true);
        }

        if ($request->has('customs_clearance')) {
            $orderTrip = $order->scheduledTrip()->with('route')->first();
            $isLocalUpdate = ($orderTrip && $orderTrip->route && strtolower((string) $orderTrip->route->quote_type) === 'local')
                || ($order->pickup_country_id && $order->dropoff_country_id && (int) $order->pickup_country_id === (int) $order->dropoff_country_id);
            $order->customs_clearance = $isLocalUpdate ? false : (bool) $request->customs_clearance;
        }

        if ($request->has('driver_price') && \Illuminate\Support\Facades\Schema::hasColumn('scheduled_trip_orders', 'driver_price')) {
            $order->driver_price = ($request->filled('driver_price') && is_numeric($request->driver_price) && (float) $request->driver_price > 0)
                ? round((float) $request->driver_price, 2)
                : null;
        }

        if ($request->has('driver_payment_type') && \Illuminate\Support\Facades\Schema::hasColumn('scheduled_trip_orders', 'driver_payment_type')) {
            if (in_array($request->driver_payment_type, ['full_after', 'split_50_50'], true)) {
                $order->driver_payment_type = $request->driver_payment_type;
            }
        }

        if ($request->hasFile('order_documents_files')) {
            $files = $request->file('order_documents_files');
            if (!is_array($files)) {
                $files = [$files];
            }
            $titles  = (array) $request->input('order_documents_titles', []);
            $reqList = (array) $request->input('order_documents_is_required', []);

            $targetDir = public_path('upload/order_documents');
            if (!file_exists($targetDir)) {
                @mkdir($targetDir, 0777, true);
            }
            $cpanelUpload = base_path('../public_html/upload/order_documents');

            $existingDocs = is_array($order->documents) ? $order->documents : [];
            if (is_string($order->documents)) {
                $decoded = json_decode($order->documents, true);
                $existingDocs = is_array($decoded) ? $decoded : [];
            }

            foreach ($files as $idx => $file) {
                if ($file && $file->isValid()) {
                    $ext = $file->getClientOriginalExtension() ?: 'jpg';
                    $uniqueName = time() . '_' . uniqid() . '.' . $ext;
                    $file->move($targetDir, $uniqueName);

                    if (is_dir(base_path('../public_html')) && realpath($targetDir) !== realpath($cpanelUpload)) {
                        if (!file_exists($cpanelUpload)) {
                            @mkdir($cpanelUpload, 0777, true);
                        }
                        @copy($targetDir . '/' . $uniqueName, $cpanelUpload . '/' . $uniqueName);
                    }

                    $sizeBytes = @filesize($targetDir . '/' . $uniqueName);
                    $sizeFormatted = $sizeBytes > 1048576
                        ? round($sizeBytes / 1048576, 2) . ' MB'
                        : round($sizeBytes / 1024, 1) . ' KB';

                    $relPath = 'upload/order_documents/' . $uniqueName;
                    $existingDocs[] = [
                        'title'         => $titles[$idx] ?? ('Document ' . (count($existingDocs) + 1)),
                        'file_name'     => $uniqueName,
                        'file_path'     => $relPath,
                        'file_url'      => url($relPath),
                        'original_name' => $file->getClientOriginalName(),
                        'file_size'     => $sizeFormatted,
                        'file_type'     => strtolower($ext),
                        'is_required'   => isset($reqList[$idx]) && ($reqList[$idx] == '1' || $reqList[$idx] === true),
                        'uploaded_at'   => now()->format('Y-m-d H:i:s'),
                    ];
                }
            }

            $order->documents = $existingDocs;
        } elseif ($request->has('documents')) {
            $order->documents = $request->documents;
        }

        if ($request->filled('loading_contact_name') || $request->filled('loading_contact_phone')) {
            $order->loading_contact = trim(($request->loading_contact_name ?: $order->loading_contact_name) . ' — ' . ($request->loading_contact_phone ?: $order->loading_contact_phone), ' — ');
        }

        if ($request->filled('arrival_contact_name') || $request->filled('arrival_contact_phone')) {
            $order->arrival_contact = trim(($request->arrival_contact_name ?: $order->arrival_contact_name) . ' — ' . ($request->arrival_contact_phone ?: $order->arrival_contact_phone), ' — ');
        }

        $order->save();

        return response()->json([
            'status'  => true,
            'message' => 'Scheduled trip order updated successfully',
            'data'    => $order
        ], 200);
    }

    /**
     * Change order status.
     */
    public function changeStatus(Request $request, $id)
    {
        $order = ScheduledTripOrder::find($id);
        if (!$order) {
            return response()->json([
                'status'  => false,
                'message' => 'Scheduled trip order not found'
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'status' => 'required|in:new,confirmed,arrived_pickup,loaded,in_transit,arrived_dropoff,delivered,canceled'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors()
            ], 422);
        }

        $previousStatus = strtolower((string) $order->status);
        $order->status = $request->status;
        $order->save();

        if ($request->status === 'canceled' && $previousStatus !== 'canceled') {
            \App\Services\OrderFinancialSettlementService::refundCanceledOrderIfPaid($order, $order->scheduledTrip, true);
        } else {
            \App\Services\OrderFinancialSettlementService::syncOrderStatusFinancials($order, (string) $order->status, $previousStatus);
        }
        try {
            if ($order->customer_id && ($statusUser = User::find($order->customer_id))) {
                $statusUser->notify(new \App\Notifications\CustomerActivityNotification([
                    'title'        => 'Order Status Updated #' . $order->order_number,
                    'body'         => 'Your order #' . $order->order_number . ' status has been updated to: ' . ucfirst(str_replace('_', ' ', $order->status)) . '.',
                    'type'         => 'order',
                    'reference_id' => $order->order_number,
                    'action_route' => '/orders_screen',
                    'metadata'     => [
                        'order_id'     => $order->id,
                        'order_number' => $order->order_number,
                        'status'       => $order->status,
                    ]
                ]));
            }
        } catch (\Throwable $ignoreStatusNotif) {}

        return response()->json([
            'status'  => true,
            'message' => 'Order status updated successfully',
            'data'    => $order
        ], 200);
    }

    /**
     * Cancel or delete scheduled trip order.
     */
    public function destroy($id)
    {
        $order = ScheduledTripOrder::find($id);
        if (!$order) {
            return response()->json([
                'status'  => false,
                'message' => 'Scheduled trip order not found'
            ], 404);
        }

        $trip = ScheduledTrip::find($order->scheduled_trip_id);
        if ($trip && $order->booked_capacity > 0 && (int) ($trip->number_of_trucks ?? 0) > 0 && (int) ($trip->total_capacity ?? 0) > 0 && (int) ($trip->total_capacity ?? 0) < 999) {
            $newCap = min($trip->total_capacity, $trip->available_capacity + $order->booked_capacity);
            $trip->update(['available_capacity' => $newCap]);
        }

        $order->delete();

        return response()->json([
            'status'  => true,
            'message' => 'Scheduled trip order deleted successfully'
        ], 200);
    }

    /**
     * List all shared documents attached to an order (by numeric ID or order_number) with live driver read-receipts.
     */
    public function listOrderDocuments(Request $request, $id)
    {
        $lookup = ltrim(trim((string) $id), '#');
        $order = is_numeric($lookup)
            ? ScheduledTripOrder::with('customer.companyProfile')->find($lookup)
            : ScheduledTripOrder::with('customer.companyProfile')->where('order_number', $lookup)->first();

        if (!$order) {
            return response()->json([
                'status'  => false,
                'message' => 'Scheduled trip order not found',
            ], 404);
        }

        $docs = DriverSharedDocumentService::normalizeOrderDocumentsList($order);

        return response()->json([
            'status'  => true,
            'message' => 'Order documents retrieved successfully',
            'data'    => $docs,
        ], 200);
    }

    /**
     * Allow Customer (or Admin via API) to send a document or photo to the order's driver(s) at any time during the trip.
     */
    public function uploadOrderDocument(Request $request, $id)
    {
        $lookup = ltrim(trim((string) $id), '#');
        $order = is_numeric($lookup)
            ? ScheduledTripOrder::with(['scheduledTrip.route.originCity', 'scheduledTrip.route.destinationCity', 'pickupCity', 'dropoffCity', 'customer.companyProfile'])->find($lookup)
            : ScheduledTripOrder::with(['scheduledTrip.route.originCity', 'scheduledTrip.route.destinationCity', 'pickupCity', 'dropoffCity', 'customer.companyProfile'])->where('order_number', $lookup)->first();

        if (!$order) {
            return response()->json([
                'status'  => false,
                'message' => 'Scheduled trip order not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'file'             => 'required|file|max:20480',
            'title'            => 'nullable|string|max:255',
            'note'             => 'nullable|string|max:1000',
            'target_driver_id' => 'nullable|integer|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $user = $request->user('sanctum') ?? $request->user();
        $senderRole = ($user && in_array($user->role, ['admin', 'super_admin', 'staff'], true))
            ? 'admin'
            : 'customer';
        $senderName = $user
            ? (trim(($user->fname ?? '') . ' ' . ($user->lname ?? '')) ?: null)
            : null;

        $result = DriverSharedDocumentService::appendDocumentToOrder(
            $order,
            $request->file('file'),
            [
                'title'            => $request->input('title'),
                'note'             => $request->input('note'),
                'sender_role'      => $senderRole,
                'sender_id'        => $user ? $user->id : $order->customer_id,
                'sender_name'      => $senderName,
                'target_driver_id' => $request->input('target_driver_id'),
                'is_required'      => false,
            ]
        );

        $allDocs = DriverSharedDocumentService::normalizeOrderDocumentsList($order->fresh());

        return response()->json([
            'status'                 => true,
            'message'                => 'Document sent to driver successfully',
            'document'               => $result['document'],
            'notified_drivers_count' => $result['notified_drivers_count'],
            'data'                   => $allDocs,
        ], 201);
    }

    /**
     * Extend the acceptance offer countdown timer for an order with remaining unfilled truck slots.
     */
    public function extendOfferWindow(Request $request, $id)
    {
        \App\Services\TransportCompanyService::ensureSchema();
        $lookup = ltrim(trim((string) $id), '#');
        $order = is_numeric($lookup)
            ? ScheduledTripOrder::find($lookup)
            : ScheduledTripOrder::where('order_number', $lookup)->first();

        if (!$order) {
            return response()->json(['status' => false, 'message' => 'Scheduled trip order not found'], 404);
        }

        $addHours = (int) $request->input('hours', 12);
        if (!in_array($addHours, [6, 12, 24, 48], true)) {
            $addHours = 12;
        }

        $baseTime = (!empty($order->offer_expires_at) && \Carbon\Carbon::parse($order->offer_expires_at)->isFuture())
            ? \Carbon\Carbon::parse($order->offer_expires_at)
            : now();
        $newExpires = $baseTime->copy()->addHours($addHours);

        if (\Illuminate\Support\Facades\Schema::hasColumn('scheduled_trip_orders', 'offer_expires_at')) {
            $order->offer_expires_at = $newExpires;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('scheduled_trip_orders', 'offer_duration_hours')) {
            $order->offer_duration_hours = (int) ($order->offer_duration_hours ?: 24) + $addHours;
        }
        $order->save();

        $this->attachFleetProgress($order);

        return response()->json([
            'status'               => true,
            'message'              => "Offer window extended by {$addHours} hours.",
            'offer_expires_at'     => $newExpires->toIso8601String(),
            'offer_remaining_seconds' => max(0, (int) now()->diffInSeconds($newExpires, false)),
            'data'                 => $order,
        ], 200);
    }

    private function resolveOrderByLookup($id): ?ScheduledTripOrder
    {
        $lookup = ltrim(trim((string) $id), '#');
        return is_numeric($lookup)
            ? ScheduledTripOrder::find((int) $lookup)
            : ScheduledTripOrder::where('order_number', $lookup)->first();
    }

    private function pickLocalizedMsg(Request $request, string $en, string $ar, string $ur): string
    {
        $raw = strtolower(substr(trim((string) ($request->input('locale') ?: $request->header('Accept-Language', 'ar'))), 0, 2));
        if ($raw === 'ar') {
            return $ar;
        }
        if ($raw === 'ur') {
            return $ur;
        }
        return $en;
    }

    private function userCanManageOrder(?User $authUser, ScheduledTripOrder $order): bool
    {
        if (!$authUser) {
            return false;
        }
        if (in_array(strtolower((string) $authUser->role), ['admin', 'super_admin', 'staff'], true)) {
            return true;
        }
        return (int) $order->customer_id === (int) $authUser->id;
    }

    private function getActiveExternalDriversList(ScheduledTripOrder $order): array
    {
        $raw = $order->external_drivers;
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return [];
        }
        return array_values(array_filter($raw, function ($item) {
            if (!is_array($item)) {
                return false;
            }
            $st = strtolower(trim((string) ($item['status'] ?? 'accepted')));
            return !in_array($st, ['canceled', 'cancelled'], true);
        }));
    }

    /**
     * Compute safe per-truck driver payout refund amount (strictly capped at remaining driver pool above initial_price).
     */
    private function resolvePerTruckDriverRefundAmount(
        ScheduledTripOrder $order,
        ?ScheduledTrip $trip = null,
        ?int $requiredSlots = null
    ): float {
        $required = $requiredSlots ?: max(1, (int) ($order->number_of_trucks ?: $order->booked_capacity ?: 1));
        $remainingDriverPool = max(0.0, round((float) ($order->total_price ?? 0) - (float) ($order->initial_price ?? 0), 3));
        if ($remainingDriverPool <= 0.0009) {
            return 0.0;
        }

        $perTruck = 0.0;
        if (isset($order->driver_price) && $order->driver_price !== null && (float) $order->driver_price > 0) {
            $perTruck = (float) $order->driver_price;
        } elseif ($trip && $trip->driver_price !== null && (float) $trip->driver_price > 0) {
            $perTruck = (float) $trip->driver_price;
        } elseif ($required > 0) {
            $perTruck = round($remainingDriverPool / $required, 3);
        }

        if ($perTruck <= 0 && (float) ($order->trip_price ?? 0) > 0) {
            $perTruck = (float) $order->trip_price;
        }

        return round(min($perTruck, $remainingDriverPool), 3);
    }

    /**
     * Customer assigns an external (outside-app) driver to an unfilled truck slot and receives an
     * instant automatic refund of that truck's driver payout back to their Salasil Wallet.
     */
    public function assignExternalDriver(Request $request, $id)
    {
        \App\Services\TransportCompanyService::ensureSchema();
        $found = $this->resolveOrderByLookup($id);
        if (!$found) {
            return response()->json(['status' => false, 'message' => 'Scheduled trip order not found'], 404);
        }

        $authUser = $request->user('sanctum') ?? $request->user();
        if (!$this->userCanManageOrder($authUser, $found)) {
            return response()->json(['status' => false, 'message' => 'Unauthorized to modify this order.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'driver_name'                  => 'required|string|max:180',
            'driver_phone'                 => 'required|string|max:60',
            'truck_plate'                  => 'nullable|string|max:60',
            'notes'                        => 'nullable|string|max:500',
            'cancel_pending_invitation_id' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $driverName = trim((string) $request->input('driver_name'));
        $driverPhone = trim((string) $request->input('driver_phone'));
        $truckPlate = $request->filled('truck_plate') ? trim((string) $request->input('truck_plate')) : null;
        $notes = $request->filled('notes') ? trim((string) $request->input('notes')) : null;
        $cancelPendingInvId = $request->filled('cancel_pending_invitation_id')
            ? (int) $request->input('cancel_pending_invitation_id')
            : null;

        $errorMsg = null;
        $refundAmount = 0.0;
        $newBalance = null;
        $order = null;
        $canceledInviteDriverId = null;

        DB::transaction(function () use (
            $found,
            $request,
            $driverName,
            $driverPhone,
            $truckPlate,
            $notes,
            $cancelPendingInvId,
            &$errorMsg,
            &$refundAmount,
            &$newBalance,
            &$order,
            &$canceledInviteDriverId
        ) {
            $order = ScheduledTripOrder::where('id', $found->id)->lockForUpdate()->first();
            if (!$order) {
                $errorMsg = 'Scheduled trip order not found.';
                return;
            }

            $statusLower = strtolower(trim((string) $order->status));
            if (in_array($statusLower, ['delivered', 'completed', 'canceled', 'cancelled'], true)) {
                $errorMsg = $this->pickLocalizedMsg(
                    $request,
                    'Cannot assign an external driver to a completed or canceled order.',
                    'لا يمكن تعيين سائق خارجي لطلب مكتمل أو ملغي.',
                    'مکمل یا منسوخ شدہ آرڈر پر بیرونی ڈرائیور مقرر نہیں کیا جا سکتا۔'
                );
                return;
            }

            if ($cancelPendingInvId) {
                $toCancel = ScheduledTripDriverInvitation::where('id', $cancelPendingInvId)
                    ->where('scheduled_trip_order_id', $order->id)
                    ->lockForUpdate()
                    ->first();
                if ($toCancel && $toCancel->status === 'pending') {
                    $toCancel->status = 'canceled';
                    $toCancel->save();
                    $canceledInviteDriverId = (int) $toCancel->driver_id;
                }
            }

            $required = max(1, (int) ($order->number_of_trucks ?: $order->booked_capacity ?: 1));
            $internalAccepted = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                ->whereIn('status', ['accepted', 'completed'])
                ->count();
            $extList = $this->getActiveExternalDriversList($order);

            if (($internalAccepted + count($extList)) >= $required) {
                $errorMsg = $this->pickLocalizedMsg(
                    $request,
                    'A driver has already accepted all available truck slots for this order.',
                    'تم بالفعل قبول جميع الشاحنات المطلوبة لهذا الطلب من قبل السائقين.',
                    'اس آرڈر کے تمام ٹرک پہلے ہی ڈرائیورز نے قبول کر لیے ہیں۔'
                );
                return;
            }

            // If all remaining slots were held by pending direct invitations, cancel the oldest pending invite automatically
            $pendingDirect = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                ->where('status', 'pending')
                ->where('invited_by', 'customer')
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get();

            if (($internalAccepted + count($extList) + $pendingDirect->count()) >= $required && $pendingDirect->isNotEmpty()) {
                $freedInv = $pendingDirect->first();
                $freedInv->status = 'canceled';
                $freedInv->save();
                $canceledInviteDriverId = (int) $freedInv->driver_id;
            }

            $trip = $order->scheduled_trip_id ? ScheduledTrip::find($order->scheduled_trip_id) : null;
            $computedRefund = $this->resolvePerTruckDriverRefundAmount($order, $trip, $required);
            $walletTxnId = null;

            if (strtolower((string) $order->payment_status) === 'paid' && $computedRefund > 0 && $order->customer_id) {
                $lockedCustomer = User::where('id', $order->customer_id)->lockForUpdate()->first();
                if ($lockedCustomer) {
                    $refundAmount = $computedRefund;
                    $lockedCustomer->increment('credit', $refundAmount);
                    $newBalance = round((float) $lockedCustomer->fresh()->credit, 3);

                    $wTxn = WalletTransaction::create([
                        'user_id'                 => $lockedCustomer->id,
                        'amount'                  => $refundAmount,
                        'type'                    => 'refund',
                        'balance_after'           => $newBalance,
                        'description'             => 'Driver payout refund for External Driver (' . $driverName . ') on Order #' . $order->order_number,
                        'scheduled_trip_id'       => $order->scheduled_trip_id,
                        'scheduled_trip_order_id' => $order->id,
                    ]);
                    $walletTxnId = $wTxn->id;

                    $order->total_price = round(max((float) ($order->initial_price ?? 0), (float) $order->total_price - $refundAmount), 3);

                    $invoice = Invoice::where('scheduled_trip_order_id', $order->id)->lockForUpdate()->first();
                    if ($invoice) {
                        $invoice->base_amount = round(max((float) ($order->initial_price ?? 0), (float) $invoice->base_amount - $refundAmount), 2);
                        $invoice->total_amount = round(max(0.0, (float) $invoice->base_amount + (float) $invoice->tax_amount - (float) $invoice->discount), 2);
                        $invoice->notes = trim(($invoice->notes ? $invoice->notes . ' | ' : '') . 'Refunded ' . number_format($refundAmount, 3) . ' KWD driver payout to Salasil Wallet (External driver assigned by customer).');
                        $invoice->save();
                    }
                }
            }

            $extList[] = [
                'ext_id'                 => 'ext_' . date('YmdHis') . '_' . strtolower(Str::random(6)),
                'driver_name'            => $driverName,
                'driver_phone'           => $driverPhone,
                'truck_plate'            => $truckPlate,
                'notes'                  => $notes,
                'status'                 => 'accepted',
                'stage'                  => 'in_transit',
                'refunded_driver_payout' => $refundAmount,
                'refund_wallet_txn_id'   => $walletTxnId,
                'assigned_by'            => 'customer',
                'assigned_at'            => now()->toIso8601String(),
                'completed_at'           => null,
                'completed_by'           => null,
            ];

            $order->external_drivers = $extList;
            if (in_array($statusLower, ['new', 'pending', ''], true)) {
                $order->status = 'confirmed';
            }
            $order->save();
        });

        if ($errorMsg !== null) {
            return response()->json([
                'status'  => false,
                'message' => $errorMsg,
            ], 422);
        }

        if ($canceledInviteDriverId) {
            $this->notifyDriverInviteCanceledByCustomer($canceledInviteDriverId, $order);
        }

        try {
            if ($order && $order->customer_id && ($cust = User::find($order->customer_id))) {
                if ($refundAmount > 0) {
                    $fmtAmt = number_format($refundAmount, 3);
                    $cust->notify(new \App\Notifications\CustomerActivityNotification([
                        'title'        => 'Wallet Credited',
                        'title_en'     => 'Driver Payout Refunded · +' . $fmtAmt . ' KWD',
                        'title_ar'     => 'تم استرداد أجرة السائق للمحفظة · +' . $fmtAmt . ' د.ك',
                        'title_ur'     => 'ڈرائیور کرایہ والٹ میں واپس · +' . $fmtAmt . ' د.ك',
                        'body'         => "An amount of {$fmtAmt} KWD has been refunded to your Salasil Wallet after assigning external driver ({$driverName}) on order #{$order->order_number}.",
                        'body_en'      => "An amount of {$fmtAmt} KWD has been refunded to your Salasil Wallet after assigning external driver ({$driverName}) on order #{$order->order_number}.",
                        'body_ar'      => "تم استرداد مبلغ {$fmtAmt} د.ك تلقائياً إلى محفظة سلاسل الخاصة بك بعد تعيين السائق الخارجي ({$driverName}) للطلب #{$order->order_number}.",
                        'body_ur'      => "آرڈر #{$order->order_number} پر بیرونی ڈرائیور ({$driverName}) مقرر کرنے کے بعد {$fmtAmt} د.ك آپ کے سلاسل والٹ میں واپس کر دیے گئے ہیں۔",
                        'type'         => 'payment',
                        'reference_id' => $order->order_number,
                        'action_route' => '/order_tracking_screen',
                        'metadata'     => [
                            'order_id'           => $order->id,
                            'order_number'       => $order->order_number,
                            'refunded_amount'    => $refundAmount,
                            'new_wallet_balance' => $newBalance,
                        ],
                    ]));
                }
            }
        } catch (\Throwable $ignoreNotif) {}

        try {
            \App\Services\AdminNotificationService::send([
                'type'         => 'order_update',
                'title'        => "External Driver Assigned ({$order->order_number})",
                'title_en'     => "External Driver Assigned ({$order->order_number})",
                'message'      => "Customer assigned external driver {$driverName} ({$driverPhone}) on Order #{$order->order_number}"
                    . ($refundAmount > 0 ? ' — Refunded ' . number_format($refundAmount, 3) . ' KWD driver payout to wallet.' : '.'),
                'target_url'   => route('all.scheduled.trip.orders', [], false),
                'icon'         => 'bx-truck',
                'icon_bg'      => 'rgba(245, 158, 11, 0.15)',
                'icon_color'   => '#F59E0B',
                'status'       => 'warning',
                'reference_id' => $order->id,
            ]);
        } catch (\Throwable $ignoreAdmin) {}

        $order->load([
            'scheduledTrip.route.originCountry',
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCountry',
            'scheduledTrip.route.destinationCity',
            'customer.companyProfile',
            'driver',
            'truckType',
            'truckSubType',
            'pickupCity',
            'dropoffCity',
            'invoice',
            'proofOfDelivery',
            'proofOfDeliveries',
            'driverInvitations.driver.driverProfile',
            'driverInvitations.driverTruck.truckType',
        ]);
        $this->attachFleetProgress($order);

        return response()->json([
            'status'             => true,
            'message'            => $this->pickLocalizedMsg(
                $request,
                $refundAmount > 0
                    ? 'External driver assigned and ' . number_format($refundAmount, 3) . ' KWD refunded to your Salasil Wallet.'
                    : 'External driver assigned successfully.',
                $refundAmount > 0
                    ? 'تم تعيين السائق الخارجي بنجاح واسترداد ' . number_format($refundAmount, 3) . ' د.ك إلى محفظة سلاسل.'
                    : 'تم تعيين السائق الخارجي بنجاح.',
                $refundAmount > 0
                    ? 'بیرونی ڈرائیور مقرر ہو گیا اور ' . number_format($refundAmount, 3) . ' د.ك سلاسل والٹ میں واپس کر دیے گئے۔'
                    : 'بیرونی ڈرائیور کامیابی سے مقرر کر دیا گیا۔'
            ),
            'refunded_amount'    => $refundAmount,
            'new_wallet_balance' => $newBalance,
            'data'               => $order,
        ], 200);
    }

    /**
     * Confirm delivery completion for an external driver slot (by Customer from Tracking Screen or by Admin).
     */
    public function confirmExternalDriverDelivery(Request $request, $id)
    {
        \App\Services\TransportCompanyService::ensureSchema();
        $found = $this->resolveOrderByLookup($id);
        if (!$found) {
            return response()->json(['status' => false, 'message' => 'Scheduled trip order not found'], 404);
        }

        $authUser = $request->user('sanctum') ?? $request->user();
        if (!$this->userCanManageOrder($authUser, $found)) {
            return response()->json(['status' => false, 'message' => 'Unauthorized to confirm delivery on this order.'], 403);
        }

        $isAdminActor = $authUser && in_array(strtolower((string) $authUser->role), ['admin', 'super_admin', 'staff'], true);
        $targetExtId = $request->filled('ext_id') ? trim((string) $request->input('ext_id')) : null;
        $receiverName = $request->filled('receiver_name') ? trim((string) $request->input('receiver_name')) : null;
        $deliveryNotes = $request->filled('notes') ? trim((string) $request->input('notes')) : null;

        $errorMsg = null;
        $order = null;
        $confirmedDriverName = 'External Driver';

        DB::transaction(function () use (
            $found,
            $request,
            $isAdminActor,
            $targetExtId,
            $receiverName,
            $deliveryNotes,
            &$errorMsg,
            &$order,
            &$confirmedDriverName
        ) {
            $order = ScheduledTripOrder::where('id', $found->id)->lockForUpdate()->first();
            if (!$order) {
                $errorMsg = 'Order not found.';
                return;
            }

            $extList = $this->getActiveExternalDriversList($order);
            if (empty($extList)) {
                $errorMsg = $this->pickLocalizedMsg(
                    $request,
                    'No external driver is assigned to this order.',
                    'لا يوجد سائق خارجي معيّن على هذا الطلب.',
                    'اس آرڈر پر کوئی بیرونی ڈرائیور مقرر نہیں ہے۔'
                );
                return;
            }

            $matchedIndex = null;
            foreach ($extList as $idx => $ext) {
                $isDone = strtolower((string) ($ext['status'] ?? '')) === 'completed'
                    || strtolower((string) ($ext['stage'] ?? '')) === 'delivered';
                if ($targetExtId !== null && ($ext['ext_id'] ?? '') === $targetExtId) {
                    $matchedIndex = $idx;
                    break;
                }
                if ($targetExtId === null && !$isDone && $matchedIndex === null) {
                    $matchedIndex = $idx;
                }
            }

            if ($matchedIndex === null) {
                $matchedIndex = 0;
            }

            $confirmedDriverName = $extList[$matchedIndex]['driver_name'] ?? 'External Driver';
            $extList[$matchedIndex]['status'] = 'completed';
            $extList[$matchedIndex]['stage'] = 'delivered';
            $extList[$matchedIndex]['completed_at'] = now()->toIso8601String();
            $extList[$matchedIndex]['completed_by'] = $isAdminActor ? 'admin' : 'customer';
            if ($receiverName !== null && $receiverName !== '') {
                $extList[$matchedIndex]['receiver_name'] = $receiverName;
            }
            if ($deliveryNotes !== null && $deliveryNotes !== '') {
                $extList[$matchedIndex]['delivery_notes'] = $deliveryNotes;
            }

            $order->external_drivers = $extList;

            // Sync overall order status across internal invitations + external drivers
            $required = max(1, (int) ($order->number_of_trucks ?: $order->booked_capacity ?: 1));
            $internalCompleted = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                ->where(function ($q) {
                    $q->where('status', 'completed')
                      ->orWhere('driver_stage', 'delivered');
                })
                ->count();
            $externalCompleted = count(array_filter($extList, function ($item) {
                return strtolower((string) ($item['status'] ?? '')) === 'completed'
                    || strtolower((string) ($item['stage'] ?? '')) === 'delivered';
            }));

            if (($internalCompleted + $externalCompleted) >= $required) {
                $order->status = 'delivered';
                if ($order->scheduled_trip_id) {
                    $trip = ScheduledTrip::find($order->scheduled_trip_id);
                    if ($trip) {
                        $isUnlimitedTrip = ((int) ($trip->number_of_trucks ?? 0) <= 0
                            || (int) ($trip->total_capacity ?? 0) <= 0
                            || (int) ($trip->total_capacity ?? 0) >= 999);
                        if (!$isUnlimitedTrip) {
                            $pendingOrders = $trip->orders()
                                ->where('id', '!=', $order->id)
                                ->whereNotIn('status', ['delivered', 'completed', 'canceled'])
                                ->count();
                            if ($pendingOrders === 0 && (int) $trip->available_capacity <= 0) {
                                $trip->status = 'completed';
                                $trip->save();
                            }
                        }
                    }
                }
            } elseif (in_array(strtolower((string) $order->status), ['new', 'pending', 'confirmed'], true)) {
                $order->status = 'in_transit';
            }

            $order->save();
        });

        if ($errorMsg !== null) {
            return response()->json([
                'status'  => false,
                'message' => $errorMsg,
            ], 422);
        }

        try {
            \App\Services\AdminNotificationService::send([
                'type'         => 'order_delivered',
                'title'        => "External Delivery Confirmed ({$order->order_number})",
                'title_en'     => "External Delivery Confirmed ({$order->order_number})",
                'message'      => ($isAdminActor ? 'Admin' : 'Customer') . " confirmed delivery completion for external driver ({$confirmedDriverName}) on Order #{$order->order_number}.",
                'target_url'   => route('all.scheduled.trip.orders', [], false),
                'icon'         => 'bx-check-circle',
                'icon_bg'      => 'rgba(16, 185, 129, 0.15)',
                'icon_color'   => '#10B981',
                'status'       => 'success',
                'reference_id' => $order->id,
            ]);
        } catch (\Throwable $ignoreAdmin) {}

        $order->load([
            'scheduledTrip.route.originCountry',
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCountry',
            'scheduledTrip.route.destinationCity',
            'customer.companyProfile',
            'driver',
            'truckType',
            'truckSubType',
            'pickupCity',
            'dropoffCity',
            'invoice',
            'proofOfDelivery',
            'proofOfDeliveries',
            'driverInvitations.driver.driverProfile',
            'driverInvitations.driverTruck.truckType',
        ]);
        $this->attachFleetProgress($order);

        return response()->json([
            'status'  => true,
            'message' => $this->pickLocalizedMsg(
                $request,
                'Delivery confirmed successfully.',
                'تم تأكيد استلام وإتمام التسليم بنجاح.',
                'ڈیلیوری مکمل ہونے کی تصدیق کامیابی سے ہو گئی۔'
            ),
            'data'    => $order,
        ], 200);
    }

    /**
     * Customer directly invites a registered Salasil driver by their code (e.g. DR-XXXXX) to an unfilled truck slot.
     */
    public function inviteDriverByCode(Request $request, $id)
    {
        \App\Services\TransportCompanyService::ensureSchema();
        $found = $this->resolveOrderByLookup($id);
        if (!$found) {
            return response()->json(['status' => false, 'message' => 'Scheduled trip order not found'], 404);
        }

        $authUser = $request->user('sanctum') ?? $request->user();
        if (!$this->userCanManageOrder($authUser, $found)) {
            return response()->json(['status' => false, 'message' => 'Unauthorized to modify this order.'], 403);
        }

        $rawCode = trim((string) ($request->input('driver_code') ?? $request->input('code') ?? ''));
        if ($rawCode === '') {
            return response()->json([
                'status'  => false,
                'message' => $this->pickLocalizedMsg(
                    $request,
                    'Please enter a valid driver code (e.g. DR-12345).',
                    'يرجى إدخال كود السائق بشكل صحيح (مثال: DR-12345).',
                    'براہ کرم درست ڈرائیور کوڈ درج کریں (مثلاً DR-12345)۔'
                ),
            ], 422);
        }

        $cleanCode = ltrim($rawCode, '#');
        if (str_starts_with($cleanCode, '{') && str_ends_with($cleanCode, '}')) {
            $decodedQr = json_decode($cleanCode, true);
            if (is_array($decodedQr) && !empty($decodedQr['code'])) {
                $cleanCode = trim((string) $decodedQr['code']);
            }
        }
        if (str_contains($cleanCode, 'driver/')) {
            $cleanCode = substr($cleanCode, strpos($cleanCode, 'driver/') + 7);
        }
        $cleanCode = trim($cleanCode);

        $targetDriver = User::where('role', 'driver')
            ->where(function ($q) use ($cleanCode) {
                $q->whereRaw('LOWER(client_code) = ?', [strtolower($cleanCode)]);
                if (ctype_digit($cleanCode)) {
                    $q->orWhereRaw('LOWER(client_code) = ?', ['dr-' . $cleanCode])
                      ->orWhereRaw('LOWER(client_code) = ?', ['tc-' . $cleanCode])
                      ->orWhereRaw('LOWER(client_code) = ?', ['drv-' . $cleanCode]);
                }
            })
            ->with(['driverProfile', 'trucks'])
            ->first();

        if (!$targetDriver) {
            return response()->json([
                'status'  => false,
                'message' => $this->pickLocalizedMsg(
                    $request,
                    "No registered driver found with code ({$cleanCode}).",
                    "لم يتم العثور على سائق مسجل بهذا الكود ({$cleanCode}).",
                    "اس کوڈ ({$cleanCode}) کے ساتھ کوئی رجسٹرڈ ڈرائیور نہیں ملا۔"
                ),
            ], 404);
        }

        if (strtolower((string) $targetDriver->status) !== 'active') {
            return response()->json([
                'status'  => false,
                'message' => $this->pickLocalizedMsg(
                    $request,
                    'This driver account is currently not active.',
                    'حساب هذا السائق غير مفعّل حالياً لاستقبال الرحلات.',
                    'اس ڈرائیور کا اکاؤنٹ فی الحال فعال نہیں ہے۔'
                ),
            ], 422);
        }

        $errorMsg = null;
        $order = null;
        $invitation = null;
        $offeredPrice = 0.0;

        DB::transaction(function () use (
            $found,
            $request,
            $targetDriver,
            &$errorMsg,
            &$order,
            &$invitation,
            &$offeredPrice
        ) {
            $order = ScheduledTripOrder::where('id', $found->id)->lockForUpdate()->first();
            if (!$order) {
                $errorMsg = 'Order not found.';
                return;
            }

            $statusLower = strtolower(trim((string) $order->status));
            if (in_array($statusLower, ['delivered', 'completed', 'canceled', 'cancelled'], true)) {
                $errorMsg = $this->pickLocalizedMsg(
                    $request,
                    'Cannot send a driver invitation on a completed or canceled order.',
                    'لا يمكن إرسال دعوة سائق لطلب مكتمل أو ملغي.',
                    'مکمل یا منسوخ شدہ آرڈر پر ڈرائیور کو دعوت نہیں بھیجی جا سکتی۔'
                );
                return;
            }

            $existingInv = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                ->where('driver_id', $targetDriver->id)
                ->lockForUpdate()
                ->latest()
                ->first();

            if ($existingInv && in_array($existingInv->status, ['accepted', 'completed'], true)) {
                $errorMsg = $this->pickLocalizedMsg(
                    $request,
                    'This driver is already assigned to this order.',
                    'هذا الكابتن معيّن بالفعل على هذا الطلب.',
                    'یہ ڈرائیور پہلے ہی اس آرڈر پر مقرر ہے۔'
                );
                return;
            }

            if ($existingInv && $existingInv->status === 'pending' && ($existingInv->invited_by ?? null) === 'customer' && $existingInv->created_at && $existingInv->created_at->gt(now()->subHours(24))) {
                $errorMsg = $this->pickLocalizedMsg(
                    $request,
                    'A direct invitation is already pending for this driver.',
                    'توجد دعوة معلّقة بالفعل لهذا الكابتن بانتظار موافقته.',
                    'اس ڈرائیور کے لیے پہلے ہی ایک دعوت منظوری کے انتظار میں ہے۔'
                );
                return;
            }

            $required = max(1, (int) ($order->number_of_trucks ?: $order->booked_capacity ?: 1));
            $internalAccepted = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                ->whereIn('status', ['accepted', 'completed'])
                ->count();
            $extCount = count($this->getActiveExternalDriversList($order));
            $otherPendingDirect = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                ->where('status', 'pending')
                ->where('invited_by', 'customer')
                ->where('driver_id', '!=', $targetDriver->id)
                ->where('created_at', '>', now()->subHours(24))
                ->count();

            if (($internalAccepted + $extCount + $otherPendingDirect) >= $required) {
                $errorMsg = $this->pickLocalizedMsg(
                    $request,
                    'All truck slots on this order are already assigned or have pending direct invitations.',
                    'جميع الشاحنات المطلوبة في هذا الطلب معيّنة أو لديها دعوات مباشرة معلّقة.',
                    'اس آرڈر کے تمام ٹرک پہلے ہی مقرر ہیں یا ان کی براہِ راست دعوت زیرِ التواء ہے۔'
                );
                return;
            }

            $trip = $order->scheduled_trip_id ? ScheduledTrip::find($order->scheduled_trip_id) : null;
            if (isset($order->driver_price) && $order->driver_price !== null && (float) $order->driver_price > 0) {
                $offeredPrice = round((float) $order->driver_price, 2);
            } elseif ($trip && $trip->driver_price !== null && (float) $trip->driver_price > 0) {
                $offeredPrice = round((float) $trip->driver_price, 2);
            } elseif ($trip && (float) $trip->price > 0) {
                $offeredPrice = round((float) $trip->price, 2);
            } else {
                $offeredPrice = round((float) ($order->trip_price ?? 0), 2);
            }

            $defaultTruckId = \App\Services\CustomerTripNotificationService::resolveDefaultTruckId((int) $targetDriver->id);
            $hasInvitedBy = Schema::hasColumn('scheduled_trip_driver_invitations', 'invited_by');

            if ($existingInv) {
                $existingInv->scheduled_trip_id = $order->scheduled_trip_id;
                $existingInv->driver_truck_id = $defaultTruckId ?: $existingInv->driver_truck_id;
                $existingInv->offered_price = $offeredPrice;
                $existingInv->channel = 'in_app';
                if ($hasInvitedBy) {
                    $existingInv->invited_by = 'customer';
                }
                $existingInv->status = 'pending';
                $existingInv->driver_stage = null;
                $existingInv->accepted_at = null;
                $existingInv->rejection_reason = null;
                $existingInv->created_at = now();
                $existingInv->updated_at = now();
                $existingInv->save();
                $invitation = $existingInv;
            } else {
                $payload = [
                    'scheduled_trip_id'       => $order->scheduled_trip_id,
                    'scheduled_trip_order_id' => $order->id,
                    'driver_id'               => $targetDriver->id,
                    'driver_truck_id'         => $defaultTruckId,
                    'offered_price'           => $offeredPrice,
                    'channel'                 => 'in_app',
                    'status'                  => 'pending',
                    'rejection_reason'        => null,
                ];
                if ($hasInvitedBy) {
                    $payload['invited_by'] = 'customer';
                }
                $invitation = ScheduledTripDriverInvitation::create($payload);
            }
        });

        if ($errorMsg !== null) {
            return response()->json([
                'status'  => false,
                'message' => $errorMsg,
            ], 422);
        }

        // Send immediate trilingual notification to the invited driver in the Driver App
        try {
            $order->loadMissing([
                'scheduledTrip.route.originCity',
                'scheduledTrip.route.destinationCity',
                'pickupCity',
                'dropoffCity',
                'customer.companyProfile',
            ]);

            $cust = $order->customer;
            $customerName = $cust
                ? (optional($cust->companyProfile)->company_name ?: trim(($cust->fname ?? '') . ' ' . ($cust->lname ?? '')))
                : '';
            if ($customerName === '') {
                $customerName = 'Salasil Customer';
            }

            $origCity = $order->pickupCity ?: optional(optional($order->scheduledTrip)->route)->originCity;
            $destCity = $order->dropoffCity ?: optional(optional($order->scheduledTrip)->route)->destinationCity;
            $origEn = $origCity ? ($origCity->name_en ?: $origCity->name_ar) : 'Pick-Up';
            $destEn = $destCity ? ($destCity->name_en ?: $destCity->name_ar) : 'Drop-Off';
            $origAr = $origCity ? ($origCity->name_ar ?: $origEn) : 'التحميل';
            $destAr = $destCity ? ($destCity->name_ar ?: $destEn) : 'التسليم';
            $origUr = $origCity ? ($origCity->name_ur ?: $origAr) : $origAr;
            $destUr = $destCity ? ($destCity->name_ur ?: $destAr) : $destAr;

            $ordCode = $order->order_number ?: ('STO-' . $order->id);
            $priceStr = number_format($offeredPrice, 0);

            $titleEn = "Direct Trip Invitation from {$customerName} · #{$ordCode}";
            $titleAr = "دعوة رحلة مباشرة من العميل ({$customerName}) · #{$ordCode}";
            $titleUr = "کسٹمر ({$customerName}) کی جانب سے براہِ راست ٹرپ دعوت · #{$ordCode}";

            $bodyEn = "{$customerName} invited you directly using your driver code for trip #{$ordCode} ({$origEn} → {$destEn}) · Offered payout: {$priceStr} KWD. Tap to review, accept, or reject.";
            $bodyAr = "قام العميل ({$customerName}) بدعوتك مباشرة عبر كود السائق لتنفيذ الرحلة #{$ordCode} ({$origAr} ← {$destAr}) بأجر {$priceStr} د.ك. اضغط لعرض التفاصيل والقبول أو الرفض.";
            $bodyUr = "کسٹمر ({$customerName}) نے آپ کے ڈرائیور کوڈ کے ذریعے ٹرپ #{$ordCode} ({$origUr} ← {$destUr}) کے لیے مدعو کیا ہے (پیشکش: {$priceStr} د.ك)۔ تفصیلات دیکھنے، قبول یا مسترد کرنے کے لیے ٹیپ کریں۔";

            // Remove any older notification for the same invitation_id if re-invited so it surfaces fresh & unread
            DB::table('notifications')
                ->where('notifiable_id', $targetDriver->id)
                ->where('data->metadata->invitation_id', $invitation->id)
                ->delete();

            $directInviteData = [
                'type'                      => 'order',
                'is_direct_customer_invite' => true,
                'title'                     => $titleEn,
                'body'                      => $bodyEn,
                'title_en'                  => $titleEn,
                'body_en'                   => $bodyEn,
                'title_ar'                  => $titleAr,
                'body_ar'                   => $bodyAr,
                'title_ur'                  => $titleUr,
                'body_ur'                   => $bodyUr,
                'reference_id'              => $ordCode,
                'action_route'              => '/trip_request_details_screen',
                'metadata'                  => [
                    'invitation_id'             => $invitation->id,
                    'request_id'                => 'inv_' . $invitation->id,
                    'order_id'                  => $order->id,
                    'order_number'              => $ordCode,
                    'trip_id'                   => $order->scheduled_trip_id,
                    'from_city'                 => $origEn,
                    'to_city'                   => $destEn,
                    'price_kwd'                 => $offeredPrice,
                    'customer_name'             => $customerName,
                    'is_direct_customer_invite' => true,
                ],
            ];
            $directInviteNotifId = (string) Str::uuid();
            DB::table('notifications')->insert([
                'id'              => $directInviteNotifId,
                'type'            => 'App\\Notifications\\DirectCustomerTripInvitationNotification',
                'notifiable_type' => User::class,
                'notifiable_id'   => $targetDriver->id,
                'data'            => json_encode($directInviteData, JSON_UNESCAPED_UNICODE),
                'read_at'         => null,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
            \App\Services\FcmPushService::sendToUser($targetDriver, array_merge($directInviteData, ['notification_id' => $directInviteNotifId]));
        } catch (\Throwable $ignoreDriverNotif) {}

        $order->load([
            'scheduledTrip.route.originCountry',
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCountry',
            'scheduledTrip.route.destinationCity',
            'customer.companyProfile',
            'driver',
            'truckType',
            'truckSubType',
            'pickupCity',
            'dropoffCity',
            'invoice',
            'proofOfDelivery',
            'proofOfDeliveries',
            'driverInvitations.driver.driverProfile',
            'driverInvitations.driverTruck.truckType',
        ]);
        $this->attachFleetProgress($order);

        $drvFullName = trim(($targetDriver->fname ?? '') . ' ' . ($targetDriver->lname ?? '')) ?: ($targetDriver->client_code ?: 'Captain');

        return response()->json([
            'status'  => true,
            'message' => $this->pickLocalizedMsg(
                $request,
                "Invitation sent to {$drvFullName} ({$targetDriver->client_code}). Waiting for driver confirmation.",
                "تم إرسال دعوة الرحلة بنجاح إلى الكابتن {$drvFullName} ({$targetDriver->client_code}) وبانتظار موافقته.",
                "کیپٹن {$drvFullName} ({$targetDriver->client_code}) کو ٹرپ کی دعوت بھیج دی گئی ہے، منظوری کا انتظار ہے۔"
            ),
            'data'    => $order,
        ], 200);
    }

    /**
     * Cancel a pending direct customer driver invitation before the driver accepts it.
     */
    public function cancelDriverInvitation(Request $request, $id)
    {
        \App\Services\TransportCompanyService::ensureSchema();
        $found = $this->resolveOrderByLookup($id);
        if (!$found) {
            return response()->json(['status' => false, 'message' => 'Scheduled trip order not found'], 404);
        }

        $authUser = $request->user('sanctum') ?? $request->user();
        if (!$this->userCanManageOrder($authUser, $found)) {
            return response()->json(['status' => false, 'message' => 'Unauthorized to modify this order.'], 403);
        }

        $invitationId = (int) $request->input('invitation_id', 0);
        $errorMsg = null;
        $order = null;
        $canceledDriverId = null;

        DB::transaction(function () use ($found, $request, $invitationId, &$errorMsg, &$order, &$canceledDriverId) {
            $order = ScheduledTripOrder::where('id', $found->id)->lockForUpdate()->first();
            if (!$order) {
                $errorMsg = 'Order not found.';
                return;
            }

            $invQuery = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)->lockForUpdate();
            if ($invitationId > 0) {
                $invQuery->where('id', $invitationId);
            } else {
                $invQuery->where('status', 'pending')->where('invited_by', 'customer');
            }
            $inv = $invQuery->latest()->first();

            if (!$inv) {
                $errorMsg = $this->pickLocalizedMsg(
                    $request,
                    'Invitation not found.',
                    'لم يتم العثور على الدعوة المطلوبة.',
                    'مطلوبہ دعوت نہیں ملی۔'
                );
                return;
            }

            if (in_array($inv->status, ['accepted', 'completed'], true)) {
                $errorMsg = $this->pickLocalizedMsg(
                    $request,
                    'Cannot cancel invitation because the driver has already accepted the trip.',
                    'لا يمكن إلغاء الدعوة لأن الكابتن قد قَبِل الرحلة بالفعل.',
                    'دعوت منسوخ نہیں کی جا سکتی کیونکہ ڈرائیور نے ٹرپ پہلے ہی قبول کر لیا ہے۔'
                );
                return;
            }

            $inv->status = 'canceled';
            $inv->save();
            $canceledDriverId = (int) $inv->driver_id;
        });

        if ($errorMsg !== null) {
            return response()->json([
                'status'  => false,
                'message' => $errorMsg,
            ], 422);
        }

        if ($canceledDriverId && $order) {
            $this->notifyDriverInviteCanceledByCustomer($canceledDriverId, $order);
        }

        $order->load([
            'scheduledTrip.route.originCountry',
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCountry',
            'scheduledTrip.route.destinationCity',
            'customer.companyProfile',
            'driver',
            'truckType',
            'truckSubType',
            'pickupCity',
            'dropoffCity',
            'invoice',
            'proofOfDelivery',
            'proofOfDeliveries',
            'driverInvitations.driver.driverProfile',
            'driverInvitations.driverTruck.truckType',
        ]);
        $this->attachFleetProgress($order);

        return response()->json([
            'status'  => true,
            'message' => $this->pickLocalizedMsg(
                $request,
                'Driver invitation canceled successfully.',
                'تم إلغاء دعوة الكابتن بنجاح.',
                'ڈرائیور کی دعوت کامیابی سے منسوخ کر دی گئی۔'
            ),
            'data'    => $order,
        ], 200);
    }

    /**
     * Customer cancels the entire order BEFORE any driver accepts (0 / N accepted) with an automatic
     * 100% full refund back to their Salasil Wallet and trip capacity restoration.
     */
    public function cancelOrderByCustomer(Request $request, $id)
    {
        \App\Services\TransportCompanyService::ensureSchema();
        $found = $this->resolveOrderByLookup($id);
        if (!$found) {
            return response()->json(['status' => false, 'message' => 'Scheduled trip order not found'], 404);
        }

        $authUser = $request->user('sanctum') ?? $request->user();
        if (!$this->userCanManageOrder($authUser, $found)) {
            return response()->json(['status' => false, 'message' => 'Unauthorized to cancel this order.'], 403);
        }

        $reason = $request->filled('reason') ? trim((string) $request->input('reason')) : null;
        $errorMsg = null;
        $refundAmount = 0.0;
        $newBalance = null;
        $order = null;
        $canceledInviteDriverIds = [];

        DB::transaction(function () use (
            $found,
            $request,
            $reason,
            &$errorMsg,
            &$refundAmount,
            &$newBalance,
            &$order,
            &$canceledInviteDriverIds
        ) {
            $order = ScheduledTripOrder::where('id', $found->id)->lockForUpdate()->first();
            if (!$order) {
                $errorMsg = 'Order not found.';
                return;
            }

            $statusLower = strtolower(trim((string) $order->status));
            if (in_array($statusLower, ['canceled', 'cancelled'], true)) {
                $errorMsg = $this->pickLocalizedMsg(
                    $request,
                    'This order is already canceled.',
                    'هذا الطلب ملغي بالفعل.',
                    'یہ آرڈر پہلے ہی منسوخ ہو چکا ہے۔'
                );
                return;
            }

            if (in_array($statusLower, ['delivered', 'completed'], true)) {
                $errorMsg = $this->pickLocalizedMsg(
                    $request,
                    'Completed orders cannot be canceled.',
                    'لا يمكن إلغاء طلب مكتمل.',
                    'مکمل شدہ آرڈر منسوخ نہیں کیا جا سکتا۔'
                );
                return;
            }

            $internalAccepted = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                ->whereIn('status', ['accepted', 'completed'])
                ->count();
            $extCount = count($this->getActiveExternalDriversList($order));

            if ($internalAccepted > 0 || $extCount > 0) {
                $errorMsg = $this->pickLocalizedMsg(
                    $request,
                    'Cannot cancel order because a driver has already been assigned or accepted the trip.',
                    'لا يمكن إلغاء الطلب لأن هناك سائقاً قد قَبِل الرحلة أو تم تعيينه بالفعل.',
                    'آرڈر منسوخ نہیں کیا جا سکتا کیونکہ ایک ڈرائیور پہلے ہی مقرر ہو چکا ہے۔'
                );
                return;
            }

            // Cancel any pending invitations on this order
            $pendingInvs = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->get();
            foreach ($pendingInvs as $pInv) {
                $pInv->status = 'canceled';
                $pInv->save();
                if ($pInv->driver_id) {
                    $canceledInviteDriverIds[] = (int) $pInv->driver_id;
                }
            }

            // Restore capacity on capped scheduled trip
            if ($order->scheduled_trip_id) {
                $restoreUnits = max(1, (int) ($order->number_of_trucks ?: $order->booked_capacity ?: 1));
                $trip = ScheduledTrip::where('id', $order->scheduled_trip_id)->lockForUpdate()->first();
                if ($trip && (int) ($trip->number_of_trucks ?? 0) > 0 && (int) ($trip->total_capacity ?? 0) > 0 && (int) ($trip->total_capacity ?? 0) < 999) {
                    $newCap = min((int) $trip->total_capacity, (int) $trip->available_capacity + $restoreUnits);
                    $trip->available_capacity = $newCap;
                    $trip->save();
                }
            }

            // Full refund of paid order total_price back to Salasil Wallet (idempotent guard against double refund)
            $orderTotal = round((float) ($order->total_price ?? 0), 3);
            if (strtolower((string) $order->payment_status) === 'paid' && $orderTotal > 0 && $order->customer_id) {
                $alreadyFullRefunded = WalletTransaction::where('user_id', $order->customer_id)
                    ->where('scheduled_trip_order_id', $order->id)
                    ->where('type', 'refund')
                    ->where('description', 'like', 'Full refund for canceled%')
                    ->exists();

                if (!$alreadyFullRefunded) {
                    $lockedCustomer = User::where('id', $order->customer_id)->lockForUpdate()->first();
                    if ($lockedCustomer) {
                        $refundAmount = $orderTotal;
                        $lockedCustomer->increment('credit', $refundAmount);
                        $newBalance = round((float) $lockedCustomer->fresh()->credit, 3);

                        WalletTransaction::create([
                            'user_id'                 => $lockedCustomer->id,
                            'amount'                  => $refundAmount,
                            'type'                    => 'refund',
                            'balance_after'           => $newBalance,
                            'description'             => 'Full refund for canceled Scheduled Trip Order #' . $order->order_number
                                . ($reason ? (' · Reason: ' . $reason) : ''),
                            'scheduled_trip_id'       => $order->scheduled_trip_id,
                            'scheduled_trip_order_id' => $order->id,
                        ]);
                    }
                }
            }

            $invoice = Invoice::where('scheduled_trip_order_id', $order->id)->lockForUpdate()->first();
            if ($invoice) {
                $invoice->status = 'canceled';
                $invoice->notes = trim(($invoice->notes ? $invoice->notes . ' | ' : '') . 'Order canceled by customer before driver acceptance'
                    . ($refundAmount > 0 ? (' — Full refund of ' . number_format($refundAmount, 3) . ' KWD credited to Salasil Wallet.') : '.'));
                $invoice->save();
            }

            $order->status = 'canceled';
            if ($reason) {
                $order->notes = trim(($order->notes ? $order->notes . "\n" : '') . '[Canceled by Customer]: ' . $reason);
            }
            $order->save();
        });

        if ($errorMsg !== null) {
            return response()->json([
                'status'  => false,
                'message' => $errorMsg,
            ], 422);
        }

        foreach (array_unique($canceledInviteDriverIds) as $drvId) {
            $this->notifyDriverInviteCanceledByCustomer((int) $drvId, $order);
        }

        try {
            if ($order && $order->customer_id && ($cust = User::find($order->customer_id))) {
                $fmtAmt = number_format($refundAmount, 3);
                $cust->notify(new \App\Notifications\CustomerActivityNotification([
                    'title'        => 'Order Status Updated #' . $order->order_number,
                    'title_en'     => 'Order Canceled & Refunded · #' . $order->order_number,
                    'title_ar'     => 'تم إلغاء الطلب واسترداد الرصيد · #' . $order->order_number,
                    'title_ur'     => 'آرڈر منسوخ اور رقم واپس · #' . $order->order_number,
                    'body'         => $refundAmount > 0
                        ? "Your order #{$order->order_number} has been canceled and {$fmtAmt} KWD has been refunded to your Salasil Wallet."
                        : "Your order #{$order->order_number} has been canceled.",
                    'body_en'      => $refundAmount > 0
                        ? "Your order #{$order->order_number} has been canceled and {$fmtAmt} KWD has been refunded to your Salasil Wallet."
                        : "Your order #{$order->order_number} has been canceled.",
                    'body_ar'      => $refundAmount > 0
                        ? "تم إلغاء طلبك #{$order->order_number} بنجاح وإعادة مبلغ {$fmtAmt} د.ك بالكامل إلى محفظة سلاسل الخاصة بك."
                        : "تم إلغاء طلبك #{$order->order_number} بنجاح.",
                    'body_ur'      => $refundAmount > 0
                        ? "آپ کا آرڈر #{$order->order_number} منسوخ کر دیا گیا ہے اور مکمل رقم {$fmtAmt} د.ك آپ کے سلاسل والٹ میں واپس کر دی گئی ہے۔"
                        : "آپ کا آرڈر #{$order->order_number} منسوخ کر دیا گیا ہے۔",
                    'type'         => 'order',
                    'reference_id' => $order->order_number,
                    'action_route' => '/orders_screen',
                    'metadata'     => [
                        'order_id'           => $order->id,
                        'order_number'       => $order->order_number,
                        'status'             => 'canceled',
                        'refunded_amount'    => $refundAmount,
                        'new_wallet_balance' => $newBalance,
                    ],
                ]));
            }
        } catch (\Throwable $ignoreCustNotif) {}

        try {
            \App\Services\AdminNotificationService::send([
                'type'         => 'order_canceled',
                'title'        => "Order Canceled by Customer ({$order->order_number})",
                'title_en'     => "Order Canceled by Customer ({$order->order_number})",
                'message'      => "Customer canceled Order #{$order->order_number} prior to driver acceptance"
                    . ($refundAmount > 0 ? ' — Refunded ' . number_format($refundAmount, 3) . ' KWD to Salasil Wallet.' : '.'),
                'target_url'   => route('all.scheduled.trip.orders', [], false),
                'icon'         => 'bx-x-circle',
                'icon_bg'      => 'rgba(239, 68, 68, 0.15)',
                'icon_color'   => '#EF4444',
                'status'       => 'danger',
                'reference_id' => $order->id,
            ]);
        } catch (\Throwable $ignoreAdmin) {}

        $order->load([
            'scheduledTrip.route.originCountry',
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCountry',
            'scheduledTrip.route.destinationCity',
            'customer.companyProfile',
            'driver',
            'truckType',
            'truckSubType',
            'pickupCity',
            'dropoffCity',
            'invoice',
            'proofOfDelivery',
            'proofOfDeliveries',
            'driverInvitations.driver.driverProfile',
            'driverInvitations.driverTruck.truckType',
        ]);
        $this->attachFleetProgress($order);

        return response()->json([
            'status'             => true,
            'message'            => $this->pickLocalizedMsg(
                $request,
                $refundAmount > 0
                    ? 'Order canceled and ' . number_format($refundAmount, 3) . ' KWD refunded to your Salasil Wallet.'
                    : 'Order canceled successfully.',
                $refundAmount > 0
                    ? 'تم إلغاء الطلب بنجاح واسترداد مبلغ ' . number_format($refundAmount, 3) . ' د.ك بالكامل إلى محفظة سلاسل.'
                    : 'تم إلغاء الطلب بنجاح.',
                $refundAmount > 0
                    ? 'آرڈر منسوخ ہو گیا اور ' . number_format($refundAmount, 3) . ' د.ك مکمل طور پر سلاسل والٹ میں واپس کر دیے گئے۔'
                    : 'آرڈر کامیابی سے منسوخ کر دیا گیا۔'
            ),
            'refunded_amount'    => $refundAmount,
            'new_wallet_balance' => $newBalance,
            'data'               => $order,
        ], 200);
    }

    private function notifyDriverInviteCanceledByCustomer(int $driverId, ?ScheduledTripOrder $order): void
    {
        if ($driverId <= 0 || !$order) {
            return;
        }
        try {
            $ordCode = $order->order_number ?: ('STO-' . $order->id);
            DB::table('notifications')
                ->where('notifiable_id', $driverId)
                ->where('data->metadata->order_id', $order->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);

            $cancelNotifData = [
                'type'         => 'system',
                'title'        => "Trip Invitation Canceled · #{$ordCode}",
                'body'         => "The customer canceled the pending trip invitation for order #{$ordCode}.",
                'title_en'     => "Trip Invitation Canceled · #{$ordCode}",
                'body_en'      => "The customer canceled the pending trip invitation for order #{$ordCode}.",
                'title_ar'     => "تم إلغاء دعوة الرحلة · #{$ordCode}",
                'body_ar'      => "قام العميل بإلغاء دعوة الرحلة المعلّقة للطلب #{$ordCode}.",
                'title_ur'     => "ٹرپ کی دعوت منسوخ · #{$ordCode}",
                'body_ur'      => "کسٹمر نے آرڈر #{$ordCode} کی زیرِ التواء ٹرپ دعوت منسوخ کر دی ہے۔",
                'reference_id' => $ordCode,
                'action_route' => '/driver_trip_requests_screen',
                'metadata'     => [
                    'order_id'     => $order->id,
                    'order_number' => $ordCode,
                ],
            ];
            $cancelNotifId = (string) Str::uuid();
            DB::table('notifications')->insert([
                'id'              => $cancelNotifId,
                'type'            => 'App\\Notifications\\DirectCustomerInvitationCanceledNotification',
                'notifiable_type' => User::class,
                'notifiable_id'   => $driverId,
                'data'            => json_encode($cancelNotifData, JSON_UNESCAPED_UNICODE),
                'read_at'         => null,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
            \App\Services\FcmPushService::sendToUserId($driverId, array_merge($cancelNotifData, ['notification_id' => $cancelNotifId]));
        } catch (\Throwable $e) {}
    }

    /**
     * Dispatch in-app Bell + Firebase FCM push notification to eligible active drivers
     * whose main truck type (or transport company fleet) & origin country match a newly placed order.
     */
    private function notifyMatchingDriversOfNewOrder(int $orderId): void
    {
        if ($orderId <= 0) {
            return;
        }

        $order = ScheduledTripOrder::with([
            'scheduledTrip.route.originCountry',
            'scheduledTrip.route.originCity.country',
            'scheduledTrip.route.destinationCity',
            'pickupCountry',
            'pickupCity.country',
            'dropoffCity',
            'truckType',
        ])->find($orderId);

        if (!$order || in_array(strtolower((string) $order->status), ['canceled', 'cancelled', 'delivered', 'completed'], true)) {
            return;
        }

        $trip = $order->scheduledTrip;
        $targetTruckTypeId = (int) ($order->truck_type_id ?: ($trip ? $trip->truck_type_id : 0));
        $targetTruckSubTypeId = (int) ($order->truck_sub_type_id ?: ($trip ? $trip->truck_sub_type_id : 0));

        $originCountryId = (int) (
            $order->pickup_country_id
            ?: optional($order->pickupCity)->country_id
            ?: optional(optional($trip)->route)->origin_country_id
            ?: optional(optional(optional($trip)->route)->originCity)->country_id
            ?: 0
        );

        $origCity = $order->pickupCity ?: optional(optional($trip)->route)->originCity;
        $destCity = $order->dropoffCity ?: optional(optional($trip)->route)->destinationCity;

        $origEn = $origCity ? ($origCity->name_en ?: $origCity->name_ar ?: 'Pick-Up') : 'Pick-Up';
        $destEn = $destCity ? ($destCity->name_en ?: $destCity->name_ar ?: 'Drop-Off') : 'Drop-Off';
        $origAr = $origCity ? ($origCity->name_ar ?: $origEn) : 'موقع التحميل';
        $destAr = $destCity ? ($destCity->name_ar ?: $destEn) : 'موقع التسليم';
        $origUr = $origCity ? ($origCity->name_ur ?: $origAr ?: $origEn) : $origEn;
        $destUr = $destCity ? ($destCity->name_ur ?: $destAr ?: $destEn) : $destEn;

        $ordCode = $order->order_number ?: ('STO-' . $order->id);
        $trucksReq = max(1, (int) ($order->number_of_trucks ?: 1));
        $perTruckPayout = $trip && (float) ($trip->driver_price ?? 0) > 0
            ? (float) $trip->driver_price
            : ($trip && (float) ($trip->price ?? 0) > 0
                ? (float) $trip->price
                : round(((float) ($order->total_price ?? 0)) / $trucksReq, 3));
        $priceFmt = number_format($perTruckPayout, 0);

        // Determine recipient drivers
        $preAssignedDriverId = (int) ($order->driver_id ?: ($trip ? $trip->driver_id : 0));
        if ($preAssignedDriverId > 0) {
            $candidates = User::where('id', $preAssignedDriverId)
                ->where('role', 'driver')
                ->get();
        } else {
            $driverQuery = User::with(['driverProfile', 'driverTrucks'])
                ->where('role', 'driver')
                ->where('status', 'active');

            if ($originCountryId > 0) {
                $driverQuery->where(function ($q) use ($originCountryId) {
                    $q->where('country_id', $originCountryId)
                      ->orWhereNull('country_id');
                });
            }

            $candidates = $driverQuery->limit(150)->get()->filter(function (User $drv) use ($targetTruckTypeId, $targetTruckSubTypeId) {
                $profile = $drv->driverProfile;
                if ($profile && ($profile->availability_status ?? 'available') === 'offline') {
                    return false;
                }

                // Skip company sub-drivers (they only receive company-dispatched trips)
                $meta = \App\Services\TransportCompanyService::resolveDriverAccountMeta($drv);
                if (!empty($meta['is_company_driver'])) {
                    return false;
                }

                // Respect driver's app_settings toggles if configured
                if ($profile && !empty($profile->app_settings)) {
                    $settings = is_array($profile->app_settings)
                        ? $profile->app_settings
                        : json_decode((string) $profile->app_settings, true);
                    if (is_array($settings)) {
                        if (array_key_exists('available_for_trips', $settings) && !filter_var($settings['available_for_trips'], FILTER_VALIDATE_BOOLEAN)) {
                            return false;
                        }
                        if (array_key_exists('new_trip_requests_notification', $settings) && !filter_var($settings['new_trip_requests_notification'], FILTER_VALIDATE_BOOLEAN)) {
                            return false;
                        }
                    }
                }

                if ($targetTruckTypeId <= 0) {
                    return true;
                }

                if (!empty($meta['is_transport_company'])) {
                    $fleetTypes = \App\Services\TransportCompanyService::getCompanyFleetTruckTypeIds((int) $drv->id);
                    return empty($fleetTypes) || in_array($targetTruckTypeId, $fleetTypes, true);
                }

                $mainTruck = $drv->driverTrucks
                    ? ($drv->driverTrucks->firstWhere('is_default', true) ?: $drv->driverTrucks->first())
                    : null;
                $drvTruckTypeId = (int) ($mainTruck ? $mainTruck->truck_type_id : ($profile ? $profile->truck_type_id : 0));
                if ($drvTruckTypeId > 0 && $drvTruckTypeId !== $targetTruckTypeId) {
                    return false;
                }

                if ($targetTruckSubTypeId > 0) {
                    $drvSubTypeId = (int) ($mainTruck ? $mainTruck->truck_sub_type_id : ($profile ? $profile->truck_sub_type_id : 0));
                    if ($drvSubTypeId > 0 && $drvSubTypeId !== $targetTruckSubTypeId) {
                        return false;
                    }
                }

                return $drvTruckTypeId > 0;
            })->values();
        }

        if ($candidates->isEmpty()) {
            return;
        }

        $showPriceInDriverPush = \App\Http\Controllers\PaymentControlController::isDriverEarningsWalletEnabled()
            && \App\Http\Controllers\PaymentControlController::isEnabledForPlatform('ios')
            && \App\Http\Controllers\PaymentControlController::isEnabledForPlatform('android');

        $titleEn = "New Trip Request Available · #{$ordCode}";
        $bodyEn  = "New trip request ({$origEn} → {$destEn})" . (($showPriceInDriverPush && $perTruckPayout > 0) ? " · Payout: {$priceFmt} KWD" : '') . '. Tap to review and accept.';
        $titleAr = "طلب رحلة جديد متاح · #{$ordCode}";
        $bodyAr  = "يتوفر طلب رحلة جديد ({$origAr} ← {$destAr})" . (($showPriceInDriverPush && $perTruckPayout > 0) ? " بأجر {$priceFmt} د.ك" : '') . '. اضغط لعرض التفاصيل وقبول الرحلة.';
        $titleUr = "نئی ٹرپ درخواست دستیاب ہے · #{$ordCode}";
        $bodyUr  = "نئی ٹرپ درخواست ({$origUr} ← {$destUr})" . (($showPriceInDriverPush && $perTruckPayout > 0) ? " · معاوضہ: {$priceFmt} د.ك" : '') . '۔ تفصیلات دیکھنے اور قبول کرنے کے لیے ٹیپ کریں۔';

        $notifData = [
            'type'         => 'order',
            'title'        => $titleEn,
            'body'         => $bodyEn,
            'title_en'     => $titleEn,
            'body_en'      => $bodyEn,
            'title_ar'     => $titleAr,
            'body_ar'      => $bodyAr,
            'title_ur'     => $titleUr,
            'body_ur'      => $bodyUr,
            'reference_id' => $ordCode,
            'action_route' => '/trip_request_details_screen',
            'metadata'     => [
                'request_id'   => 'ord_' . $order->id,
                'order_id'     => $order->id,
                'order_number' => $ordCode,
                'trip_id'      => $order->scheduled_trip_id,
                'from_city'    => $origEn,
                'to_city'      => $destEn,
                'price_kwd'    => $perTruckPayout,
            ],
        ];

        foreach ($candidates as $driverUser) {
            try {
                $notifId = (string) Str::uuid();
                DB::table('notifications')->insert([
                    'id'              => $notifId,
                    'type'            => 'App\\Notifications\\NewTripRequestNotification',
                    'notifiable_type' => User::class,
                    'notifiable_id'   => $driverUser->id,
                    'data'            => json_encode($notifData, JSON_UNESCAPED_UNICODE),
                    'read_at'         => null,
                    'created_at'      => now(),
                    'updated_at'      => now(),
                ]);
                \App\Services\FcmPushService::sendToUser($driverUser, array_merge($notifData, ['notification_id' => $notifId]));
            } catch (\Throwable $e) {}
        }
    }
}
