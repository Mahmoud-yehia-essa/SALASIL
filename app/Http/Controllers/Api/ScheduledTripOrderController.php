<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ScheduledTripOrder;
use App\Models\ScheduledTrip;
use App\Models\Invoice;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\DriverSharedDocumentService;
use App\Support\TripTranslationHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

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

        $remaining = max(0, $required - $acceptedCount);
        $fleetReady = $acceptedCount >= $required || ($acceptedCount > 0 && (bool) optional($order->scheduledTrip)->fleet_override);

        $order->setAttribute('fleet_required', $required);
        $order->setAttribute('fleet_accepted', $acceptedCount);
        $order->setAttribute('fleet_remaining', $remaining);
        $order->setAttribute('fleet_ready', $fleetReady);
        $order->setAttribute('assigned_drivers', $assignedDrivers);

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
        $order->status         = 'new';
        $requestedMethod       = strtolower(trim((string) ($request->payment_method ?: 'credit')));
        $isCreditPayment       = in_array($requestedMethod, ['credit', 'wallet', 'salasil_credit', 'salasil_wallet'], true);

        if (!$isCreditPayment) {
            return response()->json([
                'status'  => false,
                'message' => 'Scheduled trip bookings can only be paid using your Salasil Credit wallet balance.',
                'errors'  => [
                    'payment_method' => ['Only Salasil Credit wallet payment is accepted for scheduled trip bookings.'],
                ],
            ], 422);
        }

        $order->payment_method = 'credit';
        $order->payment_status = 'paid';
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
        if ($customerCredit < (float) $order->total_price) {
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
        } catch (\Throwable $ignoreOrderNotif) {}

        try {
            \App\Services\AdminNotificationService::newOrderCreated($order);
        } catch (\Throwable $ignoreAdminNotif) {}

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

        // Restore capacity if canceling an active/new order for the first time (only for capped trips)
        if ($request->status === 'canceled' && $previousStatus !== 'canceled') {
            $restoreUnits = max(1, (int) ($order->number_of_trucks ?: $order->booked_capacity ?: 1));
            $trip = ScheduledTrip::find($order->scheduled_trip_id);
            if ($trip && (int) ($trip->number_of_trucks ?? 0) > 0 && (int) ($trip->total_capacity ?? 0) > 0 && (int) ($trip->total_capacity ?? 0) < 999) {
                $newCap = min((int) $trip->total_capacity, (int) $trip->available_capacity + $restoreUnits);
                $trip->update(['available_capacity' => $newCap]);
            }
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
}
