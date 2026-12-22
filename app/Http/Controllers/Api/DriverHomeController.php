<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\ScheduledTrip;
use App\Models\ScheduledTripDriverInvitation;
use App\Models\Shipment;
use App\Models\ShipmentDriverInvitation;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\ScheduledTripOrder;
use App\Models\ProofOfDelivery;
use App\Models\DriverTruck;
use App\Models\DriverProfile;
use App\Models\TruckType;
use App\Models\TruckSubType;
use App\Support\TripTranslationHelper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class DriverHomeController extends Controller
{
    /**
     * Each driver has strictly 24 hours to accept a trip offer.
     * Once 24 hours elapse for that driver, the trip disappears for that driver
     * permanently and can no longer be accepted by that driver.
     */
    private const REQUEST_ACCEPT_TTL_HOURS = 24;

    private array $driverCreatedCache = [];

    private function resolveDriverCreatedAt(int $driverId): ?Carbon
    {
        if (!array_key_exists($driverId, $this->driverCreatedCache)) {
            $drv = $driverId > 0 ? User::select('id', 'created_at')->find($driverId) : null;
            $this->driverCreatedCache[$driverId] = ($drv && $drv->created_at)
                ? Carbon::parse($drv->created_at)
                : null;
        }
        return $this->driverCreatedCache[$driverId];
    }

    /**
     * Compute the immutable 24-hour acceptance window for a specific (driverId, offerKey).
     */
    private function resolveDriverOfferWindow(
        int $driverId,
        string $offerKey,
        $entityCreatedAt = null,
        bool $isDirectInvitation = false,
        $explicitExpiresAt = null
    ): array {
        $baseCreated = $entityCreatedAt ? Carbon::parse($entityCreatedAt) : now();

        if ($isDirectInvitation) {
            $offeredAt = $baseCreated;
        } else {
            $cacheKey = "salasil_drv_offer_window_v1_{$driverId}_{$offerKey}";
            $cachedIso = null;
            try {
                $cachedIso = Cache::get($cacheKey);
            } catch (\Throwable $e) {
            }

            if (is_string($cachedIso) && $cachedIso !== '') {
                $offeredAt = Carbon::parse($cachedIso);
            } else {
                $drvCreated = $this->resolveDriverCreatedAt($driverId);
                $offeredAt = ($drvCreated && $drvCreated->gt($baseCreated))
                    ? $drvCreated->copy()
                    : $baseCreated->copy();
                try {
                    Cache::forever($cacheKey, $offeredAt->toIso8601String());
                } catch (\Throwable $e) {
                }
            }
        }

        $expiresAt = $explicitExpiresAt
            ? Carbon::parse($explicitExpiresAt)
            : $offeredAt->copy()->addHours(self::REQUEST_ACCEPT_TTL_HOURS);
        $remaining = (int) now()->diffInSeconds($expiresAt, false);

        return [
            'offered_at'        => $offeredAt,
            'expires_at'        => $expiresAt,
            'remaining_seconds' => max(0, $remaining),
            'is_expired'        => $remaining <= 0,
            'is_expiring_soon'  => $remaining > 0 && $remaining <= 7200,
        ];
    }

    private function localizedExpiredOfferMessage(Request $request): string
    {
        $lang = strtolower(substr((string) $request->header('Accept-Language', 'en'), 0, 2));
        if ($lang === 'ar') {
            return 'انتهت مهلة الـ 24 ساعة المتاحة لقبول هذه الرحلة.';
        }
        if ($lang === 'ur') {
            return 'اس ٹرپ کو قبول کرنے کی 24 گھنٹے کی مدت ختم ہو چکی ہے۔';
        }
        return 'The 24-hour window to accept this trip request has expired.';
    }

    /**
     * Get home statistics and active trip summary for the driver.
     */
    public function homeStats(Request $request)
    {
        $driverId = (int) $this->resolveDriverId($request);
        $driver = User::find($driverId);
        $user = $driver;
        $accountMeta = \App\Services\TransportCompanyService::resolveDriverAccountMeta($driver);
        $fleetScopeIds = $accountMeta['is_transport_company']
            ? array_merge([$driverId], \App\Services\TransportCompanyService::getCompanyDriverIds($driverId))
            : [$driverId];

        // 2. Count "Trip Requests" (Pending invitations + Matching new customer orders + Open scheduled trips + Direct shipment invitations)
        $countryFilter = $this->resolveDriverCountryFilter($request);
        [$driverTruckTypeId, $driverTruckSubTypeId] = $this->resolveDriverTruckFilters((int) $driverId);
        $requestBuckets = $this->getDriverRequestBuckets((int) $driverId, $countryFilter);
        $scheduledRequestsCount = $requestBuckets['invitations']->count()
            + $requestBuckets['matchingOrders']->count()
            + $requestBuckets['matchingTrips']->count();

        $shipmentInvs = ShipmentDriverInvitation::with([
            'shipment.pickupCountry',
            'shipment.pickupCity.country',
        ])
            ->where('driver_id', $driverId)
            ->where('status', 'pending')
            ->get()
            ->filter(function ($sInv) use ($driverId, $countryFilter, $driverTruckTypeId, $driverTruckSubTypeId) {
                $sh = $sInv->shipment;
                if (!$sh) {
                    return false;
                }
                $win = $this->resolveDriverOfferWindow((int) $driverId, 'shipment_inv_' . $sInv->id, $sInv->created_at, true);
                if ($win['is_expired']) {
                    return false;
                }
                if ($driverTruckTypeId && $sh->truck_type_id && (int) $sh->truck_type_id !== (int) $driverTruckTypeId) {
                    return false;
                }
                if ($driverTruckSubTypeId && $sh->truck_sub_type_id && (int) $sh->truck_sub_type_id !== (int) $driverTruckSubTypeId) {
                    return false;
                }
                [$countryId, $country] = $this->resolveShipmentOriginCountry($sh);
                return $this->matchesOriginCountry($countryId, $country, $countryFilter);
            });

        $shipmentRequestsCount = $shipmentInvs->count();

        $tripRequestsCount = $scheduledRequestsCount + $shipmentRequestsCount;

        // 3. Count "Active Trips" (Accepted invitations where THIS driver or transport company fleet hasn't completed delivery yet)
        $acceptedScheduledTripsCount = ScheduledTripDriverInvitation::where(function ($oq) use ($driverId, $fleetScopeIds, $accountMeta) {
                $oq->whereIn('driver_id', $fleetScopeIds);
                if ($accountMeta['is_transport_company'] && Schema::hasColumn('scheduled_trip_driver_invitations', 'transport_company_id')) {
                    $oq->orWhere('transport_company_id', $driverId);
                }
            })
            ->where('status', 'accepted')
            ->where(function ($q) {
                $q->whereNull('driver_stage')
                  ->orWhere('driver_stage', '!=', 'delivered');
            })
            ->whereHas('scheduledTrip', function ($sq) {
                $sq->whereNotIn('status', ['completed', 'cancelled', 'canceled']);
            })
            ->where(function ($q) {
                $q->whereNull('scheduled_trip_order_id')
                  ->orWhereHas('scheduledTripOrder', function ($oq) {
                      $oq->whereNotIn('status', ['canceled', 'cancelled']);
                  });
            })
            ->count();

        $directScheduledTripsCount = ScheduledTrip::where('driver_id', $driverId)
            ->whereNotIn('status', ['completed', 'cancelled', 'canceled'])
            ->whereDoesntHave('driverInvitations', function ($iq) use ($driverId) {
                $iq->where('driver_id', $driverId)->where('status', 'completed');
            })
            ->count();

        $acceptedShipmentTripsCount = ShipmentDriverInvitation::where('driver_id', $driverId)
            ->where('status', 'accepted')
            ->whereHas('shipment', function ($q) {
                $q->whereIn('status', ['assigned', 'picked_up', 'in_transit']);
            })
            ->count();

        $directShipmentTripsCount = Shipment::where('driver_id', $driverId)
            ->whereIn('status', ['assigned', 'picked_up', 'in_transit'])
            ->count();

        $activeTripsCount = max($acceptedScheduledTripsCount, $directScheduledTripsCount)
            + max($acceptedShipmentTripsCount, $directShipmentTripsCount);

        // 4. Count "Completed Trips" (includes scheduled trips, orders, and delivered shipments)
        $completedTripsList = $this->getCompletedTripsForDriver($driverId);
        $completedTripsCount = count($completedTripsList);
        $realKmDriven = 0;
        foreach ($completedTripsList as $cTrip) {
            $realKmDriven += (int) ($cTrip['distance_km'] ?? 0);
        }

        // 5. Calculate "Earnings" (Earned strictly from completed trips and credited wallet balance)
        $walletEarnings = (float) WalletTransaction::where('user_id', $driverId)
            ->whereIn('type', ['trip_earnings'])
            ->sum('amount');

        $completedTripEarnings = (float) ScheduledTripDriverInvitation::where('driver_id', $driverId)
            ->where(function ($q) {
                $q->where('status', 'completed')
                  ->orWhere(function ($oq) {
                      $oq->whereHas('scheduledTripOrder', function ($orderQ) {
                          $orderQ->where('status', 'delivered');
                      })->where('status', '!=', 'rejected');
                  });
            })
            ->where(function ($q) {
                // Strictly exclude ongoing trips that are not delivered yet
                $q->whereDoesntHave('scheduledTripOrder', function ($oq) {
                    $oq->whereNotIn('status', ['delivered', 'completed']);
                });
            })
            ->sum('offered_price');

        $driverCredit = $driver ? (float) ($driver->credit ?? 0.0) : 0.0;

        $totalEarnings = max($walletEarnings, $completedTripEarnings, $driverCredit);

        // 6. Fetch Active Trip Details (if any active trip exists)
        $activeTripData = null;
        $activeInvitation = ScheduledTripDriverInvitation::with([
            'scheduledTrip.route.originCountry',
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCountry',
            'scheduledTrip.route.destinationCity',
            'scheduledTrip.truckType',
            'scheduledTrip.truckSubType',
            'scheduledTripOrder.pickupCity',
            'scheduledTripOrder.dropoffCity',
            'scheduledTripOrder.truckType',
            'scheduledTripOrder.shipmentType',
            'driver',
            'driverTruck',
        ])
            ->where(function ($oq) use ($driverId, $fleetScopeIds, $accountMeta) {
                $oq->whereIn('driver_id', $fleetScopeIds);
                if ($accountMeta['is_transport_company'] && Schema::hasColumn('scheduled_trip_driver_invitations', 'transport_company_id')) {
                    $oq->orWhere('transport_company_id', $driverId);
                }
            })
            ->where('status', 'accepted')
            ->where(function ($q) {
                $q->whereNull('driver_stage')
                  ->orWhere('driver_stage', '!=', 'delivered');
            })
            ->whereHas('scheduledTrip', function ($sq) {
                $sq->whereNotIn('status', ['completed', 'cancelled', 'canceled']);
            })
            ->where(function ($q) {
                $q->whereNull('scheduled_trip_order_id')
                  ->orWhereHas('scheduledTripOrder', function ($oq) {
                      $oq->whereNotIn('status', ['canceled', 'cancelled']);
                  });
            })
            ->latest()
            ->first();

        if ($activeInvitation && $activeInvitation->scheduledTrip) {
            $trip = $activeInvitation->scheduledTrip;
            $order = $activeInvitation->scheduledTripOrder;

            $originName = 'Kuwait City';
            $originNameAr = 'مدينة الكويت';
            $originNameUr = 'کویت سٹی';
            $destName = 'Dammam';
            $destNameAr = 'الدمام';
            $destNameUr = 'دمام';
            if ($order && $order->pickupCity) {
                $originName = $order->pickupCity->name_en ?: $order->pickupCity->name_ar;
                $originNameAr = $order->pickupCity->name_ar ?: $originName;
                $originNameUr = $order->pickupCity->name_ur ?: $originName;
            } elseif ($trip->route && $trip->route->originCity) {
                $originName = $trip->route->originCity->name_en;
                $originNameAr = $trip->route->originCity->name_ar ?: $originName;
                $originNameUr = $trip->route->originCity->name_ur ?: $originName;
            }
            if ($order && $order->dropoffCity) {
                $destName = $order->dropoffCity->name_en ?: $order->dropoffCity->name_ar;
                $destNameAr = $order->dropoffCity->name_ar ?: $destName;
                $destNameUr = $order->dropoffCity->name_ur ?: $destName;
            } elseif ($trip->route && $trip->route->destinationCity) {
                $destName = $trip->route->destinationCity->name_en;
                $destNameAr = $trip->route->destinationCity->name_ar ?: $destName;
                $destNameUr = $trip->route->destinationCity->name_ur ?: $destName;
            }

            $truckModel = ($order && $order->truckType) ? $order->truckType : $trip->truckType;
            $truckName = $truckModel ? $truckModel->name_en : 'Flatbed';
            $truckNameAr = $truckModel ? ($truckModel->name_ar ?: $truckName) : 'سطحة';
            $truckNameUr = $truckModel ? ($truckModel->name_ur ?: $truckName) : 'فلیٹ بیڈ';

            $cargoModel = ($order && $order->shipmentType) ? $order->shipmentType : null;
            $cargoName = $cargoModel
                ? $cargoModel->name_en
                : ($order && $order->shipment_name ? $order->shipment_name : 'General cargo');
            $cargoNameAr = $cargoModel
                ? ($cargoModel->name_ar ?: $cargoName)
                : ($order && $order->shipment_name ? $order->shipment_name : 'بضائع عامة');
            $cargoNameUr = $cargoModel
                ? ($cargoModel->name_ur ?: $cargoName)
                : ($order && $order->shipment_name ? $order->shipment_name : 'عام سامان');

            $cargoType = $cargoName;
            $cargoTypeAr = $cargoNameAr;
            $cargoTypeUr = $cargoNameUr;
            $pricing = $this->resolveDriverTripPricing($trip, $order, $activeInvitation);
            $fleet = $this->getOrderFleetStats($order, $trip);
            $tripVal = 'KD ' . number_format($pricing['driver_price'], 0);
            $driverStage = $activeInvitation->driver_stage ?: ($order ? $order->status : $trip->status);
            $remainingStages = $this->resolveRemainingStagesCount($driverStage);
            $pickupAtIso = $this->resolvePickupIsoTimestamp($order, $trip);

            $loadingDateStr = '';
            if ($order && $order->loading_date) {
                $loadingDateStr = date('d M Y', strtotime($order->loading_date)) . ($order->loading_time ? ', ' . substr($order->loading_time, 0, 5) : '');
            } elseif ($trip->trip_date) {
                $loadingDateStr = date('d M Y', strtotime($trip->trip_date)) . ($trip->trip_time ? ', ' . substr($trip->trip_time, 0, 5) : '');
            }

            $activeTripData = [
                'id'                  => 'TRP-' . $trip->id,
                'origin'              => $originName,
                'origin_ar'           => $originNameAr,
                'origin_ur'           => $originNameUr,
                'destination'         => $destName,
                'destination_ar'      => $destNameAr,
                'destination_ur'      => $destNameUr,
                'status'              => ucfirst(str_replace('_', ' ', $driverStage ?: 'In progress')),
                'driver_stage'        => $driverStage ?: 'confirmed',
                'loading_date'        => $loadingDateStr,
                'pickup_at'           => $pickupAtIso,
                'truck_type'          => $truckName,
                'truck_type_ar'       => $truckNameAr,
                'truck_type_ur'       => $truckNameUr,
                'cargo_type'          => $cargoType,
                'cargo_type_ar'       => $cargoTypeAr,
                'cargo_type_ur'       => $cargoTypeUr,
                'trip_value'          => $tripVal,
                'stops_remaining'     => $remainingStages . ' left',
                'remaining_stages'    => $remainingStages,
                'completed_stages'    => max(0, 6 - $remainingStages),
                'total_stages'        => 6,
                'fleet_required'      => $fleet['required'],
                'fleet_accepted'      => $fleet['accepted'],
                'fleet_remaining'     => $fleet['remaining'],
                'fleet_ready'         => $fleet['fleet_ready'],
                'driver_payment_type' => $pricing['payment_type'],
                'driver_payout_label' => $pricing['payout_label'],
                'upfront_paid'        => !empty($activeInvitation->upfront_paid_at),
                'final_paid'          => !empty($activeInvitation->final_paid_at),
            ];
        }

        // Driver initials helper
        $name = $driver ? trim(($driver->fname ?? '') . ' ' . ($driver->lname ?? '')) : 'Driver';
        $parts = array_filter(preg_split('/\s+/', $name));
        $initials = 'DR';
        if (count($parts) >= 2) {
            $first = mb_substr(reset($parts), 0, 1);
            $last = mb_substr(end($parts), 0, 1);
            $initials = mb_strtoupper($first . $last);
        } elseif (count($parts) === 1) {
            $single = reset($parts);
            $initials = mb_strtoupper(mb_substr($single, 0, 2));
        }

        $driverProfile = $driver ? $driver->driverProfile : null;
        if (!$driverProfile && $driver) {
            $driverProfile = \App\Models\DriverProfile::where('user_id', $driver->id)->first();
        }
        $primaryTruck = DriverTruck::with('truckType')
            ->where('driver_id', $driverId)
            ->where('is_default', 1)
            ->first()
            ?: DriverTruck::with('truckType')->where('driver_id', $driverId)->latest()->first();

        $resolvedTruckTypeModel = ($primaryTruck && $primaryTruck->truckType)
            ? $primaryTruck->truckType
            : ($driverProfile && $driverProfile->truckType ? $driverProfile->truckType : null);

        $truckTypeName = 'Tanker';
        $truckTypeNameAr = 'صهريج';
        $truckTypeNameUr = 'ٹینکر';
        if ($resolvedTruckTypeModel) {
            $truckTypeName = $resolvedTruckTypeModel->name_en ?: $resolvedTruckTypeModel->name_ar;
            $truckTypeNameAr = $resolvedTruckTypeModel->name_ar ?: $truckTypeName;
            $truckTypeNameUr = $resolvedTruckTypeModel->name_ur ?: $truckTypeName;
        }
        $plateNum = ($primaryTruck && !empty($primaryTruck->plate_number))
            ? $primaryTruck->plate_number
            : ($driverProfile && $driverProfile->plate_number ? $driverProfile->plate_number : '1234');
        $ratingVal = $driverProfile && $driverProfile->rating ? (float)$driverProfile->rating : 5.0;
        $registrationDateStr = $driver && $driver->created_at ? $driver->created_at->format('d M Y') : '03 Nov 2026';
        $driverPhotoUrl = $this->resolveDriverPhotoUrl($driver);

        return response()->json([
            'status'  => true,
            'message' => 'Driver home statistics retrieved successfully',
            'data'    => [
                'driver_id'             => $driver ? ($driver->client_code ?: 'DR-' . $driver->id) : 'DR-95818',
                'driver_name'           => $name,
                'driver_initials'       => $initials,
                'photo'                 => $driverPhotoUrl,
                'photo_url'             => $driverPhotoUrl,
                'driver_email'          => $driver ? ($driver->email ?: 'mahmoudessapsffff@gmail.com') : 'mahmoudessapsffff@gmail.com',
                'driver_phone'          => $driver ? ($driver->phone ? '+965 ' . $driver->phone : '+965 94959092') : '+965 94959092',
                'rating'                => $ratingVal,
                'trips_done'            => (int) $completedTripsCount,
                'km_driven'             => (string) ($realKmDriven > 0 ? $realKmDriven : 0),
                'registration_date'     => $registrationDateStr,
                'with_salasil'          => $registrationDateStr,
                'truck_type'            => $truckTypeName,
                'truck_type_ar'         => $truckTypeNameAr,
                'truck_type_ur'         => $truckTypeNameUr,
                'plate_number'          => $plateNum,
                'trip_requests_count'   => (int) $tripRequestsCount,
                'active_trips_count'    => (int) $activeTripsCount,
                'completed_trips_count' => (int) $completedTripsCount,
                'earnings'              => (float) $totalEarnings,
                'earnings_formatted'    => number_format($totalEarnings, 0, '.', '') . ' KD',
                'active_trip'           => $activeTripData,
                'has_active_trip_lock'  => !$accountMeta['is_transport_company'] && ((int) $activeTripsCount > 0),
                'driver_account_type'   => $accountMeta['driver_account_type'],
                'is_transport_company'  => $accountMeta['is_transport_company'],
                'is_company_driver'     => $accountMeta['is_company_driver'],
                'parent_company_id'     => $accountMeta['parent_company_id'],
                'parent_company_name'   => $accountMeta['parent_company_name'],
                'parent_company_code'   => $accountMeta['parent_company_code'],
                'parent_company_phone'  => $accountMeta['parent_company_phone'],
                'transport_company_name'=> $accountMeta['transport_company_name'],
                'commercial_register'   => $accountMeta['commercial_register'],
                'can_withdraw_earnings' => $accountMeta['can_withdraw_earnings'],
                'fleet_drivers_count'   => $accountMeta['fleet_drivers_count'],
                'fleet_trucks_count'    => $accountMeta['fleet_trucks_count'],
            ]
        ], 200);
    }

    /**
     * Format weight strictly in Tons (never Kg). If a legacy value looks like Kg (>= 500),
     * automatically convert it to Tons by dividing by 1000.
     */
    private function formatWeightTons(?float $orderWeight, ?float $tripWeightTon, float $fallbackTon = 20.0, bool $prefixUpTo = false): string
    {
        $useUpTo = false;
        if ($orderWeight !== null && $orderWeight > 0) {
            $tons = $orderWeight >= 500 ? ($orderWeight / 1000.0) : $orderWeight;
        } elseif ($tripWeightTon !== null && $tripWeightTon > 0) {
            $tons = $tripWeightTon >= 500 ? ($tripWeightTon / 1000.0) : $tripWeightTon;
            $useUpTo = $prefixUpTo;
        } else {
            $tons = $fallbackTon;
            $useUpTo = $prefixUpTo;
        }
        $formatted = (fmod($tons, 1.0) == 0.0)
            ? number_format($tons, 0)
            : rtrim(rtrim(number_format($tons, 2), '0'), '.');
        $unit = ((float) $tons === 1.0) ? 'Ton' : 'Tons';
        return ($useUpTo ? 'Up to ' : '') . $formatted . ' ' . $unit;
    }

    /**
     * Resolve full public URL for a driver's profile photo (handles filename, relative path, or full URL).
     */
    private function resolveDriverPhotoUrl(?User $driver): ?string
    {
        if (!$driver || empty($driver->photo)) {
            return null;
        }
        $raw = trim((string) $driver->photo);
        if ($raw === '') {
            return null;
        }
        if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
            return $raw;
        }
        $clean = ltrim($raw, '/');
        if (str_starts_with($clean, 'upload/') || str_starts_with($clean, 'storage/')) {
            return url($clean);
        }
        return url('upload/user_images/' . $clean);
    }

    /**
     * Resolve the driver's truck type and sub-type IDs (default truck first, then profile fallback).
     */
    private function resolveDriverTruckFilters(int $driverId): array
    {
        $truck = DriverTruck::where('driver_id', $driverId)->where('is_default', 1)->first()
            ?: DriverTruck::where('driver_id', $driverId)->latest()->first();
        $driverProfile = DriverProfile::where('user_id', $driverId)->first();

        $driverTruckTypeId = $truck ? $truck->truck_type_id : ($driverProfile ? $driverProfile->truck_type_id : null);
        $driverTruckSubTypeId = $truck ? $truck->truck_sub_type_id : null;

        return [$driverTruckTypeId, $driverTruckSubTypeId];
    }

    private function extractActiveOrderExternalDrivers(?ScheduledTripOrder $order): array
    {
        if (!$order) {
            return [];
        }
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
     * Compute required/accepted/remaining truck slots and fleet movement readiness.
     */
    private function getOrderFleetStats(?ScheduledTripOrder $order, ?ScheduledTrip $trip = null): array
    {
        if ($order) {
            $required = max(1, (int) ($order->number_of_trucks ?: $order->booked_capacity ?: 1));
            $accepted = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                ->whereIn('status', ['accepted', 'completed'])
                ->count();
            $completed = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                ->where('status', 'completed')
                ->count();
            $extDrivers = $this->extractActiveOrderExternalDrivers($order);
            $extCompleted = count(array_filter($extDrivers, function ($item) {
                return strtolower((string) ($item['status'] ?? '')) === 'completed'
                    || strtolower((string) ($item['stage'] ?? '')) === 'delivered';
            }));
            $accepted += count($extDrivers);
            $completed += $extCompleted;
            $orderStatusLower = strtolower(trim((string) ($order->status ?? '')));
            $orderAllowsLegacyDriver = !in_array($orderStatusLower, ['new', 'pending', 'canceled', 'cancelled'], true);
            if ($accepted === 0 && $order->driver_id && $orderAllowsLegacyDriver) {
                $accepted = 1;
                if ($orderStatusLower === 'delivered') {
                    $completed = 1;
                }
            }
        } elseif ($trip) {
            $required = max(1, (int) ($trip->number_of_trucks ?: 1));
            $accepted = ScheduledTripDriverInvitation::where('scheduled_trip_id', $trip->id)
                ->whereNull('scheduled_trip_order_id')
                ->whereIn('status', ['accepted', 'completed'])
                ->count();
            $completed = ScheduledTripDriverInvitation::where('scheduled_trip_id', $trip->id)
                ->whereNull('scheduled_trip_order_id')
                ->where('status', 'completed')
                ->count();
            if ($accepted === 0 && $trip->driver_id) {
                $accepted = 1;
            }
        } else {
            $required = 1;
            $accepted = 0;
            $completed = 0;
        }

        $remaining = max(0, $required - $accepted);
        $override = $trip ? (bool) $trip->fleet_override : false;
        $fleetReady = ($accepted >= $required) || ($accepted > 0 && $override);

        return [
            'required'       => $required,
            'accepted'       => $accepted,
            'completed'      => $completed,
            'remaining'      => $remaining,
            'fleet_ready'    => $fleetReady,
            'fleet_override' => $override,
        ];
    }

    /**
     * Resolve separate driver payout & payment schedule (100% after vs 50%/50% split).
     */
    private function resolveDriverTripPricing(?ScheduledTrip $trip, ?ScheduledTripOrder $order = null, ?ScheduledTripDriverInvitation $inv = null): array
    {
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

        $payoutLabel = $paymentType === 'split_50_50'
            ? '50% upon loading + 50% upon delivery'
            : '100% upon delivery completion';

        return [
            'driver_price' => $driverPrice,
            'payment_type' => $paymentType,
            'payout_label' => $payoutLabel,
        ];
    }

    /**
     * Atomically & idempotently credit a driver's wallet for an invitation phase ('upfront' or 'final').
     */
    private function creditDriverInvitationPayout(
        int $driverId,
        ?ScheduledTripDriverInvitation $inv,
        ?ScheduledTrip $trip,
        ?ScheduledTripOrder $order,
        string $phase
    ): float {
        $pricing = $this->resolveDriverTripPricing($trip, $order, $inv);
        $totalPayout = (float) $pricing['driver_price'];
        $paymentType = $pricing['payment_type'];

        if ($totalPayout <= 0 || $driverId <= 0) {
            return 0.0;
        }

        if ($paymentType !== 'split_50_50' && $phase === 'upfront') {
            return 0.0;
        }

        return (float) DB::transaction(function () use ($driverId, $inv, $trip, $order, $phase, $totalPayout, $paymentType) {
            $lockedInv = $inv ? ScheduledTripDriverInvitation::where('id', $inv->id)->lockForUpdate()->first() : null;
            $executingDriver = User::where('id', $driverId)->first();
            $beneficiaryId = \App\Services\TransportCompanyService::resolvePayoutBeneficiaryUserId($driverId, $lockedInv);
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

            $upfrontHalf = round($totalPayout * 0.5, 2);
            $refText = $order ? ('order #' . $order->order_number) : ('scheduled trip #' . ($trip ? $trip->id : '0'));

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
                $creditAmount = round(max(0.0, $totalPayout - $alreadyPaidTotal), 2);

                if ($creditAmount <= 0.009) {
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

            $newBal = round((float) ($driver->credit ?? 0.0) + $creditAmount, 2);
            $driver->credit = $newBal;
            $driver->save();

            if ($driver->driverProfile) {
                $driver->driverProfile->wallet_balance = $newBal;
                $driver->driverProfile->save();
            }

            WalletTransaction::create([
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

            return $creditAmount;
        });
    }

    /**
     * Compute aggregate ScheduledTripOrder status across all assigned fleet trucks.
     */
    private function syncMultiTruckOrderStatus(?ScheduledTripOrder $order, ?ScheduledTrip $trip = null): void
    {
        if (!$order) {
            return;
        }

        $required = max(1, (int) ($order->number_of_trucks ?: $order->booked_capacity ?: 1));
        $invs = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
            ->whereIn('status', ['accepted', 'completed'])
            ->get();
        $extDrivers = $this->extractActiveOrderExternalDrivers($order);

        if ($invs->isEmpty() && empty($extDrivers)) {
            return;
        }

        $stages = $invs->map(function ($i) use ($order) {
            return $i->driver_stage ?: ($i->status === 'completed' ? 'delivered' : ($order->status ?: 'confirmed'));
        })->values();

        $extCompletedCount = count(array_filter($extDrivers, function ($item) {
            return strtolower((string) ($item['status'] ?? '')) === 'completed'
                || strtolower((string) ($item['stage'] ?? '')) === 'delivered';
        }));
        $completedCount = $invs->filter(fn($i) => $i->status === 'completed' || $i->driver_stage === 'delivered')->count()
            + $extCompletedCount;

        if ($completedCount >= $required) {
            $order->status = 'delivered';
            $order->save();

            if ($trip) {
                $isUnlimitedTrip = ((int) ($trip->number_of_trucks ?? 0) <= 0
                    || (int) ($trip->total_capacity ?? 0) <= 0
                    || (int) ($trip->total_capacity ?? 0) >= 999);
                if (!$isUnlimitedTrip) {
                    $pendingOrders = $trip->orders()
                        ->whereNotIn('status', ['delivered', 'completed', 'canceled'])
                        ->count();
                    if ($pendingOrders === 0 && (int) $trip->available_capacity <= 0) {
                        $trip->status = 'completed';
                        $trip->save();
                    }
                }
            }
            return;
        }

        if ($stages->contains('in_transit') || $stages->contains('arrived_dropoff') || $completedCount > 0) {
            $order->status = 'in_transit';
        } elseif ($stages->contains('loaded')) {
            $order->status = 'loaded';
        } elseif ($stages->contains('arrived_pickup')) {
            $order->status = 'arrived_pickup';
        } else {
            $order->status = 'confirmed';
        }
        $order->save();

        if ($trip && $order->status === 'in_transit' && !in_array($trip->status, ['completed', 'canceled'])) {
            $isUnlimitedTrip = ((int) ($trip->number_of_trucks ?? 0) <= 0
                || (int) ($trip->total_capacity ?? 0) <= 0
                || (int) ($trip->total_capacity ?? 0) >= 999);
            if (!$isUnlimitedTrip) {
                $trip->status = 'in_transit';
                $trip->save();
            }
        }
    }

    /**
     * Resolve the driver's current physical country filter from request query/body params.
     */
    private function resolveDriverCountryFilter(Request $request): array
    {
        $overrideCode = strtoupper(trim((string) $request->input('filter_country_code', '')));
        $filterCityId = $request->filled('filter_city_id') && is_numeric($request->input('filter_city_id'))
            ? (int) $request->input('filter_city_id')
            : null;
        $filterCityName = trim((string) $request->input('filter_city', ''));

        if ($overrideCode === 'ALL_GCC' || $overrideCode === 'GCC' || $overrideCode === 'ALL') {
            return [
                'has_filter'   => true,
                'is_all_gcc'   => true,
                'country_id'   => null,
                'country_code' => 'ALL_GCC',
                'country_name' => 'All GCC Countries',
                'raw_name'     => 'ALL_GCC',
                'city_id'      => $filterCityId,
                'city_name'    => $filterCityName,
            ];
        }

        $rawCode = $overrideCode !== ''
            ? $overrideCode
            : strtoupper(trim((string) $request->input('current_country_code', '')));
        $rawName = $overrideCode !== ''
            ? ''
            : trim((string) $request->input('current_country', ''));

        if ($rawCode === '' && $rawName === '') {
            return [
                'has_filter'   => false,
                'is_all_gcc'   => false,
                'country_id'   => null,
                'country_code' => '',
                'country_name' => '',
                'raw_name'     => '',
                'city_id'      => $filterCityId,
                'city_name'    => $filterCityName,
            ];
        }

        $countries = Country::all();
        $matched = null;

        if ($rawCode !== '') {
            $matched = $countries->first(
                fn($c) => strtoupper(trim((string) $c->code)) === $rawCode
            );
        }

        if (!$matched && $rawName !== '') {
            $normalizedRaw = $this->normalizeCountryToken($rawName);
            $matched = $countries->first(function ($c) use ($normalizedRaw) {
                $en = $this->normalizeCountryToken((string) $c->name_en);
                $ar = $this->normalizeCountryToken((string) $c->name_ar);
                if ($normalizedRaw !== '' && ($en === $normalizedRaw || $ar === $normalizedRaw)) {
                    return true;
                }
                return $this->countryAliasesMatch($c, $normalizedRaw, '');
            });
        }

        if (!$matched && $rawCode !== '') {
            $matched = $countries->first(
                fn($c) => $this->countryAliasesMatch($c, '', $rawCode)
            );
        }

        return [
            'has_filter'   => true,
            'is_all_gcc'   => false,
            'country_id'   => $matched ? (int) $matched->id : null,
            'country_code' => $matched ? strtoupper(trim((string) $matched->code)) : $rawCode,
            'country_name' => $matched ? trim((string) $matched->name_en) : $rawName,
            'raw_name'     => $rawName,
            'city_id'      => $filterCityId,
            'city_name'    => $filterCityName,
        ];
    }

    private function normalizeCountryToken(string $value): string
    {
        $clean = mb_strtolower(trim($value), 'UTF-8');
        $clean = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $clean);
        return trim((string) preg_replace('/\s+/', ' ', (string) $clean));
    }

    private function countryAliasesMatch(?Country $country, string $normalizedName, string $isoCode): bool
    {
        if (!$country) {
            return false;
        }

        $dbCode = strtoupper(trim((string) $country->code));
        if ($isoCode !== '' && $dbCode !== '' && $dbCode === $isoCode) {
            return true;
        }

        $aliasMap = [
            'KW' => ['kuwait', 'state of kuwait', 'الكويت', 'دولة الكويت', 'کویت', 'kw'],
            'SA' => ['saudi arabia', 'kingdom of saudi arabia', 'ksa', 'saudi', 'السعودية', 'السعوديه', 'المملكة العربية السعودية', 'المملكه العربيه السعوديه', 'سعودی عرب', 'sa'],
            'AE' => ['uae', 'united arab emirates', 'u a e', 'emirates', 'الامارات', 'الإمارات', 'الامارات العربية المتحدة', 'الإمارات العربية المتحدة', 'متحدہ عرب امارات', 'ae'],
            'QA' => ['qatar', 'state of qatar', 'قطر', 'دولة قطر', 'qa'],
            'BH' => ['bahrain', 'kingdom of bahrain', 'البحرين', 'مملكة البحرين', 'بحرین', 'bh'],
            'OM' => ['oman', 'sultanate of oman', 'عمان', 'عُمان', 'سلطنة عمان', 'om'],
            'EG' => ['egypt', 'arab republic of egypt', 'مصر', 'جمهورية مصر العربية', 'eg'],
            'JO' => ['jordan', 'hashemite kingdom of jordan', 'الاردن', 'الأردن', 'المملكة الأردنية الهاشمية', 'اردن', 'jo'],
        ];

        $en = $this->normalizeCountryToken((string) $country->name_en);
        $ar = $this->normalizeCountryToken((string) $country->name_ar);

        foreach ($aliasMap as $code => $aliases) {
            $dbBelongs = ($dbCode === $code) || in_array($en, $aliases, true) || in_array($ar, $aliases, true);
            if (!$dbBelongs) {
                continue;
            }
            if ($isoCode !== '' && $isoCode === $code) {
                return true;
            }
            if ($normalizedName !== '' && in_array($normalizedName, $aliases, true)) {
                return true;
            }
        }

        if ($normalizedName !== '') {
            if (($en !== '' && $en === $normalizedName) || ($ar !== '' && $ar === $normalizedName)) {
                return true;
            }
        }

        return false;
    }

    private function resolveOrderOriginCountry(ScheduledTripOrder $order): array
    {
        $country = $order->pickupCountry
            ?: ($order->pickupCity ? $order->pickupCity->country : null)
            ?: ($order->scheduledTrip && $order->scheduledTrip->route ? $order->scheduledTrip->route->originCountry : null)
            ?: ($order->scheduledTrip && $order->scheduledTrip->route && $order->scheduledTrip->route->originCity
                ? $order->scheduledTrip->route->originCity->country
                : null);

        $countryId = $order->pickup_country_id
            ?: ($order->pickupCity ? $order->pickupCity->country_id : null)
            ?: ($order->scheduledTrip && $order->scheduledTrip->route ? $order->scheduledTrip->route->origin_country_id : null)
            ?: ($order->scheduledTrip && $order->scheduledTrip->route && $order->scheduledTrip->route->originCity
                ? $order->scheduledTrip->route->originCity->country_id
                : null);

        return [$countryId ? (int) $countryId : null, $country];
    }

    private function resolveTripOriginCountry(ScheduledTrip $trip): array
    {
        $route = $trip->route;
        $country = $route
            ? ($route->originCountry ?: ($route->originCity ? $route->originCity->country : null))
            : null;
        $countryId = $route
            ? ($route->origin_country_id ?: ($route->originCity ? $route->originCity->country_id : null))
            : null;

        return [$countryId ? (int) $countryId : null, $country];
    }

    private function resolveShipmentOriginCountry(Shipment $shipment): array
    {
        $country = $shipment->pickupCountry
            ?: ($shipment->pickupCity ? $shipment->pickupCity->country : null);
        $countryId = $shipment->pickup_country_id
            ?: ($shipment->pickupCity ? $shipment->pickupCity->country_id : null);

        return [$countryId ? (int) $countryId : null, $country];
    }

    private function matchesOriginCountry(?int $originCountryId, ?Country $originCountry, array $countryFilter): bool
    {
        if (empty($countryFilter['has_filter'])) {
            // Require a verified driver GPS country before exposing trip requests.
            return false;
        }

        if (!empty($countryFilter['is_all_gcc'])) {
            if ($originCountry) {
                $code = strtoupper(trim((string) $originCountry->code));
                if (in_array($code, ['KW', 'SA', 'AE', 'QA', 'BH', 'OM'], true)) {
                    return true;
                }
                foreach (['KW', 'SA', 'AE', 'QA', 'BH', 'OM'] as $gccIso) {
                    if ($this->countryAliasesMatch($originCountry, '', $gccIso)) {
                        return true;
                    }
                }
            }
            return $originCountryId !== null;
        }

        if (!empty($countryFilter['country_id'])) {
            if ($originCountryId !== null && (int) $originCountryId === (int) $countryFilter['country_id']) {
                return true;
            }
            if ($originCountry) {
                $targetCode = strtoupper(trim((string) ($countryFilter['country_code'] ?? '')));
                $targetName = $this->normalizeCountryToken((string) ($countryFilter['country_name'] ?? ''));
                if ($this->countryAliasesMatch($originCountry, $targetName, $targetCode)) {
                    return true;
                }
            }
            return false;
        }

        // Driver is in a country that has no matching row in DB `countries` (e.g. Egypt while DB only lists GCC).
        if ($originCountry) {
            $rawName = $this->normalizeCountryToken((string) ($countryFilter['raw_name'] ?? $countryFilter['country_name'] ?? ''));
            $isoCode = strtoupper(trim((string) ($countryFilter['country_code'] ?? '')));
            return $this->countryAliasesMatch($originCountry, $rawName, $isoCode);
        }

        return false;
    }

    /**
     * Resolve persisted driver app settings with safe defaults (never breaks newly registered drivers).
     */
    private function resolveDriverAppSettings(int $driverId): array
    {
        $defaults = [
            'available_for_trips'              => true,
            'auto_accept_matching_trips'       => false,
            'new_trip_requests_notification'   => true,
            'trip_status_updates_notification' => true,
            'payments_payouts_notification'    => true,
            'offers_promotions_notification'   => true,
            'share_live_location'              => true,
        ];

        $profile = DriverProfile::where('user_id', $driverId)->first();
        if (!$profile) {
            return $defaults;
        }

        $saved = [];
        if (Schema::hasColumn('driver_profiles', 'app_settings')) {
            $raw = $profile->app_settings;
            if (is_array($raw)) {
                $saved = $raw;
            } elseif (is_string($raw) && trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $saved = $decoded;
                }
            }
        }

        $merged = $defaults;
        foreach ($defaults as $key => $defaultVal) {
            if (array_key_exists($key, $saved)) {
                $merged[$key] = filter_var($saved[$key], FILTER_VALIDATE_BOOLEAN);
            }
        }

        return $merged;
    }

    /**
     * GET /api/driver/settings — Return driver app settings.
     */
    public function getDriverSettings(Request $request)
    {
        $driverId = $this->resolveRequestDriverId($request, false);
        if (!$driverId) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated driver'], 401);
        }

        $settings = $this->resolveDriverAppSettings($driverId);
        $profile = DriverProfile::where('user_id', $driverId)->first();

        return response()->json([
            'status'  => true,
            'message' => 'Driver settings retrieved successfully',
            'data'    => array_merge($settings, [
                'availability_status' => $profile ? ($profile->availability_status ?? 'available') : 'available',
            ]),
        ], 200);
    }

    /**
     * POST /api/driver/settings — Persist driver app settings & sync availability_status.
     */
    public function updateDriverSettings(Request $request)
    {
        $driverId = $this->resolveRequestDriverId($request, false);
        if (!$driverId) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated driver'], 401);
        }

        $user = User::find($driverId);
        if (!$user) {
            return response()->json(['status' => false, 'message' => 'Driver not found'], 404);
        }

        $profile = DriverProfile::firstOrCreate(['user_id' => $driverId]);
        $current = $this->resolveDriverAppSettings($driverId);

        $keys = [
            'available_for_trips',
            'auto_accept_matching_trips',
            'new_trip_requests_notification',
            'trip_status_updates_notification',
            'payments_payouts_notification',
            'offers_promotions_notification',
            'share_live_location',
        ];

        foreach ($keys as $key) {
            if ($request->has($key)) {
                $current[$key] = filter_var($request->input($key), FILTER_VALIDATE_BOOLEAN);
            }
        }

        // Sync availability_status column in driver_profiles
        if ($request->has('available_for_trips')) {
            $profile->availability_status = $current['available_for_trips'] ? 'available' : 'offline';
        }

        if (Schema::hasColumn('driver_profiles', 'app_settings')) {
            $profile->app_settings = $current;
        }
        $profile->save();

        return response()->json([
            'status'  => true,
            'message' => 'Driver settings updated successfully',
            'data'    => array_merge($current, [
                'availability_status' => $profile->availability_status ?? 'available',
            ]),
        ], 200);
    }

    private function matchesOriginCity(?int $originCityId, $originCity, array $countryFilter): bool
    {
        $targetCityId = $countryFilter['city_id'] ?? null;
        $targetCityName = trim((string) ($countryFilter['city_name'] ?? ''));

        if (!$targetCityId && $targetCityName === '') {
            return true; // All regions / cities inside the selected country
        }

        if ($targetCityId && $originCityId !== null && (int) $originCityId === (int) $targetCityId) {
            return true;
        }

        if ($targetCityName !== '' && $originCity) {
            $normTarget = $this->normalizeCountryToken($targetCityName);
            $en = $this->normalizeCountryToken((string) ($originCity->name_en ?? ''));
            $ar = $this->normalizeCountryToken((string) ($originCity->name_ar ?? ''));
            $ur = $this->normalizeCountryToken((string) ($originCity->name_ur ?? ''));
            if ($normTarget !== '' && ($normTarget === $en || $normTarget === $ar || $normTarget === $ur)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Fetch matching pending invitations, new uninvited orders, and open scheduled trips for a driver.
     */
    private function getDriverRequestBuckets(int $driverId, array $countryFilter = []): array
    {
        \App\Services\TransportCompanyService::ensureSchema();
        $driverSettings = $this->resolveDriverAppSettings($driverId);
        $isAvailableForBroadcast = !empty($driverSettings['available_for_trips']);

        if (!$isAvailableForBroadcast) {
            $directOnlyInvs = ScheduledTripDriverInvitation::with([
                'scheduledTripOrder.customer.companyProfile',
                'scheduledTripOrder.pickupCountry',
                'scheduledTripOrder.pickupCity.country',
                'scheduledTripOrder.dropoffCountry',
                'scheduledTripOrder.dropoffCity',
                'scheduledTripOrder.truckType',
                'scheduledTripOrder.truckSubType',
                'scheduledTripOrder.shipmentType',
                'scheduledTripOrder.shipmentNature',
                'scheduledTrip.route.originCountry',
                'scheduledTrip.route.originCity.country',
                'scheduledTrip.route.destinationCountry',
                'scheduledTrip.route.destinationCity',
                'scheduledTrip.truckType',
                'scheduledTrip.truckSubType',
                'scheduledTrip.shipmentType',
                'scheduledTrip.shipmentNature',
            ])
                ->where('driver_id', $driverId)
                ->where('status', 'pending')
                ->when(Schema::hasColumn('scheduled_trip_driver_invitations', 'invited_by'), function ($q) {
                    $q->where('invited_by', 'customer');
                })
                ->latest()
                ->get()
                ->filter(function ($inv) use ($driverId) {
                    $ord = $inv->scheduledTripOrder;
                    if ($ord && in_array(strtolower((string) $ord->status), ['delivered', 'completed', 'canceled', 'cancelled'], true)) {
                        return false;
                    }
                    $explicitExp = ($ord && !empty($ord->offer_expires_at)) ? $ord->offer_expires_at : null;
                    $win = $this->resolveDriverOfferWindow($driverId, 'inv_' . $inv->id, $inv->created_at, true, $explicitExp);
                    return !$win['is_expired'];
                })
                ->values();

            return [
                'invitations'    => $directOnlyInvs,
                'matchingOrders' => collect(),
                'matchingTrips'  => collect(),
            ];
        }

        $driverUser = User::find($driverId);
        $accountMeta = \App\Services\TransportCompanyService::resolveDriverAccountMeta($driverUser);
        $isTransportCompany = (bool) $accountMeta['is_transport_company'];
        $isCompanyDriver = (bool) $accountMeta['is_company_driver'];

        [$driverTruckTypeId, $driverTruckSubTypeId] = $this->resolveDriverTruckFilters($driverId);
        $companyTruckTypeIds = $isTransportCompany
            ? \App\Services\TransportCompanyService::getCompanyFleetTruckTypeIds($driverId)
            : ($driverTruckTypeId ? [(int) $driverTruckTypeId] : []);
        if ($isTransportCompany && empty($companyTruckTypeIds) && $driverTruckTypeId) {
            $companyTruckTypeIds = [(int) $driverTruckTypeId];
        }

        $expiryCutoff = now()->subHours(self::REQUEST_ACCEPT_TTL_HOURS);
        $excludedTripIds = ScheduledTripDriverInvitation::where('driver_id', $driverId)
            ->whereNull('scheduled_trip_order_id')
            ->where(function ($q) use ($expiryCutoff) {
                $q->whereIn('status', ['rejected', 'accepted', 'canceled', 'completed'])
                  ->orWhere(function ($pq) use ($expiryCutoff) {
                      $pq->where('status', 'pending')
                         ->where('created_at', '<=', $expiryCutoff);
                  });
            })
            ->pluck('scheduled_trip_id')
            ->filter()
            ->toArray();

        $invitations = ScheduledTripDriverInvitation::with([
            'scheduledTripOrder.customer.companyProfile',
            'scheduledTripOrder.pickupCountry',
            'scheduledTripOrder.pickupCity.country',
            'scheduledTripOrder.dropoffCountry',
            'scheduledTripOrder.dropoffCity',
            'scheduledTripOrder.truckType',
            'scheduledTripOrder.truckSubType',
            'scheduledTripOrder.shipmentType',
            'scheduledTripOrder.shipmentNature',
            'scheduledTrip.route.originCountry',
            'scheduledTrip.route.originCity.country',
            'scheduledTrip.route.destinationCountry',
            'scheduledTrip.route.destinationCity',
            'scheduledTrip.truckType',
            'scheduledTrip.truckSubType',
            'scheduledTrip.shipmentType',
            'scheduledTrip.shipmentNature',
        ])
            ->where('driver_id', $driverId)
            ->where('status', 'pending')
            ->latest()
            ->get()
            ->filter(function ($inv) use ($driverId, $countryFilter, $driverTruckTypeId, $driverTruckSubTypeId, $isTransportCompany, $companyTruckTypeIds) {
                $ord = $inv->scheduledTripOrder;
                $trip = $inv->scheduledTrip;
                if (!$trip && !$ord) {
                    return false;
                }
                if ($ord && in_array(strtolower((string) $ord->status), ['delivered', 'completed', 'canceled', 'cancelled'], true)) {
                    return false;
                }

                $explicitExp = ($ord && !empty($ord->offer_expires_at)) ? $ord->offer_expires_at : null;
                $win = $this->resolveDriverOfferWindow($driverId, 'inv_' . $inv->id, $inv->created_at, true, $explicitExp);
                if ($win['is_expired']) {
                    return false;
                }

                // Direct customer invitation by driver code (DR-XXXXX) always reaches this invited driver
                if (($inv->invited_by ?? null) === 'customer') {
                    return true;
                }

                $itemTruckTypeId = $ord
                    ? ($ord->truck_type_id ?: ($trip ? $trip->truck_type_id : null))
                    : ($trip ? $trip->truck_type_id : null);
                if ($isTransportCompany) {
                    if (!empty($companyTruckTypeIds) && $itemTruckTypeId && !in_array((int) $itemTruckTypeId, $companyTruckTypeIds, true)) {
                        return false;
                    }
                } else {
                    if ($driverTruckTypeId && $itemTruckTypeId && (int) $itemTruckTypeId !== (int) $driverTruckTypeId) {
                        return false;
                    }
                    $itemTruckSubTypeId = $ord
                        ? ($ord->truck_sub_type_id ?: ($trip ? $trip->truck_sub_type_id : null))
                        : ($trip ? $trip->truck_sub_type_id : null);
                    if ($driverTruckSubTypeId && $itemTruckSubTypeId && (int) $itemTruckSubTypeId !== (int) $driverTruckSubTypeId) {
                        return false;
                    }
                }

                if ($ord) {
                    [$countryId, $country] = $this->resolveOrderOriginCountry($ord);
                    $origCity = $ord->pickupCity ?: ($trip && $trip->route ? $trip->route->originCity : null);
                } else {
                    [$countryId, $country] = $this->resolveTripOriginCountry($trip);
                    $origCity = ($trip && $trip->route) ? $trip->route->originCity : null;
                }

                if (!$this->matchesOriginCountry($countryId, $country, $countryFilter)) {
                    return false;
                }
                return $this->matchesOriginCity($origCity ? (int) $origCity->id : null, $origCity, $countryFilter);
            })
            ->values();

        if ($isCompanyDriver) {
            // Company-employed drivers execute trips dispatched to them by their company
            return [
                'invitations'    => $invitations,
                'matchingOrders' => collect(),
                'matchingTrips'  => collect(),
            ];
        }

        $seenOrderIds = $invitations->pluck('scheduled_trip_order_id')->filter()->values()->toArray();
        $seenTripIds = $invitations->whereNull('scheduled_trip_order_id')
            ->pluck('scheduled_trip_id')
            ->filter()
            ->values()
            ->toArray();

        // For individual drivers: exclude orders already handled.
        // For transport companies: exclude ONLY orders explicitly rejected by the company, so remaining slots on multi-truck orders stay bookable!
        $handledOrderIds = ScheduledTripDriverInvitation::whereNotNull('scheduled_trip_order_id')
            ->where('driver_id', $driverId)
            ->whereIn('status', $isTransportCompany ? ['pending', 'rejected'] : ['pending', 'accepted', 'rejected', 'completed'])
            ->pluck('scheduled_trip_order_id')
            ->unique()
            ->values()
            ->toArray();

        // Cutoff timestamps per trip if driver already completed a trip-level run
        $completedTripCutoffs = ScheduledTripDriverInvitation::where('driver_id', $driverId)
            ->whereNull('scheduled_trip_order_id')
            ->where('status', 'completed')
            ->whereNotNull('scheduled_trip_id')
            ->get()
            ->groupBy('scheduled_trip_id')
            ->map(fn($rows) => $rows->max('updated_at'));

        $matchingOrders = collect();
        $effectiveTypeIds = $isTransportCompany ? $companyTruckTypeIds : ($driverTruckTypeId ? [(int) $driverTruckTypeId] : []);
        if (!empty($effectiveTypeIds) || $isTransportCompany) {
            $orderQuery = ScheduledTripOrder::with([
                'scheduledTrip.route.originCountry',
                'scheduledTrip.route.originCity',
                'scheduledTrip.route.destinationCountry',
                'scheduledTrip.route.destinationCity',
                'scheduledTrip.truckType',
                'scheduledTrip.shipmentType',
                'pickupCountry',
                'pickupCity.country',
                'dropoffCountry',
                'dropoffCity',
                'truckType',
                'truckSubType',
                'shipmentType',
                'shipmentNature',
                'driverInvitations',
            ])
                ->whereIn('status', ['new', 'confirmed'])
                ->whereHas('scheduledTrip', function ($sq) {
                    $sq->whereNotIn('status', ['completed', 'cancelled', 'canceled']);
                });

            if (!empty($effectiveTypeIds)) {
                $orderQuery->where(function ($q) use ($effectiveTypeIds) {
                    $q->whereIn('truck_type_id', $effectiveTypeIds)
                      ->orWhere(function ($tq) use ($effectiveTypeIds) {
                          $tq->whereNull('truck_type_id')
                             ->whereHas('scheduledTrip', fn($sq) => $sq->whereIn('truck_type_id', $effectiveTypeIds));
                      });
                });
            }

            if (!$isTransportCompany && $driverTruckSubTypeId) {
                $orderQuery->where(function ($q) use ($driverTruckSubTypeId) {
                    $q->where('truck_sub_type_id', $driverTruckSubTypeId)
                      ->orWhere(function ($nq) use ($driverTruckSubTypeId) {
                          $nq->whereNull('truck_sub_type_id')
                             ->whereHas('scheduledTrip', function ($sq) use ($driverTruckSubTypeId) {
                                 $sq->whereNull('truck_sub_type_id')
                                    ->orWhere('truck_sub_type_id', $driverTruckSubTypeId);
                             });
                      });
                });
            }

            if (!empty($handledOrderIds)) {
                $orderQuery->whereNotIn('id', $handledOrderIds);
            }
            if (!empty($seenOrderIds)) {
                $orderQuery->whereNotIn('id', $seenOrderIds);
            }

            $matchingOrders = $orderQuery->latest()->get()->filter(function ($ord) use ($completedTripCutoffs, $driverId, $countryFilter) {
                $explicitExp = !empty($ord->offer_expires_at) ? $ord->offer_expires_at : null;
                $win = $this->resolveDriverOfferWindow($driverId, 'order_' . $ord->id, $ord->created_at, false, $explicitExp);
                if ($win['is_expired']) {
                    return false;
                }
                $cutoff = $completedTripCutoffs->get($ord->scheduled_trip_id);
                if ($cutoff && $ord->created_at && $ord->created_at->lte($cutoff)) {
                    return false;
                }
                [$countryId, $country] = $this->resolveOrderOriginCountry($ord);
                if (!$this->matchesOriginCountry($countryId, $country, $countryFilter)) {
                    return false;
                }
                $origCity = $ord->pickupCity ?: ($ord->scheduledTrip && $ord->scheduledTrip->route ? $ord->scheduledTrip->route->originCity : null);
                if (!$this->matchesOriginCity($origCity ? (int) $origCity->id : null, $origCity, $countryFilter)) {
                    return false;
                }
                $required = max(1, (int) ($ord->number_of_trucks ?: $ord->booked_capacity ?: 1));
                $acceptedCount = $ord->driverInvitations
                    ->whereIn('status', ['accepted', 'completed'])
                    ->count();
                $extCount = count($this->extractActiveOrderExternalDrivers($ord));
                $pendingDirectCutoff = now()->subHours(self::REQUEST_ACCEPT_TTL_HOURS);
                $reservedDirectCount = $ord->driverInvitations
                    ->filter(function ($invRow) use ($driverId, $pendingDirectCutoff) {
                        return $invRow->status === 'pending'
                            && ($invRow->invited_by ?? null) === 'customer'
                            && (int) $invRow->driver_id !== (int) $driverId
                            && (!$invRow->created_at || $invRow->created_at->gt($pendingDirectCutoff));
                    })
                    ->count();
                if ($acceptedCount === 0 && $extCount === 0 && $ord->driver_id && !in_array(strtolower((string) $ord->status), ['new', 'pending'], true) && (int) $ord->driver_id !== $driverId) {
                    return false;
                }
                // Show order to remaining drivers / transport companies only while unreserved open slots remain
                return ($required - $acceptedCount - $extCount - $reservedDirectCount) > 0;
            })->values();
        }

        $orderCoveredTripIds = $matchingOrders->pluck('scheduled_trip_id')->filter()->unique()->values()->toArray();
        $excludedForTripMatch = array_values(array_unique(array_merge($excludedTripIds, $seenTripIds, $orderCoveredTripIds)));

        $matchingTrips = collect();
        if (!empty($effectiveTypeIds)) {
            $matchingQuery = ScheduledTrip::with([
                'route.originCountry',
                'route.originCity.country',
                'route.destinationCountry',
                'route.destinationCity',
                'truckType',
                'truckSubType',
                'shipmentType',
                'shipmentNature',
                'driverInvitations',
            ])
                ->whereIn('status', ['published', 'open', 'scheduled', 'active'])
                ->whereNotIn('status', ['completed', 'cancelled', 'canceled'])
                ->where(function ($q) use ($driverId) {
                    $q->whereNull('driver_id')
                      ->orWhere('driver_id', $driverId);
                })
                ->whereDoesntHave('orders', function ($oq) {
                    $oq->whereNotIn('status', ['canceled', 'cancelled']);
                })
                ->whereIn('truck_type_id', $effectiveTypeIds);

            if (!empty($excludedForTripMatch)) {
                $matchingQuery->whereNotIn('id', $excludedForTripMatch);
            }

            if (!$isTransportCompany && $driverTruckSubTypeId) {
                $matchingQuery->where(function ($q) use ($driverTruckSubTypeId) {
                    $q->whereNull('truck_sub_type_id')
                      ->orWhere('truck_sub_type_id', $driverTruckSubTypeId);
                });
            }

            $matchingTrips = $matchingQuery->latest()->get()->filter(function ($trip) use ($driverId, $countryFilter) {
                // Open/unlimited scheduled trip templates (number_of_trucks <= 0) wait for a customer order
                // so the customer chooses how many trucks are needed before dispatching to drivers.
                if ((int) ($trip->number_of_trucks ?? 0) <= 0) {
                    return false;
                }
                $win = $this->resolveDriverOfferWindow($driverId, 'trip_' . $trip->id, $trip->created_at, false);
                if ($win['is_expired']) {
                    return false;
                }
                [$countryId, $country] = $this->resolveTripOriginCountry($trip);
                if (!$this->matchesOriginCountry($countryId, $country, $countryFilter)) {
                    return false;
                }
                $origCity = ($trip && $trip->route) ? $trip->route->originCity : null;
                if (!$this->matchesOriginCity($origCity ? (int) $origCity->id : null, $origCity, $countryFilter)) {
                    return false;
                }
                $required = max(1, (int) ($trip->number_of_trucks ?: 1));
                $accepted = $trip->driverInvitations
                    ->whereNull('scheduled_trip_order_id')
                    ->whereIn('status', ['accepted', 'completed'])
                    ->count();
                return ($required - $accepted) > 0;
            })->values();
        }

        return [
            'invitations'    => $invitations,
            'matchingOrders' => $matchingOrders,
            'matchingTrips'  => $matchingTrips,
        ];
    }

    /**
     * Resolve ScheduledTrip, ScheduledTripOrder, and ScheduledTripDriverInvitation from flexible ID formats.
     */
    private function resolveTripEntities($id, int $driverId): array
    {
        $rawId = trim((string) $id);
        $isExplicitTripId = (bool) preg_match('/^#?(TRP-|trip_)/i', $rawId);
        $cleanId = preg_replace('/^#?(TRP-|SL-|trip_)/i', '', $rawId);

        $order = null;
        $trip = null;
        $inv = null;

        if (preg_match('/^#?inv_(\d+)/i', $cleanId, $im)) {
            $inv = ScheduledTripDriverInvitation::find((int) $im[1]);
            if ($inv) {
                $trip = $inv->scheduledTrip;
                $order = $inv->scheduledTripOrder;
            }
        } elseif (preg_match('/^#?(?:order_|ORD-)(\d+)/i', $cleanId, $om)) {
            $order = ScheduledTripOrder::find((int) $om[1]);
            if ($order) {
                $trip = $order->scheduledTrip;
                $inv = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                    ->where('driver_id', $driverId)
                    ->latest()
                    ->first();
            }
        } elseif (str_starts_with(strtoupper($cleanId), 'STO-')) {
            $order = ScheduledTripOrder::where('order_number', $cleanId)->first();
            if ($order) {
                $trip = $order->scheduledTrip;
            }
        } else {
            $numId = (int) $cleanId;
            if ($numId > 0) {
                if ($isExplicitTripId) {
                    $trip = ScheduledTrip::find($numId);
                    if (!$trip) {
                        $inv = ScheduledTripDriverInvitation::where('id', $numId)
                            ->where('driver_id', $driverId)
                            ->first() ?: ScheduledTripDriverInvitation::find($numId);
                        if ($inv) {
                            $trip = $inv->scheduledTrip;
                            $order = $inv->scheduledTripOrder;
                        }
                    }
                    if (!$trip && !$inv) {
                        $order = ScheduledTripOrder::find($numId);
                        if ($order) {
                            $trip = $order->scheduledTrip;
                        }
                    }
                } else {
                    $inv = ScheduledTripDriverInvitation::where('id', $numId)
                        ->where('driver_id', $driverId)
                        ->first() ?: ScheduledTripDriverInvitation::find($numId);
                    if ($inv) {
                        $trip = $inv->scheduledTrip;
                        $order = $inv->scheduledTripOrder;
                    }
                    if (!$trip) {
                        $trip = ScheduledTrip::find($numId);
                    }
                    if (!$trip && !$order) {
                        $order = ScheduledTripOrder::find($numId);
                        if ($order) {
                            $trip = $order->scheduledTrip;
                        }
                    }
                }
            }
        }

        if ($trip && !$inv) {
            $inv = ScheduledTripDriverInvitation::where('scheduled_trip_id', $trip->id)
                ->where('driver_id', $driverId)
                ->when($order, fn($q) => $q->where('scheduled_trip_order_id', $order->id))
                ->orderByRaw("CASE WHEN status = 'accepted' THEN 0 WHEN status = 'pending' THEN 1 ELSE 2 END")
                ->latest('id')
                ->first();
            if (!$order && $inv && $inv->scheduledTripOrder) {
                $order = $inv->scheduledTripOrder;
            }
        } elseif ($order && !$inv) {
            $inv = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                ->where('driver_id', $driverId)
                ->orderByRaw("CASE WHEN status = 'accepted' THEN 0 WHEN status = 'pending' THEN 1 ELSE 2 END")
                ->latest('id')
                ->first();
        }

        if ($trip && !$order) {
            $order = $trip->orders()
                ->where(function ($q) use ($driverId) {
                    $q->where('driver_id', $driverId)->orWhereNull('driver_id');
                })
                ->orderByRaw('CASE WHEN driver_id = ? THEN 0 ELSE 1 END', [$driverId])
                ->latest('id')
                ->first() ?: ($trip->orders()->latest('id')->first());
        }

        return [
            'trip'       => $trip,
            'order'      => $order,
            'invitation' => $inv,
        ];
    }

    /**
     * Save uploaded POD photos and signature image to public/upload/proof_of_delivery.
     */
    private function storePodMedia(Request $request, $refId): array
    {
        $uploadDir = public_path('upload/proof_of_delivery');
        if (!File::exists($uploadDir)) {
            File::makeDirectory($uploadDir, 0755, true, true);
        }

        $savedPhotos = [];
        if ($request->hasFile('photos')) {
            $photos = $request->file('photos');
            if (!is_array($photos)) {
                $photos = [$photos];
            }
            foreach ($photos as $idx => $photoFile) {
                if ($photoFile && $photoFile->isValid()) {
                    $ext = $photoFile->getClientOriginalExtension() ?: 'jpg';
                    $targetName = 'pod_photo_' . $refId . '_' . time() . '_' . $idx . '_' . uniqid() . '.' . $ext;
                    $photoFile->move($uploadDir, $targetName);
                    $savedPhotos[] = 'upload/proof_of_delivery/' . $targetName;
                }
            }
        }

        $savedSignature = null;
        if ($request->hasFile('signature')) {
            $sigFile = $request->file('signature');
            if ($sigFile && $sigFile->isValid()) {
                $ext = $sigFile->getClientOriginalExtension() ?: 'png';
                $sigName = 'pod_sig_' . $refId . '_' . time() . '.' . $ext;
                $sigFile->move($uploadDir, $sigName);
                $savedSignature = 'upload/proof_of_delivery/' . $sigName;
            }
        } elseif ($request->filled('signature_base64')) {
            $rawB64 = $request->input('signature_base64');
            $cleanB64 = preg_replace('#^data:image/\w+;base64,#i', '', $rawB64);
            $decoded = base64_decode($cleanB64);
            if ($decoded !== false && strlen($decoded) > 0) {
                $sigName = 'pod_sig_' . $refId . '_' . time() . '.png';
                file_put_contents($uploadDir . '/' . $sigName, $decoded);
                $savedSignature = 'upload/proof_of_delivery/' . $sigName;
            }
        }

        return [$savedPhotos, $savedSignature];
    }

    /**
     * Mark a trip as completed by driver (confirms delivery, saves POD, and credits earnings).
     */
    public function completeTrip(Request $request, $id)
    {
        $driverId = (int) $this->resolveDriverId($request);
        $rawId = trim((string) $id);

        // Handle direct shipment invitations (shipment_inv_{id})
        if (preg_match('/^#?shipment_inv_(\d+)/i', $rawId, $m)) {
            $sInvId = (int) $m[1];
            $sInv = ShipmentDriverInvitation::with('shipment')->find($sInvId);
            if (!$sInv) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Shipment invitation not found',
                ], 404);
            }

            $shipment = $sInv->shipment;
            $sInv->status = 'completed';
            $sInv->save();

            if ($shipment) {
                $shipment->status = 'delivered';
                $shipment->driver_id = $driverId;
                $shipment->save();

                ShipmentDriverInvitation::where('shipment_id', $shipment->id)
                    ->where('driver_id', $driverId)
                    ->where('status', '!=', 'completed')
                    ->update(['status' => 'completed']);
            }

            $refId = $shipment ? ('ship_' . $shipment->id) : ('ship_inv_' . $sInv->id);
            [$savedPhotos, $savedSignature] = $this->storePodMedia($request, $refId);

            $pod = ProofOfDelivery::create([
                'scheduled_trip_order_id' => null,
                'scheduled_trip_id'       => null,
                'driver_id'               => $driverId,
                'receiver_name'           => $request->input('receiver_name') ?: 'Receiver',
                'receiver_phone'          => $request->input('receiver_phone'),
                'receiver_civil_id'       => $request->input('receiver_civil_id'),
                'photos'                  => !empty($savedPhotos) ? $savedPhotos : null,
                'signature_image'         => $savedSignature,
                'notes'                   => $request->input('notes'),
                'delivered_at'            => now(),
            ]);

            $amount = floatval($sInv->offered_price > 0 ? $sInv->offered_price : ($shipment ? $shipment->total_cost : 0));
            $driver = User::find($driverId);
            if ($driver && $amount > 0 && $shipment) {
                $alreadyCredited = WalletTransaction::where('user_id', $driver->id)
                    ->where('type', 'trip_earnings')
                    ->where('description', 'like', '%shipment #' . $shipment->id . '%')
                    ->exists();
                if (!$alreadyCredited) {
                    $lastBal = (float) ($driver->credit ?? 0.0);
                    $newBal = $lastBal + $amount;
                    $driver->credit = $newBal;
                    $driver->save();

                    WalletTransaction::create([
                        'user_id'           => $driver->id,
                        'scheduled_trip_id' => null,
                        'amount'            => $amount,
                        'type'              => 'trip_earnings',
                        'balance_after'     => $newBal,
                        'description'       => 'Earnings for completing delivery for shipment #' . $shipment->id . ' (أرباح إكمال الرحلة وتسليم الشحنة)',
                    ]);
                }
            }

            try {
                $shipmentCustomerId = $shipment ? ($shipment->customer_id ?: ($shipment->user_id ?? null)) : null;
                if ($shipment && $shipmentCustomerId && ($custUser = User::find($shipmentCustomerId))) {
                    $driverName = $driver ? trim(($driver->fname ?? '') . ' ' . ($driver->lname ?? '')) : '';
                    if ($driverName === '') {
                        $driverName = 'Your driver';
                    }
                    $refCode = $shipment->tracking_number ?: ('SHP-' . $shipment->id);
                    $custUser->notify(new \App\Notifications\CustomerActivityNotification([
                        'title'        => "Delivery Completed & Signed · #{$refCode}",
                        'body'         => "{$driverName} completed delivery for shipment #{$refCode}. Proof of Delivery has been recorded.",
                        'type'         => 'order',
                        'reference_id' => $refCode,
                        'action_route' => '/order_tracking_screen',
                        'metadata'     => [
                            'shipment_id'     => $shipment->id,
                            'tracking_number' => $refCode,
                            'stage'           => 'delivered',
                            'driver_id'       => $driverId,
                            'driver_name'     => $driverName,
                        ],
                    ]));
                }
            } catch (\Throwable $ignoreNotif) {
            }

            $shipDistInfo = $this->resolveTripDistance(null, null, $shipment);
            $shipCustInfo = $this->resolveCustomerDisplayName(null, null, $shipment);
            $shipTruck = $this->resolveDriverDesignatedTruck($driver, null, null);
            $shipCode = $shipment ? ($shipment->tracking_number ?: ('SHP-' . $shipment->id)) : ('SHP-' . $sInv->id);
            $shipSummary = [
                'trip_code'            => $shipCode,
                'order_number'         => $shipCode,
                'from_city'            => $shipment && $shipment->pickupCity ? ($shipment->pickupCity->name_en ?: 'Origin') : 'Origin',
                'to_city'              => $shipment && $shipment->deliveryCity ? ($shipment->deliveryCity->name_en ?: 'Destination') : 'Destination',
                'distance'             => $shipDistInfo['distance'],
                'distance_km'          => $shipDistInfo['km'],
                'duration'             => $shipDistInfo['duration'],
                'trip_fare'            => $amount,
                'waiting_time_fare'    => 0.0,
                'waiting_time_minutes' => 0,
                'total_payout'         => $amount,
                'credited_now'         => $amount,
                'driver_payment_type'  => 'full_after',
                'driver_payout_label'  => '100% after delivery',
                'customer_name'        => $shipCustInfo['display_name'],
                'receiver_name'        => $pod ? ($pod->receiver_name ?: '') : '',
                'designated_truck'     => $shipTruck,
                'delivery_time'        => date('H:i'),
                'delivered_date'       => date('d M Y'),
                'earnings'             => $driver ? (float) $driver->credit : 0,
            ];

            return response()->json([
                'status'  => true,
                'message' => 'Delivery completed successfully and Proof of Delivery saved.',
                'data'    => [
                    'shipment'          => $shipment,
                    'proof_of_delivery' => $pod,
                    'amount'            => $amount,
                    'earnings'          => $driver ? (float) $driver->credit : 0,
                    'summary'           => $shipSummary,
                ],
            ], 200);
        }

        $resolved = $this->resolveTripEntities($rawId, $driverId);
        $trip = $resolved['trip'];
        $order = $resolved['order'];
        $inv = $resolved['invitation'];

        if (!$trip && !$order && !$inv) {
            return response()->json([
                'status'  => false,
                'message' => 'Trip or order not found'
            ], 404);
        }

        if (!$inv && $order) {
            $inv = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                ->where('driver_id', $driverId)
                ->orderByRaw("CASE WHEN status = 'accepted' THEN 0 WHEN status = 'completed' THEN 1 ELSE 2 END")
                ->latest('id')
                ->first();
        }
        if (!$inv && $trip) {
            $inv = ScheduledTripDriverInvitation::where('scheduled_trip_id', $trip->id)
                ->where('driver_id', $driverId)
                ->latest('id')
                ->first();
        }

        $fleet = $this->getOrderFleetStats($order, $trip);
        // Independent per-truck execution: each accepted driver can complete their own delivery & POD.
        // Aggregate order status only becomes 'delivered' once all required trucks complete (via syncMultiTruckOrderStatus).

        $refId = ($order ? $order->id : ($trip ? $trip->id : '0')) . '_d' . $driverId;
        [$savedPhotos, $savedSignature] = $this->storePodMedia($request, $refId);

        // Key ProofOfDelivery per driver/invitation so multi-truck drivers don't overwrite each other
        $podMatch = $order
            ? [
                'scheduled_trip_order_id' => $order->id,
                'driver_id'               => $driverId,
            ]
            : [
                'scheduled_trip_order_id' => null,
                'scheduled_trip_id'       => $trip ? $trip->id : null,
                'driver_id'               => $driverId,
            ];

        $pod = ProofOfDelivery::updateOrCreate(
            $podMatch,
            [
                'scheduled_trip_invitation_id' => $inv ? $inv->id : null,
                'scheduled_trip_id'            => $trip ? $trip->id : ($order ? $order->scheduled_trip_id : null),
                'driver_id'                    => $driverId,
                'receiver_name'                => $request->input('receiver_name') ?: ($order ? $order->arrival_contact_name : 'Receiver'),
                'receiver_phone'               => $request->input('receiver_phone') ?: ($order ? $order->arrival_contact_phone : null),
                'receiver_civil_id'            => $request->input('receiver_civil_id'),
                'photos'                       => !empty($savedPhotos) ? $savedPhotos : null,
                'signature_image'              => $savedSignature,
                'notes'                        => $request->input('notes'),
                'delivered_at'                 => now(),
            ]
        );

        // Update THIS driver's matching invitation(s) to completed
        if ($inv) {
            $inv->status = 'completed';
            $inv->driver_stage = 'delivered';
            $inv->completed_at = now();
            $inv->save();
        }

        $invQuery = ScheduledTripDriverInvitation::where('driver_id', $driverId)
            ->where('status', '!=', 'completed');
        $invQuery->where(function ($q) use ($order, $trip, $inv) {
            if ($inv) {
                $q->orWhere('id', $inv->id);
            }
            if ($order) {
                $q->orWhere('scheduled_trip_order_id', $order->id);
            }
            if ($trip && !$order) {
                $q->orWhere(function ($sq) use ($trip) {
                    $sq->where('scheduled_trip_id', $trip->id)
                       ->whereNull('scheduled_trip_order_id');
                });
            }
        });
        $invQuery->update([
            'status'       => 'completed',
            'driver_stage' => 'delivered',
            'completed_at' => now(),
        ]);

        // Update aggregate order & trip status only once all required trucks finish
        if ($order) {
            if (empty($order->driver_id)) {
                $order->driver_id = $driverId;
            }
            if ($request->filled('receiver_name') && empty($order->arrival_contact_name)) {
                $order->arrival_contact_name = $request->input('receiver_name');
            }
            if ($request->filled('receiver_phone') && empty($order->arrival_contact_phone)) {
                $order->arrival_contact_phone = $request->input('receiver_phone');
            }
            $order->save();
            $this->syncMultiTruckOrderStatus($order, $trip);
        } elseif ($trip) {
            $isUnlimitedTrip = ((int) ($trip->number_of_trucks ?? 0) <= 0
                || (int) ($trip->total_capacity ?? 0) <= 0
                || (int) ($trip->total_capacity ?? 0) >= 999);
            $updatedFleet = $this->getOrderFleetStats(null, $trip);
            if (!$isUnlimitedTrip && ($updatedFleet['completed'] >= $updatedFleet['required'] || ($updatedFleet['accepted'] <= 1 && (int) $trip->available_capacity <= 0))) {
                $trip->status = 'completed';
                $trip->driver_id = $trip->driver_id ?: $driverId;
                $trip->save();
            }
        }

        $pricing = $this->resolveDriverTripPricing($trip, $order, $inv);
        $creditedNow = $this->creditDriverInvitationPayout($driverId, $inv, $trip, $order, 'final');
        $amount = (float) $pricing['driver_price'];
        $driver = User::find($driverId);

        $this->notifyCustomerTripStage($order, $trip, 'delivered', $driverId, [
            'driver'        => $driver,
            'receiver_name' => $pod ? $pod->receiver_name : '',
        ]);

        if ($order) {
            $order->loadMissing(['pickupCity', 'dropoffCity', 'scheduledTrip.route.originCity', 'scheduledTrip.route.destinationCity', 'customer.companyProfile', 'truckType']);
        }
        if ($trip) {
            $trip->loadMissing(['route.originCity', 'route.destinationCity', 'truckType', 'orders']);
        }
        $sumFrom = ($order && $order->pickupCity)
            ? ($order->pickupCity->name_en ?: $order->pickupCity->name_ar)
            : (($trip && $trip->route && $trip->route->originCity) ? $trip->route->originCity->name_en : 'Origin');
        $sumTo = ($order && $order->dropoffCity)
            ? ($order->dropoffCity->name_en ?: $order->dropoffCity->name_ar)
            : (($trip && $trip->route && $trip->route->destinationCity) ? $trip->route->destinationCity->name_en : 'Destination');
        $distInfo = $this->resolveTripDistance($order, $trip);
        $custInfo = $this->resolveCustomerDisplayName($order, $trip);
        $designatedTruck = $this->resolveDriverDesignatedTruck($driver, $order, $trip);
        $tripCode = $trip ? ('TRP-' . $trip->id) : ($order ? ('TRP-' . $order->scheduled_trip_id) : 'TRP-1');
        $orderNum = $order ? ($order->order_number ?: ('ORD-' . $order->id)) : $tripCode;
        $deliveredAt = $pod && $pod->delivered_at ? $pod->delivered_at : now();

        $summaryPayload = [
            'trip_code'            => $tripCode,
            'order_number'         => $orderNum,
            'from_city'            => $sumFrom,
            'to_city'              => $sumTo,
            'distance'             => $distInfo['distance'],
            'distance_km'          => $distInfo['km'],
            'duration'             => $distInfo['duration'],
            'trip_fare'            => $amount,
            'waiting_time_fare'    => 0.0,
            'waiting_time_minutes' => 0,
            'total_payout'         => $amount,
            'credited_now'         => (float) $creditedNow,
            'driver_payment_type'  => $pricing['payment_type'],
            'driver_payout_label'  => $pricing['payout_label'],
            'customer_name'        => $custInfo['display_name'],
            'receiver_name'        => $pod ? ($pod->receiver_name ?: '') : '',
            'designated_truck'     => $designatedTruck,
            'delivery_time'        => date('H:i', strtotime((string) $deliveredAt)),
            'delivered_date'       => date('d M Y', strtotime((string) $deliveredAt)),
            'earnings'             => $driver ? (float) $driver->credit : 0,
        ];

        return response()->json([
            'status'  => true,
            'message' => 'Delivery completed successfully and Proof of Delivery saved.',
            'data'    => [
                'trip'              => $trip ? $trip->fresh() : null,
                'order'             => $order ? $order->fresh() : null,
                'proof_of_delivery' => $pod,
                'amount'            => $amount,
                'credited_now'      => $creditedNow,
                'earnings'          => $driver ? (float) $driver->credit : 0,
                'summary'           => $summaryPayload,
            ]
        ], 200);
    }

    /**
     * Get all active trips for the driver (accepted invitations / ongoing trips).
     */
    public function activeTrips(Request $request)
    {
        $driverId = (int) $this->resolveDriverId($request);
        $driverUser = User::find($driverId);
        $accountMeta = \App\Services\TransportCompanyService::resolveDriverAccountMeta($driverUser);
        $fleetScopeIds = $accountMeta['is_transport_company']
            ? array_merge([$driverId], \App\Services\TransportCompanyService::getCompanyDriverIds($driverId))
            : [$driverId];

        $invitations = ScheduledTripDriverInvitation::with([
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCity',
            'scheduledTrip.truckType',
            'scheduledTrip.truckSubType',
            'scheduledTrip.orders.pickupCity',
            'scheduledTrip.orders.dropoffCity',
            'scheduledTripOrder.pickupCity',
            'scheduledTripOrder.dropoffCity',
            'scheduledTripOrder.truckType',
            'scheduledTripOrder.shipmentType',
            'driver',
            'driverTruck',
        ])
            ->where(function ($oq) use ($driverId, $fleetScopeIds, $accountMeta) {
                $oq->whereIn('driver_id', $fleetScopeIds);
                if ($accountMeta['is_transport_company'] && Schema::hasColumn('scheduled_trip_driver_invitations', 'transport_company_id')) {
                    $oq->orWhere('transport_company_id', $driverId);
                }
            })
            ->where('status', 'accepted')
            ->where(function ($q) {
                $q->whereNull('driver_stage')
                  ->orWhere('driver_stage', '!=', 'delivered');
            })
            ->whereHas('scheduledTrip', function ($sq) {
                $sq->whereNotIn('status', ['completed', 'cancelled', 'canceled']);
            })
            ->where(function ($q) {
                $q->whereNull('scheduled_trip_order_id')
                  ->orWhereHas('scheduledTripOrder', function ($oq) {
                      $oq->whereNotIn('status', ['canceled', 'cancelled']);
                  });
            })
            ->latest()
            ->get();

        $list = [];
        foreach ($invitations as $inv) {
            $trip = $inv->scheduledTrip;
            if (!$trip) continue;

            $order = $inv->scheduledTripOrder ?: $trip->orders->first();

            $fromCity = 'Farwaniya';
            $fromCityAr = 'الفروانية';
            $fromCityUr = 'فروانیہ';
            $toCity = 'Dammam';
            $toCityAr = 'الدمام';
            $toCityUr = 'دمام';
            if ($order) {
                if ($order->pickupCity && ($order->pickupCity->name_en || $order->pickupCity->name_ar)) {
                    $fromCity = $order->pickupCity->name_en ?: $order->pickupCity->name_ar;
                    $fromCityAr = $order->pickupCity->name_ar ?: $fromCity;
                    $fromCityUr = $order->pickupCity->name_ur ?: $fromCity;
                } elseif ($trip->route && $trip->route->originCity) {
                    $fromCity = $trip->route->originCity->name_en;
                    $fromCityAr = $trip->route->originCity->name_ar ?: $fromCity;
                    $fromCityUr = $trip->route->originCity->name_ur ?: $fromCity;
                }
                if ($order->dropoffCity && ($order->dropoffCity->name_en || $order->dropoffCity->name_ar)) {
                    $toCity = $order->dropoffCity->name_en ?: $order->dropoffCity->name_ar;
                    $toCityAr = $order->dropoffCity->name_ar ?: $toCity;
                    $toCityUr = $order->dropoffCity->name_ur ?: $toCity;
                } elseif ($trip->route && $trip->route->destinationCity) {
                    $toCity = $trip->route->destinationCity->name_en;
                    $toCityAr = $trip->route->destinationCity->name_ar ?: $toCity;
                    $toCityUr = $trip->route->destinationCity->name_ur ?: $toCity;
                }
            } elseif ($trip->route) {
                $fromCity = $trip->route->originCity ? $trip->route->originCity->name_en : 'Farwaniya';
                $fromCityAr = ($trip->route->originCity && $trip->route->originCity->name_ar) ? $trip->route->originCity->name_ar : $fromCity;
                $fromCityUr = ($trip->route->originCity && $trip->route->originCity->name_ur) ? $trip->route->originCity->name_ur : $fromCity;
                $toCity = $trip->route->destinationCity ? $trip->route->destinationCity->name_en : 'Dammam';
                $toCityAr = ($trip->route->destinationCity && $trip->route->destinationCity->name_ar) ? $trip->route->destinationCity->name_ar : $toCity;
                $toCityUr = ($trip->route->destinationCity && $trip->route->destinationCity->name_ur) ? $trip->route->destinationCity->name_ur : $toCity;
            }

            $fleet = $this->getOrderFleetStats($order, $trip);
            $pricing = $this->resolveDriverTripPricing($trip, $order, $inv);
            $orderStatus = $inv->driver_stage ?: ($order && $order->status ? strtolower($order->status) : 'confirmed');
            $statusTag = 'In progress';
            if ($orderStatus === 'in_transit') {
                $statusTag = 'In transit';
            } elseif ($orderStatus === 'arrived_dropoff') {
                $statusTag = 'Arrived at drop-off';
            } elseif ($orderStatus === 'arrived_pickup') {
                $statusTag = 'Arrived at pickup';
            } elseif ($orderStatus === 'loaded') {
                $statusTag = 'Loaded';
            } elseif ($orderStatus === 'confirmed') {
                $statusTag = 'Confirmed';
            }

            $price = (float) $pricing['driver_price'];
            $weight = $this->formatWeightTons(
                ($order && $order->weight) ? (float) $order->weight : null,
                $trip->total_weight_ton ? (float) $trip->total_weight_ton : null,
                20.0,
                false
            );

            $activeTruckModel = ($order && $order->truckType) ? $order->truckType : $trip->truckType;
            $truckType = $activeTruckModel ? $activeTruckModel->name_en : 'Flatbed';
            $truckTypeAr = $activeTruckModel ? ($activeTruckModel->name_ar ?: $truckType) : 'سطحة';
            $truckTypeUr = $activeTruckModel ? ($activeTruckModel->name_ur ?: $truckType) : 'فلیٹ بیڈ';
            $cargoModel = ($order && $order->shipmentType) ? $order->shipmentType : null;
            $cargoType = $cargoModel ? $cargoModel->name_en : ($order && $order->shipment_name ? $order->shipment_name : 'General cargo');
            $cargoTypeAr = $cargoModel ? ($cargoModel->name_ar ?: $cargoType) : ($order && $order->shipment_name ? $order->shipment_name : 'بضائع عامة');
            $cargoTypeUr = $cargoModel ? ($cargoModel->name_ur ?: $cargoType) : ($order && $order->shipment_name ? $order->shipment_name : 'عام سامان');

            $loadingDate = $trip->trip_date
                ? date('d M', strtotime($trip->trip_date)) . ($trip->trip_time ? ', ' . substr($trip->trip_time, 0, 5) : '')
                : '';
            if ($order && $order->loading_date) {
                $loadingDate = date('d M', strtotime($order->loading_date)) . ($order->loading_time ? ', ' . substr($order->loading_time, 0, 5) : '');
            }
            $pickupAtIso = $this->resolvePickupIsoTimestamp($order, $trip);

            $distInfo = $this->resolveTripDistance($order, $trip);
            $dist = $distInfo['distance'];
            $note = $order && $order->notes ? $order->notes : ($trip->notes ?: '');
            $remainingStages = $this->resolveRemainingStagesCount($orderStatus);

            $assignedDrv = $inv->driver;
            $assignedDrvName = $assignedDrv
                ? (trim(($assignedDrv->fname ?? '') . ' ' . ($assignedDrv->lname ?? '')) ?: ('Driver #' . $assignedDrv->id))
                : null;
            $assignedPlate = optional($inv->driverTruck)->plate_number;

            $list[] = [
                'id'                   => $accountMeta['is_transport_company'] ? ('inv_' . $inv->id) : ('TRP-' . $trip->id),
                'invitation_id'        => (int) $inv->id,
                'assigned_driver_id'   => $inv->driver_id ? (int) $inv->driver_id : null,
                'assigned_driver_name' => $assignedDrvName,
                'assigned_driver_code' => $assignedDrv->client_code ?? null,
                'assigned_truck_plate' => $assignedPlate,
                'trip_id'              => $trip->id,
                'order_id'             => $order ? $order->id : null,
                'order_number'         => $order ? $order->order_number : null,
                'status_tag'           => $statusTag,
                'order_status'         => $orderStatus,
                'stops_remaining'      => $remainingStages . ' left',
                'remaining_stages'     => $remainingStages,
                'completed_stages'     => max(0, 6 - $remainingStages),
                'total_stages'         => 6,
                'upfront_paid'         => !empty($inv->upfront_paid_at),
                'final_paid'           => !empty($inv->final_paid_at),
                'posted_ago'           => $inv->updated_at ? $inv->updated_at->diffForHumans() : 'Active now',
                'has_unread_dot'       => false,
                'from_city'            => $fromCity,
                'from_city_ar'         => $fromCityAr,
                'from_city_ur'         => $fromCityUr,
                'to_city'              => $toCity,
                'to_city_ar'           => $toCityAr,
                'to_city_ur'           => $toCityUr,
                'price_kwd'            => $price,
                'formatted_price'      => 'KWD ' . number_format($price, 0),
                'loading_date'         => $loadingDate,
                'pickup_at'            => $pickupAtIso,
                'total_weight'         => 'Up to ' . $weight,
                'truck_type'           => $truckType,
                'truck_type_ar'        => $truckTypeAr,
                'truck_type_ur'        => $truckTypeUr,
                'note'                 => $note,
                'note_en'              => TripTranslationHelper::trilingual($note)['en'],
                'note_ar'              => TripTranslationHelper::trilingual($note)['ar'],
                'note_ur'              => TripTranslationHelper::trilingual($note)['ur'],
                'cargo_type'           => $cargoType,
                'cargo_type_ar'        => $cargoTypeAr,
                'cargo_type_ur'        => $cargoTypeUr,
                'distance'             => $dist,
                'category'             => 'all',
                'requested_trucks'     => 1,
                'fleet_required'       => $fleet['required'],
                'fleet_accepted'       => $fleet['accepted'],
                'fleet_remaining'      => $fleet['remaining'],
                'fleet_ready'          => $fleet['fleet_ready'],
                'driver_payment_type'  => $pricing['payment_type'],
                'driver_payout_label'  => $pricing['payout_label'],
            ];
        }

        return response()->json([
            'status'  => true,
            'message' => 'Active trips fetched successfully',
            'data'    => $list,
        ], 200);
    }

    /**
     * Calculate exact remaining stages (out of the 6 driver trip stages)
     * based on the driver's current stage.
     */
    private function resolveRemainingStagesCount(?string $stage): int
    {
        switch (strtolower(trim((string) $stage))) {
            case 'delivered':
            case 'completed':
                return 0;
            case 'arrived_dropoff':
                return 1;
            case 'in_transit':
                return 2;
            case 'loaded':
                return 3;
            case 'arrived_pickup':
                return 4;
            case 'confirmed':
            case 'accepted':
            default:
                return 5;
        }
    }

    /**
     * Resolve an ISO-8601 pickup timestamp for local trip reminders.
     */
    private function resolvePickupIsoTimestamp($order, $trip): ?string
    {
        $dateRaw = null;
        $timeRaw = null;

        if ($order && !empty($order->loading_date)) {
            $dateRaw = $order->loading_date;
            $timeRaw = !empty($order->loading_time) ? $order->loading_time : null;
        } elseif ($trip && !empty($trip->trip_date)) {
            $dateRaw = $trip->trip_date;
            $timeRaw = !empty($trip->trip_time) ? $trip->trip_time : null;
        }

        if (empty($dateRaw)) {
            return null;
        }

        try {
            $dateStr = $dateRaw instanceof \DateTimeInterface
                ? $dateRaw->format('Y-m-d')
                : date('Y-m-d', strtotime((string) $dateRaw));
            $timeStr = '09:00:00';
            if (!empty($timeRaw)) {
                $cleanTime = trim((string) $timeRaw);
                if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $cleanTime)) {
                    $timeStr = strlen($cleanTime) <= 5 ? ($cleanTime . ':00') : $cleanTime;
                } elseif (strtotime($cleanTime) !== false) {
                    $timeStr = date('H:i:s', strtotime($cleanTime));
                }
            }
            return \Carbon\Carbon::parse($dateStr . ' ' . $timeStr)->toIso8601String();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Get all completed / delivered trips for the driver.
     */
    public function completedTrips(Request $request)
    {
        $driverId = (int) $this->resolveDriverId($request);

        $list = $this->getCompletedTripsForDriver($driverId);

        return response()->json([
            'status'  => true,
            'message' => 'Completed trips fetched successfully',
            'data'    => $list,
        ], 200);
    }

    /**
     * Get all rejected / declined trip & shipment requests for the driver as a reference log.
     */
    public function rejectedTrips(Request $request)
    {
        $driverId = (int) $this->resolveDriverId($request);
        $items = [];

        // 1. Rejected Scheduled Trip / Order Invitations
        $rejectedTripInvs = ScheduledTripDriverInvitation::with([
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCity',
            'scheduledTrip.truckType',
            'scheduledTrip.orders.pickupCity',
            'scheduledTrip.orders.dropoffCity',
            'scheduledTrip.orders.truckType',
            'scheduledTrip.orders.shipmentType',
            'scheduledTripOrder.pickupCity',
            'scheduledTripOrder.dropoffCity',
            'scheduledTripOrder.truckType',
            'scheduledTripOrder.shipmentType',
        ])
            ->where('driver_id', $driverId)
            ->where('status', 'rejected')
            ->latest('updated_at')
            ->get();

        foreach ($rejectedTripInvs as $inv) {
            $trip = $inv->scheduledTrip;
            $order = $inv->scheduledTripOrder ?: ($trip ? $trip->orders->first() : null);
            if (!$trip && !$order) {
                continue;
            }

            $fromCity = 'Farwaniya';
            $fromCityAr = 'الفروانية';
            $fromCityUr = 'فروانیہ';
            $toCity = 'Dammam';
            $toCityAr = 'الدمام';
            $toCityUr = 'دمام';

            if ($order && $order->pickupCity) {
                $fromCity = $order->pickupCity->name_en ?: $order->pickupCity->name_ar;
                $fromCityAr = $order->pickupCity->name_ar ?: $fromCity;
                $fromCityUr = $order->pickupCity->name_ur ?: $fromCity;
            } elseif ($trip && $trip->route && $trip->route->originCity) {
                $fromCity = $trip->route->originCity->name_en ?: $trip->route->originCity->name_ar;
                $fromCityAr = $trip->route->originCity->name_ar ?: $fromCity;
                $fromCityUr = $trip->route->originCity->name_ur ?: $fromCity;
            }

            if ($order && $order->dropoffCity) {
                $toCity = $order->dropoffCity->name_en ?: $order->dropoffCity->name_ar;
                $toCityAr = $order->dropoffCity->name_ar ?: $toCity;
                $toCityUr = $order->dropoffCity->name_ur ?: $toCity;
            } elseif ($trip && $trip->route && $trip->route->destinationCity) {
                $toCity = $trip->route->destinationCity->name_en ?: $trip->route->destinationCity->name_ar;
                $toCityAr = $trip->route->destinationCity->name_ar ?: $toCity;
                $toCityUr = $trip->route->destinationCity->name_ur ?: $toCity;
            }

            $pricing = $this->resolveDriverTripPricing($trip, $order, $inv);
            $price = (float) ($pricing['driver_price'] ?? $inv->offered_price ?? 0);

            $activeTruckModel = ($order && $order->truckType) ? $order->truckType : ($trip ? $trip->truckType : null);
            $truckType = $activeTruckModel ? $activeTruckModel->name_en : 'Flatbed';
            $truckTypeAr = $activeTruckModel ? ($activeTruckModel->name_ar ?: $truckType) : 'سطحة';
            $truckTypeUr = $activeTruckModel ? ($activeTruckModel->name_ur ?: $truckType) : 'فلیٹ بیڈ';

            $cargoModel = ($order && $order->shipmentType) ? $order->shipmentType : null;
            $cargoType = $cargoModel ? $cargoModel->name_en : ($order && $order->shipment_name ? $order->shipment_name : 'General cargo');
            $cargoTypeAr = $cargoModel ? ($cargoModel->name_ar ?: $cargoType) : ($order && $order->shipment_name ? $order->shipment_name : 'بضائع عامة');
            $cargoTypeUr = $cargoModel ? ($cargoModel->name_ur ?: $cargoType) : ($order && $order->shipment_name ? $order->shipment_name : 'عام سامان');

            $loadingDate = ($trip && $trip->trip_date)
                ? date('d M', strtotime($trip->trip_date)) . ($trip->trip_time ? ', ' . substr($trip->trip_time, 0, 5) : '')
                : '';
            if ($order && $order->loading_date) {
                $loadingDate = date('d M', strtotime($order->loading_date)) . ($order->loading_time ? ', ' . substr($order->loading_time, 0, 5) : '');
            }

            $distInfo = $this->resolveTripDistance($order, $trip);
            $dist = $distInfo['distance'];
            $sortTs = $inv->updated_at ? $inv->updated_at->timestamp : 0;

            $items[] = [
                '_sort_ts'            => $sortTs,
                'id'                  => $order ? ('order_' . $order->id) : ('TRP-' . $trip->id),
                'trip_id'             => $trip ? $trip->id : null,
                'order_id'            => $order ? $order->id : null,
                'order_number'        => $order ? ($order->order_number ?: ('TRP-' . ($trip ? $trip->id : $order->id))) : ('TRP-' . $trip->id),
                'status_tag'          => 'Rejected',
                'state'               => 'rejected',
                'posted_ago'          => $inv->updated_at ? $inv->updated_at->diffForHumans() : '',
                'has_unread_dot'      => false,
                'from_city'           => $fromCity,
                'from_city_ar'        => $fromCityAr,
                'from_city_ur'        => $fromCityUr,
                'to_city'             => $toCity,
                'to_city_ar'          => $toCityAr,
                'to_city_ur'          => $toCityUr,
                'price_kwd'           => $price,
                'formatted_price'     => 'KWD ' . number_format($price, 0),
                'loading_date'        => $loadingDate,
                'total_weight'        => '',
                'truck_type'          => $truckType,
                'truck_type_ar'       => $truckTypeAr,
                'truck_type_ur'       => $truckTypeUr,
                'note'                => '',
                'rejection_reason'    => $inv->rejection_reason ? trim((string) $inv->rejection_reason) : '',
                'rejection_reason_en' => $inv->rejection_reason ? TripTranslationHelper::trilingual((string) $inv->rejection_reason)['en'] : '',
                'rejection_reason_ar' => $inv->rejection_reason ? TripTranslationHelper::trilingual((string) $inv->rejection_reason)['ar'] : '',
                'rejection_reason_ur' => $inv->rejection_reason ? TripTranslationHelper::trilingual((string) $inv->rejection_reason)['ur'] : '',
                'rejected_at'         => $inv->updated_at ? $inv->updated_at->toIso8601String() : null,
                'cargo_type'          => $cargoType,
                'cargo_type_ar'       => $cargoTypeAr,
                'cargo_type_ur'       => $cargoTypeUr,
                'distance'            => $dist,
                'category'            => 'rejected',
                'driver_payment_type' => $pricing['payment_type'] ?? 'full_after',
                'driver_payout_label' => $pricing['payout_label'] ?? null,
            ];
        }

        // 2. Rejected Direct Shipment Invitations
        $rejectedShipmentInvs = ShipmentDriverInvitation::with([
            'shipment.pickupCity',
            'shipment.dropoffCity',
            'shipment.truckType',
            'shipment.shipmentType',
        ])
            ->where('driver_id', $driverId)
            ->where('status', 'rejected')
            ->latest('updated_at')
            ->get();

        foreach ($rejectedShipmentInvs as $sInv) {
            $shipment = $sInv->shipment;
            if (!$shipment) {
                continue;
            }

            $fromCity = $shipment->pickupCity ? ($shipment->pickupCity->name_en ?: $shipment->pickupCity->name_ar) : 'Kuwait';
            $fromCityAr = $shipment->pickupCity ? ($shipment->pickupCity->name_ar ?: $fromCity) : 'الكويت';
            $fromCityUr = $shipment->pickupCity ? ($shipment->pickupCity->name_ur ?: $fromCity) : 'کویت';

            $toCity = $shipment->dropoffCity ? ($shipment->dropoffCity->name_en ?: $shipment->dropoffCity->name_ar) : 'Destination';
            $toCityAr = $shipment->dropoffCity ? ($shipment->dropoffCity->name_ar ?: $toCity) : 'الوجهة';
            $toCityUr = $shipment->dropoffCity ? ($shipment->dropoffCity->name_ur ?: $toCity) : 'منزل';

            $truckType = $shipment->truckType ? $shipment->truckType->name_en : 'Truck';
            $truckTypeAr = $shipment->truckType ? ($shipment->truckType->name_ar ?: $truckType) : 'شاحنة';
            $truckTypeUr = $shipment->truckType ? ($shipment->truckType->name_ur ?: $truckType) : 'ٹرک';

            $cargoType = $shipment->shipmentType ? $shipment->shipmentType->name_en : ($shipment->shipment_name ?: 'General cargo');
            $cargoTypeAr = $shipment->shipmentType ? ($shipment->shipmentType->name_ar ?: $cargoType) : ($shipment->shipment_name ?: 'بضائع عامة');
            $cargoTypeUr = $shipment->shipmentType ? ($shipment->shipmentType->name_ur ?: $cargoType) : ($shipment->shipment_name ?: 'عام سامان');

            $price = (float) ($sInv->offered_price ?: $shipment->initial_price ?: 0);
            $loadingDate = !empty($shipment->loading_date)
                ? date('d M', strtotime($shipment->loading_date))
                : ($shipment->created_at ? $shipment->created_at->format('d M') : '');
            $sortTs = $sInv->updated_at ? $sInv->updated_at->timestamp : 0;

            $items[] = [
                '_sort_ts'            => $sortTs,
                'id'                  => 'shipment_inv_' . $sInv->id,
                'trip_id'             => null,
                'order_id'            => $shipment->id,
                'order_number'        => 'SHP-' . $shipment->id,
                'status_tag'          => 'Rejected',
                'state'               => 'rejected',
                'posted_ago'          => $sInv->updated_at ? $sInv->updated_at->diffForHumans() : '',
                'has_unread_dot'      => false,
                'from_city'           => $fromCity,
                'from_city_ar'        => $fromCityAr,
                'from_city_ur'        => $fromCityUr,
                'to_city'             => $toCity,
                'to_city_ar'          => $toCityAr,
                'to_city_ur'          => $toCityUr,
                'price_kwd'           => $price,
                'formatted_price'     => 'KWD ' . number_format($price, 0),
                'loading_date'        => $loadingDate,
                'total_weight'        => '',
                'truck_type'          => $truckType,
                'truck_type_ar'       => $truckTypeAr,
                'truck_type_ur'       => $truckTypeUr,
                'note'                => '',
                'rejection_reason'    => $sInv->rejection_reason ? trim((string) $sInv->rejection_reason) : '',
                'rejection_reason_en' => $sInv->rejection_reason ? TripTranslationHelper::trilingual((string) $sInv->rejection_reason)['en'] : '',
                'rejection_reason_ar' => $sInv->rejection_reason ? TripTranslationHelper::trilingual((string) $sInv->rejection_reason)['ar'] : '',
                'rejection_reason_ur' => $sInv->rejection_reason ? TripTranslationHelper::trilingual((string) $sInv->rejection_reason)['ur'] : '',
                'rejected_at'         => $sInv->updated_at ? $sInv->updated_at->toIso8601String() : null,
                'cargo_type'          => $cargoType,
                'cargo_type_ar'       => $cargoTypeAr,
                'cargo_type_ur'       => $cargoTypeUr,
                'distance'            => '--',
                'category'            => 'rejected',
                'driver_payment_type' => 'full_after',
                'driver_payout_label' => null,
            ];
        }

        usort($items, fn ($a, $b) => ($b['_sort_ts'] ?? 0) <=> ($a['_sort_ts'] ?? 0));
        $cleanList = array_map(function ($row) {
            unset($row['_sort_ts']);
            return $row;
        }, $items);

        return response()->json([
            'status'  => true,
            'message' => 'Rejected trips fetched successfully',
            'data'    => $cleanList,
        ], 200);
    }

    /**
     * Get detailed earnings summary and activity history for driver.
     */
    /**
     * Resolve the driver ID from Sanctum token first, then explicit driver_id / client_code.
     */
    private function resolveRequestDriverId(Request $request, bool $allowDemoFallback = false): ?int
    {
        $user = $request->user('sanctum') ?? $request->user();
        if ($user && $user->role === 'driver') {
            return (int) $user->id;
        }
        if ($request->filled('driver_id')) {
            $rawId = trim((string) $request->driver_id);
            if (is_numeric($rawId)) {
                return (int) $rawId;
            }
            $foundByCode = User::where('client_code', $rawId)->first();
            if ($foundByCode) {
                return (int) $foundByCode->id;
            }
        }
        if ($request->filled('user_id') && is_numeric($request->user_id)) {
            return (int) $request->user_id;
        }
        if ($request->filled('client_code')) {
            $found = User::where('client_code', trim((string) $request->client_code))->first();
            if ($found) {
                return (int) $found->id;
            }
        }
        return $allowDemoFallback ? 18 : null;
    }

    /**
     * Format growth percentage string comparing current vs previous period earnings.
     */
    private function formatGrowthRate(float $current, float $previous): string
    {
        if ($current <= 0.0 && $previous <= 0.0) {
            return '0%';
        }
        if ($previous <= 0.0) {
            return '+100%';
        }
        $pct = (int) round((($current - $previous) / $previous) * 100);
        if ($pct > 0) {
            return '+' . $pct . '%';
        }
        return $pct . '%';
    }

    /**
     * Get comprehensive earnings & payment activity history for the driver.
     */
    public function earningsHistory(Request $request)
    {
        $driverId = $this->resolveRequestDriverId($request, false);
        if (!$driverId) {
            return response()->json([
                'status'  => false,
                'message' => 'Unauthenticated driver',
            ], 401);
        }

        $wDriver = User::find($driverId);
        $wMeta = \App\Services\TransportCompanyService::resolveDriverAccountMeta($wDriver);
        if ($wMeta['is_company_driver']) {
            return response()->json([
                'status'  => false,
                'message' => 'مستحقات الرحلات تودع مباشرة في محفظة شركة النقل التابع لها.',
            ], 403);
        }

        $driver = User::find($driverId);
        if (!$driver) {
            return response()->json([
                'status'  => false,
                'message' => 'Driver not found',
            ], 404);
        }

        // Real current wallet balance: latest WalletTransaction balance_after, falling back to users.credit
        $latestWalletTx = WalletTransaction::where('user_id', $driverId)->latest('id')->first();
        $availableBalance = $latestWalletTx
            ? max(0.0, (float) $latestWalletTx->balance_after)
            : max(0.0, (float) ($driver->credit ?? 0.0));

        // 1. Fetch wallet transactions for driver (earnings, deposits, and withdrawals)
        $allTxQuery = WalletTransaction::with([
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCity',
            'scheduledTrip.truckType',
            'scheduledTrip.orders.customer',
            'scheduledTrip.orders.pickupCity',
            'scheduledTrip.orders.dropoffCity',
            'scheduledTrip.orders.truckType',
            'scheduledTrip.orders.proofOfDelivery',
            'shipment.pickupCity',
            'shipment.dropoffCity',
            'shipment.customer',
            'shipment.truckType',
        ])
            ->where('user_id', $driverId)
            ->whereIn('type', ['trip_earnings', 'deposit', 'withdrawal'])
            ->latest('id')
            ->get();

        $transactions = [];
        $earningEntries = []; // Normalized earning items used for accurate chart/trip/km aggregation
        $lifetimeEarnings = 0.0;
        $uniqueTripKeys = [];

        foreach ($allTxQuery as $tx) {
            $amount = (float) $tx->amount;
            $txType = (string) $tx->type;
            $isWithdrawal = ($txType === 'withdrawal');

            $dateFormatted = $tx->created_at ? $tx->created_at->format('d M Y') : date('d M Y');
            $timeFormatted = $tx->created_at ? $tx->created_at->format('H:i') : date('H:i');
            $rawIsoDate = $tx->created_at ? $tx->created_at->toIso8601String() : null;
            $refNumber = ($isWithdrawal ? 'WDR-' : 'PAY-')
                . ($tx->created_at ? $tx->created_at->format('Y-md') : date('Y-md'))
                . '-' . str_pad((string) $tx->id, 4, '0', STR_PAD_LEFT);

            if ($isWithdrawal) {
                $desc = (string) ($tx->description ?? '');
                $hasTrackingCols = Schema::hasColumn('wallet_transactions', 'withdrawal_status');

                $bankName = ($hasTrackingCols && !empty($tx->bank_name)) ? trim((string) $tx->bank_name) : 'Bank Transfer';
                $maskedIban = ($hasTrackingCols && !empty($tx->iban))
                    ? trim((string) $tx->iban)
                    : ('Wallet ID •••• ' . ($driver->client_code ?: ('DR-' . $driver->id)));
                $accountHolder = ($hasTrackingCols && !empty($tx->account_holder)) ? trim((string) $tx->account_holder) : '';

                if ($bankName === 'Bank Transfer' && preg_match('/Bank Withdrawal Request\s*·\s*([^·]+)/i', $desc, $bm)) {
                    $bankName = trim($bm[1]);
                }
                if (str_starts_with($maskedIban, 'Wallet ID') && preg_match('/IBAN:\s*([^·]+)/i', $desc, $im)) {
                    $maskedIban = trim($im[1]);
                }
                if ($accountHolder === '' && preg_match('/Holder:\s*([^·]+)/i', $desc, $hm)) {
                    $accountHolder = trim($hm[1]);
                }

                $storedWdrStatus = ($hasTrackingCols && !empty($tx->withdrawal_status))
                    ? strtolower(trim((string) $tx->withdrawal_status))
                    : '';

                if ($storedWdrStatus !== '') {
                    $wdrStage = $storedWdrStatus;
                } elseif (stripos($desc, 'Rejected') !== false) {
                    $wdrStage = 'rejected';
                } elseif (stripos($desc, 'Transferred') !== false || stripos($desc, 'Completed') !== false) {
                    $wdrStage = 'transferred';
                } elseif (stripos($desc, 'Bank Withdrawal Request') !== false) {
                    $wdrStage = 'pending';
                } else {
                    $wdrStage = 'transferred';
                }

                $isRejected = ($wdrStage === 'rejected');
                $isRequestPending = ($wdrStage === 'pending' || $wdrStage === 'processing');

                $wStatus = $isRejected ? 'rejected' : ($isRequestPending ? 'pending' : 'paid');
                $wStatusLabel = $isRejected ? 'Rejected' : ($isRequestPending ? 'Pending Transfer' : 'Transferred');
                $wStatusPrefix = $isRejected ? 'Rejected on ' : ($isRequestPending ? 'Requested on ' : 'Transferred on ');

                $transferRef = ($hasTrackingCols && !empty($tx->transfer_reference)) ? trim((string) $tx->transfer_reference) : '';
                if ($transferRef === '' && preg_match('/\(Ref:\s*([^)]+)\)/i', $desc, $rm)) {
                    $transferRef = trim($rm[1]);
                }

                $proofFile = ($hasTrackingCols && !empty($tx->transfer_proof_file)) ? trim((string) $tx->transfer_proof_file) : null;
                $proofUrl = $proofFile ? asset('upload/withdrawal_proofs/' . $proofFile) : null;
                $proofIsPdf = $proofFile ? (strtolower(pathinfo($proofFile, PATHINFO_EXTENSION)) === 'pdf') : false;
                $adminNote = ($hasTrackingCols && !empty($tx->admin_note)) ? trim((string) $tx->admin_note) : '';
                $processedAt = ($hasTrackingCols && !empty($tx->processed_at))
                    ? \Carbon\Carbon::parse($tx->processed_at)->format('d M Y, H:i')
                    : '';

                $transactions[] = [
                    'id'                      => "tx_{$tx->id}",
                    'transaction_id'          => $tx->id,
                    'transaction_type'        => 'withdrawal',
                    'is_withdrawal'           => true,
                    'withdrawal_status'       => $wdrStage,
                    'account_holder'          => $accountHolder,
                    'transfer_reference'      => $transferRef,
                    'transfer_proof_url'      => $proofUrl,
                    'transfer_proof_is_pdf'   => $proofIsPdf,
                    'admin_note'              => $adminNote,
                    'processed_at'            => $processedAt,
                    'reference_number'        => $refNumber,
                    'trip_id'                 => '',
                    'trip_lookup_id'          => '',
                    'order_number'            => $refNumber,
                    'route'                   => 'Bank Withdrawal',
                    'route_en'                => 'Bank Withdrawal',
                    'route_ar'                => 'سحب إلى البنك',
                    'route_ur'                => 'بینک میں رقم نکالنا',
                    'from_city'               => '',
                    'from_city_en'            => '',
                    'from_city_ar'            => '',
                    'from_city_ur'            => '',
                    'to_city'                 => '',
                    'to_city_en'              => '',
                    'to_city_ar'              => '',
                    'to_city_ur'              => '',
                    'amount'                  => $amount,
                    'amount_formatted'        => 'KD ' . number_format($amount, 3),
                    'amount_short'            => number_format($amount, 0) . ' KD',
                    'status'                  => $wStatus,
                    'status_label'            => $wStatusLabel,
                    'date'                    => $dateFormatted,
                    'time'                    => $timeFormatted,
                    'raw_date'                => $rawIsoDate,
                    'status_date_label'       => $wStatusPrefix . "{$dateFormatted}, {$timeFormatted}",
                    'delivered_date'          => '',
                    'customer_name'           => '',
                    'receiver_name'           => '',
                    'receiver_phone'          => '',
                    'designated_truck'        => '',
                    'distance'                => '',
                    'distance_km'             => 0,
                    'payout_method'           => 'Bank Transfer',
                    'bank_name'               => $bankName,
                    'masked_iban'             => $maskedIban,
                    'base_fare'               => 'KD ' . number_format($amount, 3),
                    'waiting_time_fee'        => 'KD 0.000',
                    'fuel_surcharge'          => 'KD 0.000',
                    'platform_fee'            => 'KD 0.000',
                    'net_payout'              => 'KD ' . number_format($amount, 3),
                    'balance_after'           => (float) $tx->balance_after,
                    'balance_after_formatted' => 'KD ' . number_format((float) $tx->balance_after, 3),
                    'description'             => $desc,
                    'breakdown'               => [
                        ['label' => 'Withdrawal amount', 'amount' => 'KD ' . number_format($amount, 3), 'is_deduction' => false],
                        ['label' => 'Transfer fee', 'amount' => 'KD 0.000', 'is_deduction' => false],
                    ],
                ];
                continue;
            }

            // Earning / deposit transaction
            $lifetimeEarnings += $amount;

            $trip = $tx->scheduledTrip;
            $shipment = $tx->shipment;
            $order = null;
            $desc = (string) ($tx->description ?? '');

            // Try to match specific order from description or trip
            if (preg_match('/(STO-\d+-[A-Z0-9]+)/i', $desc, $matches)) {
                $order = ScheduledTripOrder::with(['customer', 'pickupCity', 'dropoffCity', 'truckType', 'proofOfDelivery'])
                    ->where('order_number', $matches[1])
                    ->first();
            } elseif (preg_match('/\bORD-(\d+)\b/i', $desc, $matches)) {
                $order = ScheduledTripOrder::with(['customer', 'pickupCity', 'dropoffCity', 'truckType', 'proofOfDelivery'])
                    ->find((int) $matches[1]);
            } elseif (preg_match('/order #(\d+)/i', $desc, $matches)) {
                $order = ScheduledTripOrder::with(['customer', 'pickupCity', 'dropoffCity', 'truckType', 'proofOfDelivery'])
                    ->find((int) $matches[1]);
            }

            if (!$trip && $order && $order->scheduled_trip_id) {
                $trip = ScheduledTrip::with(['route.originCity', 'route.destinationCity', 'truckType'])
                    ->find($order->scheduled_trip_id);
            }

            if (!$order && $trip && $trip->orders && $trip->orders->isNotEmpty()) {
                $order = $trip->orders->where('driver_id', $driverId)->first() ?: $trip->orders->first();
            }

            $fromCityEn = '';
            $fromCityAr = '';
            $fromCityUr = '';
            $toCityEn = '';
            $toCityAr = '';
            $toCityUr = '';

            if ($order) {
                if ($order->pickupCity) {
                    $fromCityEn = trim((string) ($order->pickupCity->name_en ?: $order->pickupCity->name_ar));
                    $fromCityAr = trim((string) ($order->pickupCity->name_ar ?: $fromCityEn));
                    $fromCityUr = trim((string) ($order->pickupCity->name_ur ?: $fromCityEn));
                } elseif (!empty($order->pickup_area)) {
                    $fromCityEn = trim((string) $order->pickup_area);
                    $fromCityAr = $fromCityEn;
                    $fromCityUr = $fromCityEn;
                }
                if ($order->dropoffCity) {
                    $toCityEn = trim((string) ($order->dropoffCity->name_en ?: $order->dropoffCity->name_ar));
                    $toCityAr = trim((string) ($order->dropoffCity->name_ar ?: $toCityEn));
                    $toCityUr = trim((string) ($order->dropoffCity->name_ur ?: $toCityEn));
                } elseif (!empty($order->dropoff_area)) {
                    $toCityEn = trim((string) $order->dropoff_area);
                    $toCityAr = $toCityEn;
                    $toCityUr = $toCityEn;
                }
            } elseif ($shipment) {
                if ($shipment->pickupCity) {
                    $fromCityEn = trim((string) ($shipment->pickupCity->name_en ?: $shipment->pickupCity->name_ar));
                    $fromCityAr = trim((string) ($shipment->pickupCity->name_ar ?: $fromCityEn));
                    $fromCityUr = trim((string) ($shipment->pickupCity->name_ur ?: $fromCityEn));
                }
                if ($shipment->dropoffCity) {
                    $toCityEn = trim((string) ($shipment->dropoffCity->name_en ?: $shipment->dropoffCity->name_ar));
                    $toCityAr = trim((string) ($shipment->dropoffCity->name_ar ?: $toCityEn));
                    $toCityUr = trim((string) ($shipment->dropoffCity->name_ur ?: $toCityEn));
                }
            } elseif ($trip && $trip->route) {
                if ($trip->route->originCity) {
                    $fromCityEn = trim((string) ($trip->route->originCity->name_en ?: $trip->route->originCity->name_ar));
                    $fromCityAr = trim((string) ($trip->route->originCity->name_ar ?: $fromCityEn));
                    $fromCityUr = trim((string) ($trip->route->originCity->name_ur ?: $fromCityEn));
                }
                if ($trip->route->destinationCity) {
                    $toCityEn = trim((string) ($trip->route->destinationCity->name_en ?: $trip->route->destinationCity->name_ar));
                    $toCityAr = trim((string) ($trip->route->destinationCity->name_ar ?: $toCityEn));
                    $toCityUr = trim((string) ($trip->route->destinationCity->name_ur ?: $toCityEn));
                }
            }

            $routeTextEn = ($fromCityEn !== '' && $toCityEn !== '') ? "{$fromCityEn} → {$toCityEn}" : ($txType === 'deposit' ? 'Wallet Deposit' : 'Trip Payout');
            $routeTextAr = ($fromCityAr !== '' && $toCityAr !== '') ? "{$fromCityAr} ← {$toCityAr}" : ($txType === 'deposit' ? 'إيداع في المحفظة' : 'مستحقات رحلة');
            $routeTextUr = ($fromCityUr !== '' && $toCityUr !== '') ? "{$fromCityUr} ← {$toCityUr}" : ($txType === 'deposit' ? 'والیٹ میں رقم جمع' : 'ٹرپ ادائیگی');

            $tripLookupId = $order
                ? "ORD-{$order->id}"
                : ($trip ? "TRP-{$trip->id}" : ($shipment ? "SHP-{$shipment->id}" : ''));
            $tripCode = $tripLookupId !== '' ? "#{$tripLookupId}" : '';
            $orderNumber = $order
                ? (string) $order->order_number
                : ($shipment ? (string) ($shipment->tracking_number ?: "SHP-{$shipment->id}") : $tripLookupId);

            $custInfo = $this->resolveCustomerDisplayName($order, $trip, $shipment);
            $customerName = $custInfo['display_name'];

            $receiverName = ($order && $order->proofOfDelivery && $order->proofOfDelivery->receiver_name)
                ? $order->proofOfDelivery->receiver_name
                : ($order ? ($order->arrival_contact_name ?? '') : '');

            $receiverPhone = ($order && $order->proofOfDelivery && $order->proofOfDelivery->receiver_phone)
                ? $order->proofOfDelivery->receiver_phone
                : ($order ? ($order->arrival_contact_phone ?? '') : '');

            $designatedTruck = $this->resolveDriverDesignatedTruck($driver, $order, $trip);
            $txDistInfo = $this->resolveTripDistance($order, $trip, $shipment);
            $distKm = (int) ($txDistInfo['km'] ?? 0);

            // Unique trip key so split 50%/50% payouts for the same order/trip count as 1 trip & 1 distance
            $tripKey = $order
                ? 'order_' . $order->id
                : ($trip ? 'trip_' . $trip->id : ($shipment ? 'ship_' . $shipment->id : 'tx_' . $tx->id));
            if ($txType === 'trip_earnings') {
                $uniqueTripKeys[$tripKey] = true;
            }

            $earningEntries[] = [
                'tx'          => $tx,
                'amount'      => $amount,
                'trip_key'    => $tripKey,
                'is_trip'     => ($txType === 'trip_earnings' || $order !== null || $trip !== null || $shipment !== null),
                'distance_km' => $distKm,
                'created_at'  => $tx->created_at,
            ];

            $transactions[] = [
                'id'                      => "tx_{$tx->id}",
                'transaction_id'          => $tx->id,
                'transaction_type'        => $txType,
                'is_withdrawal'           => false,
                'reference_number'        => $refNumber,
                'trip_id'                 => $tripCode,
                'trip_lookup_id'          => $tripLookupId,
                'order_number'            => $orderNumber,
                'route'                   => $routeTextEn,
                'route_en'                => $routeTextEn,
                'route_ar'                => $routeTextAr,
                'route_ur'                => $routeTextUr,
                'from_city'               => $fromCityEn,
                'from_city_en'            => $fromCityEn,
                'from_city_ar'            => $fromCityAr,
                'from_city_ur'            => $fromCityUr,
                'to_city'                 => $toCityEn,
                'to_city_en'              => $toCityEn,
                'to_city_ar'              => $toCityAr,
                'to_city_ur'              => $toCityUr,
                'amount'                  => $amount,
                'amount_formatted'        => 'KD ' . number_format($amount, 3),
                'amount_short'            => number_format($amount, 0) . ' KD',
                'status'                  => 'paid',
                'status_label'            => 'Paid & Settled',
                'date'                    => $dateFormatted,
                'time'                    => $timeFormatted,
                'raw_date'                => $rawIsoDate,
                'status_date_label'       => "Paid on {$dateFormatted}, {$timeFormatted}",
                'delivered_date'          => "Delivered {$dateFormatted}",
                'customer_name'           => $customerName,
                'receiver_name'           => $receiverName,
                'receiver_phone'          => $receiverPhone,
                'designated_truck'        => $designatedTruck,
                'distance'                => $txDistInfo['distance'],
                'distance_km'             => $distKm,
                'payout_method'           => 'Driver Wallet',
                'bank_name'               => 'Salasil Driver Wallet',
                'masked_iban'             => 'Wallet ID •••• ' . ($driver->client_code ?: ('DR-' . $driver->id)),
                'base_fare'               => 'KD ' . number_format($amount, 3),
                'waiting_time_fee'        => 'KD 0.000',
                'fuel_surcharge'          => 'KD 0.000',
                'platform_fee'            => 'KD 0.000',
                'net_payout'              => 'KD ' . number_format($amount, 3),
                'balance_after'           => (float) $tx->balance_after,
                'balance_after_formatted' => 'KD ' . number_format((float) $tx->balance_after, 3),
                'description'             => $desc,
                'breakdown'               => [
                    ['label' => 'Base trip fare', 'amount' => 'KD ' . number_format($amount, 3), 'is_deduction' => false],
                    ['label' => 'Waiting time (0 min)', 'amount' => 'KD 0.000', 'is_deduction' => false],
                    ['label' => 'Fuel surcharge', 'amount' => 'KD 0.000', 'is_deduction' => false],
                    ['label' => 'Platform fee (Covered)', 'amount' => 'KD 0.000', 'is_deduction' => false],
                ],
            ];
        }

        // 2. Real Pending Earnings from active (not yet delivered, not cancelled) accepted trips
        $pendingEarnings = 0.0;
        $activeInvs = ScheduledTripDriverInvitation::with(['scheduledTrip', 'scheduledTripOrder'])
            ->where('driver_id', $driverId)
            ->where('status', 'accepted')
            ->where(function ($q) {
                $q->whereNull('driver_stage')
                  ->orWhere('driver_stage', '!=', 'delivered');
            })
            ->whereHas('scheduledTrip', function ($sq) {
                $sq->whereNotIn('status', ['completed', 'cancelled', 'canceled']);
            })
            ->where(function ($q) {
                $q->whereNull('scheduled_trip_order_id')
                  ->orWhereHas('scheduledTripOrder', function ($oq) {
                      $oq->whereNotIn('status', ['canceled', 'cancelled']);
                  });
            })
            ->get();

        foreach ($activeInvs as $aInv) {
            $pricing = $this->resolveDriverTripPricing($aInv->scheduledTrip, $aInv->scheduledTripOrder, $aInv);
            $expected = (float) ($pricing['driver_price'] ?? 0.0);
            if ($expected <= 0) {
                continue;
            }
            $alreadyPaidForInv = 0.0;
            $invOrderNo = $aInv->scheduledTripOrder ? $aInv->scheduledTripOrder->order_number : null;
            foreach ($earningEntries as $entry) {
                $eTx = $entry['tx'];
                $matched = false;
                if ($invOrderNo && stripos((string) $eTx->description, $invOrderNo) !== false) {
                    $matched = true;
                } elseif (!$invOrderNo && $aInv->scheduled_trip_id && (int) $eTx->scheduled_trip_id === (int) $aInv->scheduled_trip_id) {
                    $matched = true;
                }
                if ($matched) {
                    $alreadyPaidForInv += (float) $entry['amount'];
                }
            }
            $remaining = max(0.0, $expected - $alreadyPaidForInv);
            $pendingEarnings += $remaining;
        }

        $chartData = $this->buildEarningsChartData($earningEntries, $driverId);
        $thisMonthEarnings = (float) ($chartData['this_month']['total_earnings'] ?? 0.0);
        $totalUniqueTrips = count($uniqueTripKeys);
        $totalKmDriven = (int) ($chartData['all_time']['km_driven_num'] ?? 0);

        return response()->json([
            'status'  => true,
            'message' => 'Driver earnings and payment activity history retrieved successfully',
            'data'    => [
                'total_earnings'                => round($lifetimeEarnings, 3),
                'total_earnings_formatted'      => 'KD ' . number_format($lifetimeEarnings, 3),
                'total_earnings_short'          => number_format($lifetimeEarnings, 0) . ' KD',
                'available_balance_num'         => round($availableBalance, 3),
                'available_balance'             => 'KD ' . number_format($availableBalance, 3),
                'available_balance_short'       => 'KD ' . number_format($availableBalance, 3),
                'this_month_earnings_num'       => round($thisMonthEarnings, 3),
                'this_month_earnings_formatted' => 'KD ' . number_format($thisMonthEarnings, 3),
                'pending_earnings_num'          => round($pendingEarnings, 3),
                'pending_earnings'              => 'KD ' . number_format($pendingEarnings, 3),
                'trips_count'                   => $totalUniqueTrips,
                'km_driven'                     => (string) $totalKmDriven,
                'growth_rate'                   => $chartData['this_week']['growth_rate'],
                'weekly_date_range'             => $chartData['this_week']['date_range'],
                'weekly_bars'                   => $chartData['this_week']['bars'],
                'chart_data'                    => $chartData,
                'transactions'                  => $transactions,
            ],
        ], 200);
    }

    /**
     * Submit a real driver bank withdrawal request: deducts from wallet atomically,
     * records a withdrawal WalletTransaction, updates users.credit, and alerts Admin Panel.
     */
    public function requestWithdrawal(Request $request)
    {
        $driverId = $this->resolveRequestDriverId($request, false);
        if (!$driverId) {
            return response()->json([
                'status'  => false,
                'message' => 'Unauthenticated driver',
            ], 401);
        }

        $wDriver = User::find($driverId);
        $wMeta = \App\Services\TransportCompanyService::resolveDriverAccountMeta($wDriver);
        if ($wMeta['is_company_driver']) {
            return response()->json([
                'status'  => false,
                'message' => 'مستحقات الرحلات تودع مباشرة في محفظة شركة النقل التابع لها.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'amount'         => 'required|numeric|min:1',
            'bank_name'      => 'required|string|max:120',
            'iban'           => 'required|string|min:8|max:50',
            'account_holder' => 'nullable|string|max:120',
            'notes'          => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $amount = round((float) $request->input('amount'), 3);
        $bankName = trim((string) $request->input('bank_name'));
        $iban = strtoupper(preg_replace('/\s+/', '', (string) $request->input('iban')));
        $accountHolder = trim((string) $request->input('account_holder', ''));
        $notes = trim((string) $request->input('notes', ''));

        $result = DB::transaction(function () use ($driverId, $amount, $bankName, $iban, $accountHolder, $notes) {
            $driver = User::where('id', $driverId)->lockForUpdate()->first();
            if (!$driver) {
                return ['error' => 'Driver not found', 'code' => 404];
            }

            $lastTx = WalletTransaction::where('user_id', $driverId)->latest('id')->first();
            $currentBalance = $lastTx
                ? max(0.0, (float) $lastTx->balance_after)
                : max(0.0, (float) ($driver->credit ?? 0.0));

            if ($amount > $currentBalance + 0.0001) {
                return [
                    'error' => 'Requested amount exceeds available wallet balance (' . number_format($currentBalance, 3) . ' KWD).',
                    'code'  => 422,
                ];
            }

            $newBalance = max(0.0, round($currentBalance - $amount, 3));
            $descParts = [
                'Bank Withdrawal Request',
                $bankName,
                'IBAN: ' . $iban,
            ];
            if ($accountHolder !== '') {
                $descParts[] = 'Holder: ' . $accountHolder;
            }
            if ($notes !== '') {
                $descParts[] = $notes;
            }
            $description = Str::limit(implode(' · ', $descParts), 250, '');

            $txnPayload = [
                'user_id'       => $driverId,
                'amount'        => $amount,
                'type'          => 'withdrawal',
                'balance_after' => $newBalance,
                'description'   => $description,
            ];
            if (Schema::hasColumn('wallet_transactions', 'withdrawal_status')) {
                $txnPayload['withdrawal_status'] = 'pending';
                $txnPayload['bank_name'] = $bankName;
                $txnPayload['iban'] = $iban;
                $txnPayload['account_holder'] = $accountHolder !== '' ? $accountHolder : null;
            }
            $txn = WalletTransaction::create($txnPayload);

            $driver->credit = $newBalance;
            $driver->save();

            return [
                'driver'      => $driver,
                'txn'         => $txn,
                'new_balance' => $newBalance,
            ];
        });

        if (isset($result['error'])) {
            return response()->json([
                'status'  => false,
                'message' => $result['error'],
            ], $result['code']);
        }

        $driver = $result['driver'];
        $txn = $result['txn'];
        $newBalance = (float) $result['new_balance'];
        $refNumber = 'WDR-' . date('Y-md') . '-' . str_pad((string) $txn->id, 4, '0', STR_PAD_LEFT);
        $driverName = trim(($driver->fname ?? '') . ' ' . ($driver->lname ?? '')) ?: ($driver->email ?: ('Driver #' . $driver->id));

        // Notify Admin Panel
        try {
            \App\Services\AdminNotificationService::send([
                'type'         => 'driver_withdrawal',
                'title'        => "Driver Withdrawal Request ({$refNumber})",
                'title_en'     => "Driver Withdrawal Request ({$refNumber})",
                'title_ar'     => "طلب سحب رصيد سائق ({$refNumber})",
                'message'      => "{$driverName} requested bank withdrawal of " . number_format($amount, 3) . " KWD to {$bankName} (IBAN: {$iban}). Remaining wallet balance: " . number_format($newBalance, 3) . ' KWD.',
                'target_url'   => route('all.wallets', ['tab' => 'withdrawals'], false),
                'icon'         => 'bx-money-withdraw',
                'icon_bg'      => 'rgba(245, 158, 11, 0.15)',
                'icon_color'   => '#F59E0B',
                'status'       => 'warning',
                'reference_id' => $txn->id,
                'metadata'     => [
                    'transaction_id' => $txn->id,
                    'driver_id'      => $driver->id,
                    'amount'         => $amount,
                    'bank_name'      => $bankName,
                    'iban'           => $iban,
                    'account_holder' => $accountHolder,
                ],
            ]);
        } catch (\Throwable $ignoreAdminNotif) {
        }

        // Notify Driver
        try {
            $driver->notify(new \App\Notifications\CustomerActivityNotification([
                'title'        => "Withdrawal Request Submitted · {$refNumber}",
                'body'         => 'Your bank withdrawal request of ' . number_format($amount, 3) . " KWD to {$bankName} ({$iban}) has been submitted for processing. Remaining balance: " . number_format($newBalance, 3) . ' KWD.',
                'type'         => 'payment',
                'reference_id' => $refNumber,
                'action_route' => '/driver_earnings_screen',
            ]));
        } catch (\Throwable $ignoreDriverNotif) {
        }

        return response()->json([
            'status'  => true,
            'message' => 'Withdrawal request submitted successfully',
            'data'    => [
                'transaction_id'          => $txn->id,
                'reference_number'        => $refNumber,
                'amount'                  => $amount,
                'available_balance_num'   => $newBalance,
                'available_balance'       => 'KD ' . number_format($newBalance, 3),
                'bank_name'               => $bankName,
                'iban'                    => $iban,
            ],
        ], 200);
    }

    /**
     * Build dynamic earnings chart data for this_week, this_month, and all_time periods
     * using deduplicated trips and real distances (km).
     */
    private function buildEarningsChartData(array $earningEntries, int $driverId): array
    {
        $now = \Carbon\Carbon::now();

        // 1. THIS WEEK (Sat to Fri) + PREVIOUS WEEK for real growth rate
        $startOfWeek = $now->copy()->startOfWeek(\Carbon\Carbon::SATURDAY);
        $endOfWeek = $startOfWeek->copy()->addDays(6)->endOfDay();
        $prevWeekStart = $startOfWeek->copy()->subDays(7);
        $prevWeekEnd = $startOfWeek->copy()->subSecond();
        $weekDateRange = $startOfWeek->format('d M') . ' – ' . $endOfWeek->format('d M');

        $weekDays = [];
        $maxWeekAmount = 0.0;
        $totalWeekEarnings = 0.0;
        $weekUniqueTrips = []; // trip_key => distance_km

        $prevWeekEarnings = 0.0;
        foreach ($earningEntries as $entry) {
            $dt = $entry['created_at'];
            if ($dt && $dt->between($prevWeekStart, $prevWeekEnd)) {
                $prevWeekEarnings += (float) $entry['amount'];
            }
        }

        for ($i = 0; $i < 7; $i++) {
            $dayDate = $startOfWeek->copy()->addDays($i);
            $dayStr = $dayDate->format('Y-m-d');
            $dayLabel = $dayDate->format('D');

            $dayAmount = 0.0;
            $dayUniqueTrips = [];
            foreach ($earningEntries as $entry) {
                $dt = $entry['created_at'];
                if ($dt && $dt->format('Y-m-d') === $dayStr) {
                    $dayAmount += (float) $entry['amount'];
                    if ($entry['is_trip']) {
                        $tKey = $entry['trip_key'];
                        $dayUniqueTrips[$tKey] = true;
                        $weekUniqueTrips[$tKey] = max((int) ($weekUniqueTrips[$tKey] ?? 0), (int) $entry['distance_km']);
                    }
                }
            }

            if ($dayAmount > $maxWeekAmount) {
                $maxWeekAmount = $dayAmount;
            }
            $totalWeekEarnings += $dayAmount;
            $dayTripsCount = count($dayUniqueTrips);

            $weekDays[] = [
                'day_label'        => $dayLabel,
                'full_date'        => $dayDate->format('d M'),
                'amount'           => round($dayAmount, 3),
                'amount_formatted' => 'KD ' . number_format($dayAmount, 3),
                'amount_short'     => number_format($dayAmount, 0) . ' KD',
                'trips_count'      => $dayTripsCount,
                'is_today'         => ($dayStr === $now->format('Y-m-d')),
                'raw_date'         => $dayStr,
            ];
        }

        $weekBars = [];
        foreach ($weekDays as $wd) {
            $ratio = 0.12;
            if ($maxWeekAmount > 0) {
                $ratio = max(0.12, ($wd['amount'] / $maxWeekAmount) * 0.95);
            }
            $isSelected = ($wd['amount'] > 0 && $wd['amount'] == $maxWeekAmount) || ($maxWeekAmount == 0 && $wd['is_today']);
            $wd['ratio'] = round($ratio, 2);
            $wd['is_selected'] = $isSelected;
            $weekBars[] = $wd;
        }

        $totalWeekTrips = count($weekUniqueTrips);
        $totalWeekKm = array_sum($weekUniqueTrips);

        // 2. THIS MONTH (Weeks of current month) + PREVIOUS MONTH for growth rate
        $startOfMonth = $now->copy()->startOfMonth();
        $endOfMonth = $now->copy()->endOfMonth();
        $prevMonthStr = $now->copy()->subMonthNoOverflow()->format('Y-m');
        $monthDateRange = $startOfMonth->format('d M') . ' – ' . $endOfMonth->format('d M Y');

        $prevMonthEarnings = 0.0;
        foreach ($earningEntries as $entry) {
            $dt = $entry['created_at'];
            if ($dt && $dt->format('Y-m') === $prevMonthStr) {
                $prevMonthEarnings += (float) $entry['amount'];
            }
        }

        $monthPeriods = [
            ['label' => '1-7 ' . $now->format('M'), 'start' => 1, 'end' => 7],
            ['label' => '8-14 ' . $now->format('M'), 'start' => 8, 'end' => 14],
            ['label' => '15-21 ' . $now->format('M'), 'start' => 15, 'end' => 21],
            ['label' => '22-' . $endOfMonth->format('d') . ' ' . $now->format('M'), 'start' => 22, 'end' => (int) $endOfMonth->format('d')],
        ];

        $maxMonthPeriodAmount = 0.0;
        $totalMonthEarnings = 0.0;
        $monthUniqueTrips = [];
        $monthBarsData = [];

        foreach ($monthPeriods as $p) {
            $pAmount = 0.0;
            $pUniqueTrips = [];
            foreach ($earningEntries as $entry) {
                $dt = $entry['created_at'];
                if ($dt && $dt->format('Y-m') === $now->format('Y-m')) {
                    $dayNum = (int) $dt->format('d');
                    if ($dayNum >= $p['start'] && $dayNum <= $p['end']) {
                        $pAmount += (float) $entry['amount'];
                        if ($entry['is_trip']) {
                            $tKey = $entry['trip_key'];
                            $pUniqueTrips[$tKey] = true;
                            $monthUniqueTrips[$tKey] = max((int) ($monthUniqueTrips[$tKey] ?? 0), (int) $entry['distance_km']);
                        }
                    }
                }
            }
            if ($pAmount > $maxMonthPeriodAmount) {
                $maxMonthPeriodAmount = $pAmount;
            }
            $totalMonthEarnings += $pAmount;

            $monthBarsData[] = [
                'day_label'        => $p['label'],
                'full_date'        => $p['label'],
                'amount'           => round($pAmount, 3),
                'amount_formatted' => 'KD ' . number_format($pAmount, 3),
                'amount_short'     => number_format($pAmount, 0) . ' KD',
                'trips_count'      => count($pUniqueTrips),
            ];
        }

        $monthBars = [];
        foreach ($monthBarsData as $mb) {
            $ratio = 0.12;
            if ($maxMonthPeriodAmount > 0) {
                $ratio = max(0.12, ($mb['amount'] / $maxMonthPeriodAmount) * 0.95);
            }
            $isSelected = ($mb['amount'] > 0 && $mb['amount'] == $maxMonthPeriodAmount);
            $mb['ratio'] = round($ratio, 2);
            $mb['is_selected'] = $isSelected;
            $monthBars[] = $mb;
        }

        $totalMonthTrips = count($monthUniqueTrips);
        $totalMonthKm = array_sum($monthUniqueTrips);

        // 3. ALL TIME (Last 6 months bars + true all-time totals across all earning entries)
        $allTimeDateRange = $now->copy()->subMonths(5)->format('M') . ' – ' . $now->format('M Y');
        $maxAllTimeAmount = 0.0;
        $allTimeBarsData = [];
        $recent3MonthsEarnings = 0.0;
        $prior3MonthsEarnings = 0.0;

        for ($m = 5; $m >= 0; $m--) {
            $monthDate = $now->copy()->subMonths($m);
            $mStr = $monthDate->format('Y-m');
            $mLabel = $monthDate->format('M');

            $mAmount = 0.0;
            $mUniqueTrips = [];
            foreach ($earningEntries as $entry) {
                $dt = $entry['created_at'];
                if ($dt && $dt->format('Y-m') === $mStr) {
                    $mAmount += (float) $entry['amount'];
                    if ($entry['is_trip']) {
                        $mUniqueTrips[$entry['trip_key']] = true;
                    }
                }
            }
            if ($mAmount > $maxAllTimeAmount) {
                $maxAllTimeAmount = $mAmount;
            }
            if ($m <= 2) {
                $recent3MonthsEarnings += $mAmount;
            } else {
                $prior3MonthsEarnings += $mAmount;
            }

            $allTimeBarsData[] = [
                'day_label'        => $mLabel,
                'full_date'        => $monthDate->format('F Y'),
                'amount'           => round($mAmount, 3),
                'amount_formatted' => 'KD ' . number_format($mAmount, 3),
                'amount_short'     => number_format($mAmount, 0) . ' KD',
                'trips_count'      => count($mUniqueTrips),
                'is_current'       => ($m === 0),
            ];
        }

        $allTimeBars = [];
        foreach ($allTimeBarsData as $ab) {
            $ratio = 0.12;
            if ($maxAllTimeAmount > 0) {
                $ratio = max(0.12, ($ab['amount'] / $maxAllTimeAmount) * 0.95);
            }
            $isSelected = ($ab['amount'] > 0 && $ab['amount'] == $maxAllTimeAmount) || ($maxAllTimeAmount == 0 && ($ab['is_current'] ?? false));
            $ab['ratio'] = round($ratio, 2);
            $ab['is_selected'] = $isSelected;
            $allTimeBars[] = $ab;
        }

        $allTimeUniqueTrips = [];
        $totalAllTimeEarnings = 0.0;
        foreach ($earningEntries as $entry) {
            $totalAllTimeEarnings += (float) $entry['amount'];
            if ($entry['is_trip']) {
                $tKey = $entry['trip_key'];
                $allTimeUniqueTrips[$tKey] = max((int) ($allTimeUniqueTrips[$tKey] ?? 0), (int) $entry['distance_km']);
            }
        }
        $totalAllTimeTrips = count($allTimeUniqueTrips);
        $totalAllTimeKm = array_sum($allTimeUniqueTrips);

        return [
            'this_week' => [
                'title'          => 'Weekly earnings',
                'date_range'     => $weekDateRange,
                'growth_rate'    => $this->formatGrowthRate($totalWeekEarnings, $prevWeekEarnings),
                'total_earnings' => round($totalWeekEarnings, 3),
                'trips_count'    => $totalWeekTrips,
                'km_driven'      => (string) $totalWeekKm,
                'km_driven_num'  => $totalWeekKm,
                'avg_per_trip'   => $totalWeekTrips > 0 ? (string) round($totalWeekEarnings / $totalWeekTrips) : '0',
                'bars'           => $weekBars,
            ],
            'this_month' => [
                'title'          => 'Monthly earnings',
                'date_range'     => $monthDateRange,
                'growth_rate'    => $this->formatGrowthRate($totalMonthEarnings, $prevMonthEarnings),
                'total_earnings' => round($totalMonthEarnings, 3),
                'trips_count'    => $totalMonthTrips,
                'km_driven'      => (string) $totalMonthKm,
                'km_driven_num'  => $totalMonthKm,
                'avg_per_trip'   => $totalMonthTrips > 0 ? (string) round($totalMonthEarnings / $totalMonthTrips) : '0',
                'bars'           => $monthBars,
            ],
            'all_time' => [
                'title'          => 'All time earnings',
                'date_range'     => $allTimeDateRange,
                'growth_rate'    => $this->formatGrowthRate($recent3MonthsEarnings, $prior3MonthsEarnings),
                'total_earnings' => round($totalAllTimeEarnings, 3),
                'trips_count'    => $totalAllTimeTrips,
                'km_driven'      => (string) $totalAllTimeKm,
                'km_driven_num'  => $totalAllTimeKm,
                'avg_per_trip'   => $totalAllTimeTrips > 0 ? (string) round($totalAllTimeEarnings / $totalAllTimeTrips) : '0',
                'bars'           => $allTimeBars,
            ],
        ];
    }

    /**
     * Helper to get list of completed trips for a driver.
     */
    public function getCompletedTripsForDriver($driverId)
    {
        $list = [];
        $seenOrderIds = [];
        $seenTripIds = [];
        $tripIdsWithoutOrderInv = [];

        // 1. Completed invitations for THIS driver (supports multi-truck independent completions)
        $invitations = ScheduledTripDriverInvitation::with([
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCity',
            'scheduledTrip.truckType',
            'scheduledTripOrder.pickupCity',
            'scheduledTripOrder.dropoffCity',
            'scheduledTripOrder.truckType',
            'scheduledTripOrder.shipmentType',
            'scheduledTripOrder.proofOfDelivery',
            'proofOfDelivery',
        ])
            ->where('driver_id', $driverId)
            ->where('status', 'completed')
            ->latest('updated_at')
            ->get();

        foreach ($invitations as $inv) {
            $order = $inv->scheduledTripOrder;
            $trip = $inv->scheduledTrip ?: ($order ? $order->scheduledTrip : null);
            if (!$trip && !$order) {
                continue;
            }
            if ($order) {
                if (in_array($order->id, $seenOrderIds)) continue;
                $seenOrderIds[] = $order->id;
            }
            if ($trip) {
                $seenTripIds[] = $trip->id;
            }

            $fromCity = 'Farwaniya';
            $fromCityAr = 'الفروانية';
            $fromCityUr = 'فروانیہ';
            $toCity = 'Dubai';
            $toCityAr = 'دبي';
            $toCityUr = 'دبئی';
            if ($order && $order->pickupCity) {
                $fromCity = $order->pickupCity->name_en ?: $order->pickupCity->name_ar;
                $fromCityAr = $order->pickupCity->name_ar ?: $fromCity;
                $fromCityUr = $order->pickupCity->name_ur ?: $fromCity;
            } elseif ($trip && $trip->route && $trip->route->originCity) {
                $fromCity = $trip->route->originCity->name_en;
                $fromCityAr = $trip->route->originCity->name_ar ?: $fromCity;
                $fromCityUr = $trip->route->originCity->name_ur ?: $fromCity;
            }
            if ($order && $order->dropoffCity) {
                $toCity = $order->dropoffCity->name_en ?: $order->dropoffCity->name_ar;
                $toCityAr = $order->dropoffCity->name_ar ?: $toCity;
                $toCityUr = $order->dropoffCity->name_ur ?: $toCity;
            } elseif ($trip && $trip->route && $trip->route->destinationCity) {
                $toCity = $trip->route->destinationCity->name_en;
                $toCityAr = $trip->route->destinationCity->name_ar ?: $toCity;
                $toCityUr = $trip->route->destinationCity->name_ur ?: $toCity;
            }

            $pricing = $this->resolveDriverTripPricing($trip, $order, $inv);
            $price = (float) $pricing['driver_price'];
            $pod = $inv->proofOfDelivery ?: ($order
                ? (ProofOfDelivery::where('scheduled_trip_order_id', $order->id)->where('driver_id', $driverId)->latest('id')->first() ?: $order->proofOfDelivery)
                : ProofOfDelivery::where('scheduled_trip_id', $trip->id)->where('driver_id', $driverId)->latest('id')->first());

            $deliveredAt = ($pod && $pod->delivered_at) ? $pod->delivered_at : ($inv->completed_at ?: $inv->updated_at);
            $receiverName = ($pod && $pod->receiver_name) ? $pod->receiver_name : ($order && $order->arrival_contact_name ? $order->arrival_contact_name : 'Received on-site');

            $weight = $this->formatWeightTons(
                ($order && $order->weight) ? (float) $order->weight : null,
                ($trip && $trip->total_weight_ton) ? (float) $trip->total_weight_ton : null,
                20.0,
                false
            );
            $truckModel = ($order && $order->truckType) ? $order->truckType : ($trip ? $trip->truckType : null);
            $truckType = $truckModel ? $truckModel->name_en : 'Tanker';
            $truckTypeAr = $truckModel ? ($truckModel->name_ar ?: $truckType) : 'صهريج';
            $truckTypeUr = $truckModel ? ($truckModel->name_ur ?: $truckType) : 'ٹینکر';
            $cargoModel = ($order && $order->shipmentType) ? $order->shipmentType : null;
            $cargoType = $cargoModel ? $cargoModel->name_en : ($order && $order->shipment_name ? $order->shipment_name : 'General Cargo');
            $cargoTypeAr = $cargoModel ? ($cargoModel->name_ar ?: $cargoType) : ($order && $order->shipment_name ? $order->shipment_name : 'بضائع عامة');
            $cargoTypeUr = $cargoModel ? ($cargoModel->name_ur ?: $cargoType) : ($order && $order->shipment_name ? $order->shipment_name : 'عام سامان');
            $distInfo = $this->resolveTripDistance($order, $trip);
            $dist = $distInfo['distance'];
            $custInfo = $this->resolveCustomerDisplayName($order, $trip);

            $list[] = [
                'id'                  => $order ? ('ORD-' . $order->id) : ('TRP-' . $trip->id),
                'trip_id'             => $trip ? $trip->id : null,
                'order_id'            => $order ? $order->id : null,
                'order_number'        => $order ? $order->order_number : null,
                'status_tag'          => 'Completed',
                'order_status'        => 'delivered',
                'posted_ago'          => $deliveredAt ? 'Delivered ' . $deliveredAt->diffForHumans() : 'Delivered recently',
                'has_unread_dot'      => false,
                'from_city'           => $fromCity,
                'from_city_en'        => $fromCity,
                'from_city_ar'        => $fromCityAr,
                'from_city_ur'        => $fromCityUr,
                'to_city'             => $toCity,
                'to_city_en'          => $toCity,
                'to_city_ar'          => $toCityAr,
                'to_city_ur'          => $toCityUr,
                'price_kwd'           => $price,
                'formatted_price'     => 'KWD ' . number_format($price, 0),
                'loading_date'        => $deliveredAt ? date('d M, H:i', strtotime($deliveredAt)) : 'Delivered',
                'total_weight'        => 'Up to ' . $weight,
                'truck_type'          => $truckType,
                'truck_type_en'       => $truckType,
                'truck_type_ar'       => $truckTypeAr,
                'truck_type_ur'       => $truckTypeUr,
                'note'                => $pod ? ('Received by: ' . $receiverName) : 'Completed delivery',
                'cargo_type'          => $cargoType,
                'cargo_type_en'       => $cargoType,
                'cargo_type_ar'       => $cargoTypeAr,
                'cargo_type_ur'       => $cargoTypeUr,
                'distance'            => $dist,
                'distance_km'         => $distInfo['km'],
                'category'            => 'completed',
                'state'               => 'completed',
                'receiver_name'       => $pod ? $receiverName : null,
                'customer_name'       => $custInfo['display_name'],
                'driver_payment_type' => $pricing['payment_type'],
                'driver_payout_label' => $pricing['payout_label'],
                'has_pod'             => (bool) $pod,
            ];
        }

        // 2. Legacy delivered orders directly assigned to driver without invitation row
        $orders = ScheduledTripOrder::with([
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCity',
            'scheduledTrip.truckType',
            'pickupCity',
            'dropoffCity',
            'truckType',
            'shipmentType',
            'proofOfDelivery',
        ])
            ->where('driver_id', $driverId)
            ->when(!empty($seenOrderIds), fn($q) => $q->whereNotIn('id', $seenOrderIds))
            ->where(function ($q) {
                $q->where('status', 'delivered')
                  ->orWhereHas('proofOfDelivery');
            })
            ->latest('updated_at')
            ->get();

        foreach ($orders as $order) {
            $seenOrderIds[] = $order->id;
            $trip = $order->scheduledTrip;
            if ($trip) $seenTripIds[] = $trip->id;

            $fromCity = 'Farwaniya';
            $fromCityAr = 'الفروانية';
            $fromCityUr = 'فروانیہ';
            $toCity = 'Dubai';
            $toCityAr = 'دبي';
            $toCityUr = 'دبئی';
            if ($order->pickupCity) {
                $fromCity = $order->pickupCity->name_en ?: $order->pickupCity->name_ar;
                $fromCityAr = $order->pickupCity->name_ar ?: $fromCity;
                $fromCityUr = $order->pickupCity->name_ur ?: $fromCity;
            } elseif ($trip && $trip->route && $trip->route->originCity) {
                $fromCity = $trip->route->originCity->name_en;
                $fromCityAr = $trip->route->originCity->name_ar ?: $fromCity;
                $fromCityUr = $trip->route->originCity->name_ur ?: $fromCity;
            }

            if ($order->dropoffCity) {
                $toCity = $order->dropoffCity->name_en ?: $order->dropoffCity->name_ar;
                $toCityAr = $order->dropoffCity->name_ar ?: $toCity;
                $toCityUr = $order->dropoffCity->name_ur ?: $toCity;
            } elseif ($trip && $trip->route && $trip->route->destinationCity) {
                $toCity = $trip->route->destinationCity->name_en;
                $toCityAr = $trip->route->destinationCity->name_ar ?: $toCity;
                $toCityUr = $trip->route->destinationCity->name_ur ?: $toCity;
            }

            $pricing = $this->resolveDriverTripPricing($trip, $order);
            $price = (float) $pricing['driver_price'];
            $pod = $order->proofOfDelivery;
            $deliveredAt = ($pod && $pod->delivered_at) ? $pod->delivered_at : $order->updated_at;
            $receiverName = ($pod && $pod->receiver_name) ? $pod->receiver_name : ($order->arrival_contact_name ?: 'Received on-site');

            $weight = $this->formatWeightTons(
                $order->weight ? (float) $order->weight : null,
                ($trip && $trip->total_weight_ton) ? (float) $trip->total_weight_ton : null,
                20.0,
                false
            );
            $truckModel = $order->truckType ?: ($trip ? $trip->truckType : null);
            $truckType = $truckModel ? $truckModel->name_en : 'Tanker';
            $truckTypeAr = $truckModel ? ($truckModel->name_ar ?: $truckType) : 'صهريج';
            $truckTypeUr = $truckModel ? ($truckModel->name_ur ?: $truckType) : 'ٹینکر';
            $cargoModel = $order->shipmentType ?: null;
            $cargoType = $cargoModel ? $cargoModel->name_en : ($order->shipment_name ?: 'General Cargo');
            $cargoTypeAr = $cargoModel ? ($cargoModel->name_ar ?: $cargoType) : ($order->shipment_name ?: 'بضائع عامة');
            $cargoTypeUr = $cargoModel ? ($cargoModel->name_ur ?: $cargoType) : ($order->shipment_name ?: 'عام سامان');
            $distInfo = $this->resolveTripDistance($order, $trip);
            $dist = $distInfo['distance'];
            $orderPricing = $this->resolveDriverTripPricing($trip, $order);
            $custInfo = $this->resolveCustomerDisplayName($order, $trip);

            $list[] = [
                'id'                  => 'ORD-' . $order->id,
                'trip_id'             => $trip ? $trip->id : null,
                'order_id'            => $order->id,
                'order_number'        => $order->order_number,
                'status_tag'          => 'Completed',
                'order_status'        => 'delivered',
                'posted_ago'          => $deliveredAt ? 'Delivered ' . $deliveredAt->diffForHumans() : 'Delivered recently',
                'has_unread_dot'      => false,
                'from_city'           => $fromCity,
                'from_city_en'        => $fromCity,
                'from_city_ar'        => $fromCityAr,
                'from_city_ur'        => $fromCityUr,
                'to_city'             => $toCity,
                'to_city_en'          => $toCity,
                'to_city_ar'          => $toCityAr,
                'to_city_ur'          => $toCityUr,
                'price_kwd'           => $price,
                'formatted_price'     => 'KWD ' . number_format($price, 0),
                'loading_date'        => $deliveredAt ? date('d M, H:i', strtotime($deliveredAt)) : 'Delivered',
                'total_weight'        => 'Up to ' . $weight,
                'truck_type'          => $truckType,
                'truck_type_en'       => $truckType,
                'truck_type_ar'       => $truckTypeAr,
                'truck_type_ur'       => $truckTypeUr,
                'note'                => 'Received by: ' . $receiverName,
                'cargo_type'          => $cargoType,
                'cargo_type_en'       => $cargoType,
                'cargo_type_ar'       => $cargoTypeAr,
                'cargo_type_ur'       => $cargoTypeUr,
                'distance'            => $dist,
                'distance_km'         => $distInfo['km'],
                'category'            => 'completed',
                'state'               => 'completed',
                'receiver_name'       => $receiverName,
                'customer_name'       => $custInfo['display_name'],
                'driver_payment_type' => $orderPricing['payment_type'],
                'driver_payout_label' => $orderPricing['payout_label'],
                'has_pod'             => $pod ? true : false,
            ];
        }

        // 2. Completed invitations without duplicate orders
        $invitations = ScheduledTripDriverInvitation::with([
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCity',
            'scheduledTrip.truckType',
            'scheduledTripOrder',
        ])
            ->where('driver_id', $driverId)
            ->where('status', 'completed')
            ->latest('updated_at')
            ->get();

        foreach ($invitations as $inv) {
            if ($inv->scheduled_trip_order_id && in_array($inv->scheduled_trip_order_id, $seenOrderIds)) {
                continue;
            }
            if (!$inv->scheduled_trip_order_id && in_array($inv->scheduled_trip_id, $tripIdsWithoutOrderInv)) {
                continue;
            }

            $trip = $inv->scheduledTrip;
            if (!$trip) continue;
            $seenTripIds[] = $trip->id;

            $fromCity = ($trip->route && $trip->route->originCity) ? $trip->route->originCity->name_en : 'Kuwait City';
            $fromCityAr = ($trip->route && $trip->route->originCity && $trip->route->originCity->name_ar) ? $trip->route->originCity->name_ar : ($fromCity === 'Kuwait City' ? 'مدينة الكويت' : $fromCity);
            $fromCityUr = ($trip->route && $trip->route->originCity && $trip->route->originCity->name_ur) ? $trip->route->originCity->name_ur : ($fromCity === 'Kuwait City' ? 'کویت سٹی' : $fromCity);
            $toCity = ($trip->route && $trip->route->destinationCity) ? $trip->route->destinationCity->name_en : 'Dammam';
            $toCityAr = ($trip->route && $trip->route->destinationCity && $trip->route->destinationCity->name_ar) ? $trip->route->destinationCity->name_ar : ($toCity === 'Dammam' ? 'الدمام' : $toCity);
            $toCityUr = ($trip->route && $trip->route->destinationCity && $trip->route->destinationCity->name_ur) ? $trip->route->destinationCity->name_ur : ($toCity === 'Dammam' ? 'دمام' : $toCity);
            $invPricing = $this->resolveDriverTripPricing($trip, $inv->scheduledTripOrder ?? null, $inv);
            $price = (float) $invPricing['driver_price'];
            $distInfo = $this->resolveTripDistance($inv->scheduledTripOrder ?? null, $trip);
            $dist = $distInfo['distance'];
            $custInfo = $this->resolveCustomerDisplayName($inv->scheduledTripOrder ?? null, $trip);
            $truckType = $trip->truckType ? $trip->truckType->name_en : 'Flatbed';
            $truckTypeAr = ($trip->truckType && $trip->truckType->name_ar) ? $trip->truckType->name_ar : ($truckType === 'Flatbed' ? 'سطحة' : $truckType);
            $truckTypeUr = ($trip->truckType && $trip->truckType->name_ur) ? $trip->truckType->name_ur : ($truckType === 'Flatbed' ? 'فلیٹ بیڈ' : $truckType);

            $list[] = [
                'id'                  => 'TRP-' . $trip->id,
                'trip_id'             => $trip->id,
                'order_id'            => null,
                'order_number'        => null,
                'status_tag'          => 'Completed',
                'order_status'        => 'delivered',
                'posted_ago'          => $inv->updated_at ? 'Delivered ' . $inv->updated_at->diffForHumans() : 'Delivered',
                'has_unread_dot'      => false,
                'from_city'           => $fromCity,
                'from_city_en'        => $fromCity,
                'from_city_ar'        => $fromCityAr,
                'from_city_ur'        => $fromCityUr,
                'to_city'             => $toCity,
                'to_city_en'          => $toCity,
                'to_city_ar'          => $toCityAr,
                'to_city_ur'          => $toCityUr,
                'price_kwd'           => $price,
                'formatted_price'     => 'KWD ' . number_format($price, 0),
                'loading_date'        => $inv->updated_at ? date('d M, H:i', strtotime($inv->updated_at)) : 'Delivered',
                'total_weight'        => $this->formatWeightTons(null, $trip->total_weight_ton ? (float) $trip->total_weight_ton : null, 20.0, true),
                'truck_type'          => $truckType,
                'truck_type_en'       => $truckType,
                'truck_type_ar'       => $truckTypeAr,
                'truck_type_ur'       => $truckTypeUr,
                'note'                => 'Completed delivery',
                'cargo_type'          => 'General cargo',
                'cargo_type_en'       => 'General cargo',
                'cargo_type_ar'       => 'بضائع عامة',
                'cargo_type_ur'       => 'عام سامان',
                'distance'            => $dist,
                'distance_km'         => $distInfo['km'],
                'category'            => 'completed',
                'state'               => 'completed',
                'receiver_name'       => null,
                'customer_name'       => $custInfo['display_name'],
                'driver_payment_type' => $invPricing['payment_type'],
                'driver_payout_label' => $invPricing['payout_label'],
                'has_pod'             => false,
            ];
        }

        // 3. Direct completed scheduled trips assigned to driver without duplicate orders/invitations
        $directTrips = ScheduledTrip::with([
            'route.originCity',
            'route.destinationCity',
            'truckType',
        ])
            ->where('driver_id', $driverId)
            ->where('status', 'completed')
            ->when(!empty($seenTripIds), function ($q) use ($seenTripIds) {
                $q->whereNotIn('id', $seenTripIds);
            })
            ->latest('updated_at')
            ->get();

        foreach ($directTrips as $trip) {
            $fromCity = ($trip->route && $trip->route->originCity) ? $trip->route->originCity->name_en : 'Kuwait City';
            $fromCityAr = ($trip->route && $trip->route->originCity && $trip->route->originCity->name_ar) ? $trip->route->originCity->name_ar : ($fromCity === 'Kuwait City' ? 'مدينة الكويت' : $fromCity);
            $fromCityUr = ($trip->route && $trip->route->originCity && $trip->route->originCity->name_ur) ? $trip->route->originCity->name_ur : ($fromCity === 'Kuwait City' ? 'کویت سٹی' : $fromCity);
            $toCity = ($trip->route && $trip->route->destinationCity) ? $trip->route->destinationCity->name_en : 'Dammam';
            $toCityAr = ($trip->route && $trip->route->destinationCity && $trip->route->destinationCity->name_ar) ? $trip->route->destinationCity->name_ar : ($toCity === 'Dammam' ? 'الدمام' : $toCity);
            $toCityUr = ($trip->route && $trip->route->destinationCity && $trip->route->destinationCity->name_ur) ? $trip->route->destinationCity->name_ur : ($toCity === 'Dammam' ? 'دمام' : $toCity);
            $tripPricing = $this->resolveDriverTripPricing($trip);
            $price = (float) $tripPricing['driver_price'];
            $distInfo = $this->resolveTripDistance(null, $trip);
            $dist = $distInfo['distance'];
            $custInfo = $this->resolveCustomerDisplayName(null, $trip);
            $truckType = $trip->truckType ? $trip->truckType->name_en : 'Flatbed';
            $truckTypeAr = ($trip->truckType && $trip->truckType->name_ar) ? $trip->truckType->name_ar : ($truckType === 'Flatbed' ? 'سطحة' : $truckType);
            $truckTypeUr = ($trip->truckType && $trip->truckType->name_ur) ? $trip->truckType->name_ur : ($truckType === 'Flatbed' ? 'فلیٹ بیڈ' : $truckType);

            $list[] = [
                'id'                  => 'TRP-' . $trip->id,
                'trip_id'             => $trip->id,
                'order_id'            => null,
                'order_number'        => null,
                'status_tag'          => 'Completed',
                'order_status'        => 'delivered',
                'posted_ago'          => $trip->updated_at ? 'Delivered ' . $trip->updated_at->diffForHumans() : 'Delivered',
                'has_unread_dot'      => false,
                'from_city'           => $fromCity,
                'from_city_en'        => $fromCity,
                'from_city_ar'        => $fromCityAr,
                'from_city_ur'        => $fromCityUr,
                'to_city'             => $toCity,
                'to_city_en'          => $toCity,
                'to_city_ar'          => $toCityAr,
                'to_city_ur'          => $toCityUr,
                'price_kwd'           => $price,
                'formatted_price'     => 'KWD ' . number_format($price, 0),
                'loading_date'        => $trip->updated_at ? date('d M, H:i', strtotime($trip->updated_at)) : 'Delivered',
                'total_weight'        => $this->formatWeightTons(null, $trip->total_weight_ton ? (float) $trip->total_weight_ton : null, 20.0, true),
                'truck_type'          => $truckType,
                'truck_type_en'       => $truckType,
                'truck_type_ar'       => $truckTypeAr,
                'truck_type_ur'       => $truckTypeUr,
                'note'                => 'Completed delivery',
                'cargo_type'          => 'General cargo',
                'cargo_type_en'       => 'General cargo',
                'cargo_type_ar'       => 'بضائع عامة',
                'cargo_type_ur'       => 'عام سامان',
                'distance'            => $dist,
                'distance_km'         => $distInfo['km'],
                'category'            => 'completed',
                'state'               => 'completed',
                'receiver_name'       => null,
                'customer_name'       => $custInfo['display_name'],
                'driver_payment_type' => $tripPricing['payment_type'],
                'driver_payout_label' => $tripPricing['payout_label'],
                'has_pod'             => ProofOfDelivery::where('scheduled_trip_id', $trip->id)->where('driver_id', $driverId)->exists(),
            ];
        }

        // 4. Delivered general shipments assigned to this driver
        $deliveredShipments = Shipment::with([
            'pickupCity',
            'dropoffCity',
            'truckType',
            'shipmentType',
            'customer.companyProfile',
        ])
            ->where('driver_id', $driverId)
            ->where('status', 'delivered')
            ->latest('updated_at')
            ->get();

        foreach ($deliveredShipments as $sh) {
            $fromCity = $sh->pickupCity ? ($sh->pickupCity->name_en ?: $sh->pickupCity->name_ar) : '';
            $fromCityAr = $sh->pickupCity ? ($sh->pickupCity->name_ar ?: $fromCity) : $fromCity;
            $fromCityUr = $sh->pickupCity ? ($sh->pickupCity->name_ur ?: $fromCity) : $fromCity;
            $toCity = $sh->dropoffCity ? ($sh->dropoffCity->name_en ?: $sh->dropoffCity->name_ar) : '';
            $toCityAr = $sh->dropoffCity ? ($sh->dropoffCity->name_ar ?: $toCity) : $toCity;
            $toCityUr = $sh->dropoffCity ? ($sh->dropoffCity->name_ur ?: $toCity) : $toCity;
            $price = (float) ($sh->driver_cost ?: $sh->initial_price ?: 0);
            $distInfo = $this->resolveTripDistance(null, null, $sh);
            $custInfo = $this->resolveCustomerDisplayName(null, null, $sh);
            $truckType = $sh->truckType ? $sh->truckType->name_en : '';
            $truckTypeAr = $sh->truckType ? ($sh->truckType->name_ar ?: $truckType) : $truckType;
            $truckTypeUr = $sh->truckType ? ($sh->truckType->name_ur ?: $truckType) : $truckType;
            $cargoType = $sh->shipmentType ? $sh->shipmentType->name_en : ($sh->shipment_name ?: 'General Cargo');
            $cargoTypeAr = $sh->shipmentType ? ($sh->shipmentType->name_ar ?: $cargoType) : ($sh->shipment_name ?: 'بضائع عامة');
            $cargoTypeUr = $sh->shipmentType ? ($sh->shipmentType->name_ur ?: $cargoType) : ($sh->shipment_name ?: 'عام سامان');

            $list[] = [
                'id'                  => 'SHP-' . $sh->id,
                'trip_id'             => null,
                'order_id'            => null,
                'order_number'        => $sh->tracking_number ?: ('SHP-' . $sh->id),
                'status_tag'          => 'Completed',
                'order_status'        => 'delivered',
                'posted_ago'          => $sh->updated_at ? 'Delivered ' . $sh->updated_at->diffForHumans() : 'Delivered',
                'has_unread_dot'      => false,
                'from_city'           => $fromCity,
                'from_city_en'        => $fromCity,
                'from_city_ar'        => $fromCityAr,
                'from_city_ur'        => $fromCityUr,
                'to_city'             => $toCity,
                'to_city_en'          => $toCity,
                'to_city_ar'          => $toCityAr,
                'to_city_ur'          => $toCityUr,
                'price_kwd'           => $price,
                'formatted_price'     => 'KWD ' . number_format($price, 0),
                'loading_date'        => $sh->updated_at ? date('d M, H:i', strtotime($sh->updated_at)) : 'Delivered',
                'total_weight'        => '',
                'truck_type'          => $truckType,
                'truck_type_en'       => $truckType,
                'truck_type_ar'       => $truckTypeAr,
                'truck_type_ur'       => $truckTypeUr,
                'note'                => 'Completed delivery',
                'cargo_type'          => $cargoType,
                'cargo_type_en'       => $cargoType,
                'cargo_type_ar'       => $cargoTypeAr,
                'cargo_type_ur'       => $cargoTypeUr,
                'distance'            => $distInfo['distance'],
                'distance_km'         => $distInfo['km'],
                'category'            => 'completed',
                'state'               => 'completed',
                'receiver_name'       => null,
                'customer_name'       => $custInfo['display_name'],
                'driver_payment_type' => 'full_after',
                'driver_payout_label' => '100% upon delivery completion',
                'has_pod'             => ProofOfDelivery::where('shipment_id', $sh->id)->where('driver_id', $driverId)->exists(),
            ];
        }

        return $list;
    }

    /**
     * Get all available trip requests / invitations for the driver.
     */
    public function tripRequests(Request $request)
    {
        $driverId = (int) $this->resolveDriverId($request);
        $countryFilter = $this->resolveDriverCountryFilter($request);
        [$driverTruckTypeId, $driverTruckSubTypeId] = $this->resolveDriverTruckFilters($driverId);
        $buckets = $this->getDriverRequestBuckets($driverId, $countryFilter);
        $invitations = $buckets['invitations'];
        $matchingOrders = $buckets['matchingOrders'];
        $matchingTrips = $buckets['matchingTrips'];

        $items = [];
        $seenTripIds = [];

        foreach ($invitations as $inv) {
            $trip = $inv->scheduledTrip;
            $order = $inv->scheduledTripOrder;
            if (!$trip && !$order) continue;

            if ($trip) {
                $seenTripIds[] = $trip->id;
            }

            $originCityModel = ($order && $order->pickupCity) ? $order->pickupCity : ($trip && $trip->route ? $trip->route->originCity : null);
            $originCity = $originCityModel ? $originCityModel->name_en : 'Kuwait City';
            $originCityAr = $originCityModel ? ($originCityModel->name_ar ?: $originCity) : 'مدينة الكويت';
            $originCityUr = $originCityModel ? ($originCityModel->name_ur ?: $originCity) : 'کویت سٹی';

            $destCityModel = ($order && $order->dropoffCity) ? $order->dropoffCity : ($trip && $trip->route ? $trip->route->destinationCity : null);
            $destCity = $destCityModel ? $destCityModel->name_en : 'Dammam';
            $destCityAr = $destCityModel ? ($destCityModel->name_ar ?: $destCity) : 'الدمام';
            $destCityUr = $destCityModel ? ($destCityModel->name_ur ?: $destCity) : 'دمام';

            $originCountryModel = ($order && $order->pickupCountry) ? $order->pickupCountry : ($trip && $trip->route ? $trip->route->originCountry : null);
            $originCountryName = $originCountryModel ? $originCountryModel->name_en : 'Kuwait';
            $originCountryAr = $originCountryModel ? ($originCountryModel->name_ar ?: $originCountryName) : 'الكويت';
            $originCountryUr = $originCountryModel ? ($originCountryModel->name_ur ?: $originCountryName) : 'کویت';

            $destCountryModel = ($order && $order->dropoffCountry) ? $order->dropoffCountry : ($trip && $trip->route ? $trip->route->destinationCountry : null);
            $destCountryName = $destCountryModel ? $destCountryModel->name_en : 'Saudi Arabia';
            $destCountryAr = $destCountryModel ? ($destCountryModel->name_ar ?: $destCountryName) : 'المملكة العربية السعودية';
            $destCountryUr = $destCountryModel ? ($destCountryModel->name_ur ?: $destCountryName) : 'سعودی عرب';

            // Strictly separate driver per-truck payout ONLY! Never customer total_price.
            $pricing = $this->resolveDriverTripPricing($trip, $order, $inv);
            $fleet = $this->getOrderFleetStats($order, $trip);
            $price = (float) $pricing['driver_price'];

            $weight     = $this->formatWeightTons(
                ($order && $order->weight) ? (float) $order->weight : null,
                ($trip && $trip->total_weight_ton) ? (float) $trip->total_weight_ton : null,
                20.0,
                true
            );

            $truckModel = ($order && $order->truckType) ? $order->truckType : ($trip ? $trip->truckType : null);
            $truckType = $truckModel ? $truckModel->name_en : 'Flatbed';
            $truckTypeAr = $truckModel ? ($truckModel->name_ar ?: $truckType) : 'سطحة';
            $truckTypeUr = $truckModel ? ($truckModel->name_ur ?: $truckType) : 'فلیٹ بیڈ';

            $cargoModel = ($order && $order->shipmentType) ? $order->shipmentType : ($trip ? $trip->shipmentType : null);
            $cargoType = $cargoModel ? $cargoModel->name_en : 'General cargo';
            $cargoTypeAr = $cargoModel ? ($cargoModel->name_ar ?: $cargoType) : 'بضائع عامة';
            $cargoTypeUr = $cargoModel ? ($cargoModel->name_ur ?: $cargoType) : 'عام سامان';

            $distInfo   = $this->resolveTripDistance($order, $trip);
            $distance   = $distInfo['distance'];

            $dateStr    = $order && $order->loading_date
                ? date('d M', strtotime($order->loading_date)) . ($order->loading_time ? ', ' . substr($order->loading_time, 0, 5) : '')
                : ($trip && $trip->trip_date ? date('d M', strtotime($trip->trip_date)) . ($trip->trip_time ? ', ' . substr($trip->trip_time, 0, 5) : '') : '');

            $note       = $order && $order->notes ? $order->notes : ($trip && $trip->notes ? $trip->notes : '');

            $tripDateTimestamp = $order && $order->loading_date 
                ? strtotime($order->loading_date) 
                : ($trip && $trip->trip_date ? strtotime($trip->trip_date) : time());

            $category = ($tripDateTimestamp > strtotime('today 23:59:59')) ? 'upcoming' : 'today';
            $statusTag = ($category === 'upcoming') ? 'Upcoming' : 'New';

            $invWin = $this->resolveDriverOfferWindow($driverId, 'inv_' . $inv->id, $inv->created_at, true);
            if ($invWin['is_expired']) {
                continue;
            }

            $isDirectCustomerInvite = ($inv->invited_by ?? null) === 'customer';
            $invCustomerName = null;
            if ($order && $order->customer) {
                $invCustomerName = optional($order->customer->companyProfile)->company_name
                    ?: trim(($order->customer->fname ?? '') . ' ' . ($order->customer->lname ?? ''));
            }

            $items[] = [
                'id'                        => $isDirectCustomerInvite ? ('inv_' . $inv->id) : (string) $inv->id,
                'trip_id'                   => (string) ($trip ? $trip->id : ($order ? $order->scheduled_trip_id : '')),
                'order_number'              => $order ? $order->order_number : null,
                'status_tag'                => $statusTag,
                'is_direct_customer_invite' => $isDirectCustomerInvite,
                'customer_name'             => $invCustomerName,
                'posted_ago'           => 'Posted ' . $invWin['offered_at']->diffForHumans(null, true) . ' ago',
                'offered_at'           => $invWin['offered_at']->toIso8601String(),
                'expires_at'           => $invWin['expires_at']->toIso8601String(),
                'remaining_seconds'    => $invWin['remaining_seconds'],
                'is_expired'           => $invWin['is_expired'],
                'has_unread_dot'       => true,
                'from_city'            => $originCity,
                'from_city_en'         => $originCity,
                'from_city_ar'         => $originCityAr,
                'from_city_ur'         => $originCityUr,
                'to_city'              => $destCity,
                'to_city_en'           => $destCity,
                'to_city_ar'           => $destCityAr,
                'to_city_ur'           => $destCityUr,
                'from_country'         => $originCountryName,
                'from_country_en'      => $originCountryName,
                'from_country_ar'      => $originCountryAr,
                'from_country_ur'      => $originCountryUr,
                'to_country'           => $destCountryName,
                'to_country_en'        => $destCountryName,
                'to_country_ar'        => $destCountryAr,
                'to_country_ur'        => $destCountryUr,
                'origin_country'       => $originCountryName,
                'origin_country_en'    => $originCountryName,
                'origin_country_ar'    => $originCountryAr,
                'origin_country_ur'    => $originCountryUr,
                'destination_country'  => $destCountryName,
                'destination_country_en' => $destCountryName,
                'destination_country_ar' => $destCountryAr,
                'destination_country_ur' => $destCountryUr,
                'price_kwd'            => $price,
                'loading_date'         => $dateStr,
                'total_weight'         => $weight,
                'truck_type'           => $truckType,
                'truck_type_en'        => $truckType,
                'truck_type_ar'        => $truckTypeAr,
                'truck_type_ur'        => $truckTypeUr,
                'note'                 => $note,
                'note_en'              => TripTranslationHelper::trilingual($note)['en'],
                'note_ar'              => TripTranslationHelper::trilingual($note)['ar'],
                'note_ur'              => TripTranslationHelper::trilingual($note)['ur'],
                'cargo_type'           => $cargoType,
                'cargo_type_en'        => $cargoType,
                'cargo_type_ar'        => $cargoTypeAr,
                'cargo_type_ur'        => $cargoTypeUr,
                'distance'             => $distance,
                'category'             => $category,
                'state'                => 'pending',
                'token'                => $inv->token,
                'requested_trucks'     => 1,
                'fleet_required'       => $fleet['required'],
                'fleet_accepted'       => $fleet['accepted'],
                'fleet_remaining'      => $fleet['remaining'],
                'driver_payment_type'  => $pricing['payment_type'],
                'driver_payout_label'  => $pricing['payout_label'],
            ];
        }

        // Add matching new customer orders that don't yet have a driver invitation
        foreach ($matchingOrders as $ord) {
            $trip = $ord->scheduledTrip;
            if ($trip) {
                $seenTripIds[] = $trip->id;
            }

            $originCityModel = $ord->pickupCity ?: ($trip && $trip->route ? $trip->route->originCity : null);
            $originCity = $originCityModel ? ($originCityModel->name_en ?: $originCityModel->name_ar) : 'Kuwait City';
            $originCityAr = $originCityModel ? ($originCityModel->name_ar ?: $originCity) : 'مدينة الكويت';
            $originCityUr = $originCityModel ? ($originCityModel->name_ur ?: $originCity) : 'کویت سٹی';

            $destCityModel = $ord->dropoffCity ?: ($trip && $trip->route ? $trip->route->destinationCity : null);
            $destCity = $destCityModel ? ($destCityModel->name_en ?: $destCityModel->name_ar) : 'Dammam';
            $destCityAr = $destCityModel ? ($destCityModel->name_ar ?: $destCity) : 'الدمام';
            $destCityUr = $destCityModel ? ($destCityModel->name_ur ?: $destCity) : 'دمام';

            [, $ordOriginCountry] = $this->resolveOrderOriginCountry($ord);
            $originCountryName = $ordOriginCountry ? $ordOriginCountry->name_en : 'Kuwait';
            $originCountryAr = $ordOriginCountry ? ($ordOriginCountry->name_ar ?: $originCountryName) : 'الكويت';
            $originCountryUr = $ordOriginCountry ? ($ordOriginCountry->name_ur ?: $originCountryName) : 'کویت';

            $destCountryModel = $ord->dropoffCountry ?: ($trip && $trip->route ? $trip->route->destinationCountry : null);
            $destCountryName = $destCountryModel ? $destCountryModel->name_en : 'Saudi Arabia';
            $destCountryAr = $destCountryModel ? ($destCountryModel->name_ar ?: $destCountryName) : 'المملكة العربية السعودية';
            $destCountryUr = $destCountryModel ? ($destCountryModel->name_ur ?: $destCountryName) : 'سعودی عرب';

            $pricing = $this->resolveDriverTripPricing($trip, $ord);
            $fleet = $this->getOrderFleetStats($ord, $trip);
            $price = (float) $pricing['driver_price'];
            $weight = $this->formatWeightTons(
                $ord->weight ? (float) $ord->weight : null,
                ($trip && $trip->total_weight_ton) ? (float) $trip->total_weight_ton : null,
                20.0,
                true
            );
            $truckModel = $ord->truckType ?: ($trip ? $trip->truckType : null);
            $truckType = $truckModel ? $truckModel->name_en : 'Truck';
            $truckTypeAr = $truckModel ? ($truckModel->name_ar ?: $truckType) : 'شاحنة';
            $truckTypeUr = $truckModel ? ($truckModel->name_ur ?: $truckType) : 'ٹرک';
            $cargoModel = $ord->shipmentType ?: ($trip ? $trip->shipmentType : null);
            $cargoType = $cargoModel ? $cargoModel->name_en : 'General cargo';
            $cargoTypeAr = $cargoModel ? ($cargoModel->name_ar ?: $cargoType) : 'بضائع عامة';
            $cargoTypeUr = $cargoModel ? ($cargoModel->name_ur ?: $cargoType) : 'عام سامان';
            $distInfo = $this->resolveTripDistance($ord, $trip);
            $distance = $distInfo['distance'];
            $dateStr = $ord->loading_date
                ? date('d M', strtotime($ord->loading_date)) . ($ord->loading_time ? ', ' . substr($ord->loading_time, 0, 5) : '')
                : ($trip && $trip->trip_date ? date('d M', strtotime($trip->trip_date)) . ($trip->trip_time ? ', ' . substr($trip->trip_time, 0, 5) : '') : '');
            $note = $ord->notes ?: ($ord->goods_description ?: ($trip && $trip->notes ? $trip->notes : ''));
            $tripDateTimestamp = $ord->loading_date
                ? strtotime($ord->loading_date)
                : ($trip && $trip->trip_date ? strtotime($trip->trip_date) : time());
            $category = ($tripDateTimestamp > strtotime('today 23:59:59')) ? 'upcoming' : 'today';
            $statusTag = ($category === 'upcoming') ? 'Upcoming' : 'New';

            $ordExplicitExp = !empty($ord->offer_expires_at) ? $ord->offer_expires_at : null;
            $ordWin = $this->resolveDriverOfferWindow($driverId, 'order_' . $ord->id, $ord->created_at, false, $ordExplicitExp);
            if ($ordWin['is_expired']) {
                continue;
            }

            $items[] = [
                'id'                   => 'order_' . $ord->id,
                'trip_id'              => (string) ($trip ? $trip->id : $ord->scheduled_trip_id),
                'order_number'         => $ord->order_number,
                'status_tag'           => $fleet['required'] > 1 ? "{$fleet['remaining']} left" : $statusTag,
                'posted_ago'           => 'Posted ' . $ordWin['offered_at']->diffForHumans(null, true) . ' ago',
                'offered_at'           => $ordWin['offered_at']->toIso8601String(),
                'expires_at'           => $ordWin['expires_at']->toIso8601String(),
                'remaining_seconds'    => $ordWin['remaining_seconds'],
                'is_expired'           => $ordWin['is_expired'],
                'has_unread_dot'       => true,
                'from_city'            => $originCity,
                'from_city_en'         => $originCity,
                'from_city_ar'         => $originCityAr,
                'from_city_ur'         => $originCityUr,
                'to_city'              => $destCity,
                'to_city_en'           => $destCity,
                'to_city_ar'           => $destCityAr,
                'to_city_ur'           => $destCityUr,
                'from_country'         => $originCountryName,
                'from_country_en'      => $originCountryName,
                'from_country_ar'      => $originCountryAr,
                'from_country_ur'      => $originCountryUr,
                'to_country'           => $destCountryName,
                'to_country_en'        => $destCountryName,
                'to_country_ar'        => $destCountryAr,
                'to_country_ur'        => $destCountryUr,
                'origin_country'       => $originCountryName,
                'origin_country_en'    => $originCountryName,
                'origin_country_ar'    => $originCountryAr,
                'origin_country_ur'    => $originCountryUr,
                'destination_country'  => $destCountryName,
                'destination_country_en' => $destCountryName,
                'destination_country_ar' => $destCountryAr,
                'destination_country_ur' => $destCountryUr,
                'price_kwd'            => $price,
                'loading_date'         => $dateStr,
                'total_weight'         => $weight,
                'truck_type'           => $truckType,
                'truck_type_en'        => $truckType,
                'truck_type_ar'        => $truckTypeAr,
                'truck_type_ur'        => $truckTypeUr,
                'note'                 => $note,
                'note_en'              => TripTranslationHelper::trilingual($note)['en'],
                'note_ar'              => TripTranslationHelper::trilingual($note)['ar'],
                'note_ur'              => TripTranslationHelper::trilingual($note)['ur'],
                'cargo_type'           => $cargoType,
                'cargo_type_en'        => $cargoType,
                'cargo_type_ar'        => $cargoTypeAr,
                'cargo_type_ur'        => $cargoTypeUr,
                'distance'             => $distance,
                'category'             => $category,
                'requested_trucks'     => 1,
                'fleet_required'       => $fleet['required'],
                'fleet_accepted'       => $fleet['accepted'],
                'fleet_remaining'      => $fleet['remaining'],
                'driver_payment_type'  => $pricing['payment_type'],
                'driver_payout_label'  => $pricing['payout_label'],
                'state'                => 'pending',
                'token'                => null,
            ];
        }

        // Add matching scheduled trips that are not yet in items
        foreach ($matchingTrips as $trip) {
            if (in_array($trip->id, $seenTripIds)) {
                continue;
            }
            $seenTripIds[] = $trip->id;

            $originCityModel = $trip->route ? $trip->route->originCity : null;
            $originCity = $originCityModel ? $originCityModel->name_en : 'Kuwait City';
            $originCityAr = $originCityModel ? ($originCityModel->name_ar ?: $originCity) : 'مدينة الكويت';
            $originCityUr = $originCityModel ? ($originCityModel->name_ur ?: $originCity) : 'کویت سٹی';

            $destCityModel = $trip->route ? $trip->route->destinationCity : null;
            $destCity = $destCityModel ? $destCityModel->name_en : 'Dubai';
            $destCityAr = $destCityModel ? ($destCityModel->name_ar ?: $destCity) : 'دبي';
            $destCityUr = $destCityModel ? ($destCityModel->name_ur ?: $destCity) : 'دبئی';

            $originCountryModel = $trip->route ? $trip->route->originCountry : null;
            $originCountryName = $originCountryModel ? $originCountryModel->name_en : 'Kuwait';
            $originCountryAr = $originCountryModel ? ($originCountryModel->name_ar ?: $originCountryName) : 'الكويت';
            $originCountryUr = $originCountryModel ? ($originCountryModel->name_ur ?: $originCountryName) : 'کویت';

            $destCountryModel = $trip->route ? $trip->route->destinationCountry : null;
            $destCountryName = $destCountryModel ? $destCountryModel->name_en : 'UAE';
            $destCountryAr = $destCountryModel ? ($destCountryModel->name_ar ?: $destCountryName) : 'الإمارات';
            $destCountryUr = $destCountryModel ? ($destCountryModel->name_ur ?: $destCountryName) : 'متحدہ عرب امارات';

            $pricing = $this->resolveDriverTripPricing($trip);
            $fleet = $this->getOrderFleetStats(null, $trip);
            $price      = (float) $pricing['driver_price'];
            $weight     = $this->formatWeightTons(null, $trip->total_weight_ton ? (float) $trip->total_weight_ton : null, 25.0, true);
            $truckType  = $trip->truckType ? $trip->truckType->name_en : 'Truck';
            $truckTypeAr = ($trip->truckType && $trip->truckType->name_ar) ? $trip->truckType->name_ar : ($truckType === 'Truck' ? 'شاحنة' : $truckType);
            $truckTypeUr = ($trip->truckType && $trip->truckType->name_ur) ? $trip->truckType->name_ur : ($truckType === 'Truck' ? 'ٹرک' : $truckType);
            $cargoType  = $trip->shipmentType ? $trip->shipmentType->name_en : 'General cargo';
            $cargoTypeAr = ($trip->shipmentType && $trip->shipmentType->name_ar) ? $trip->shipmentType->name_ar : 'بضائع عامة';
            $cargoTypeUr = ($trip->shipmentType && $trip->shipmentType->name_ur) ? $trip->shipmentType->name_ur : 'عام سامان';
            $distInfo   = $this->resolveTripDistance(null, $trip);
            $distance   = $distInfo['distance'];
            $dateStr    = $trip->trip_date
                ? date('d M', strtotime($trip->trip_date)) . ($trip->trip_time ? ', ' . substr($trip->trip_time, 0, 5) : '')
                : '';
            $note       = $trip->notes ?: '';
            $tripDateTimestamp = $trip->trip_date ? strtotime($trip->trip_date) : time();
            $category = ($tripDateTimestamp > strtotime('today 23:59:59')) ? 'upcoming' : 'today';
            $statusTag = $fleet['required'] > 1 ? "{$fleet['remaining']} left" : (($category === 'upcoming') ? 'Upcoming' : 'New');

            $tripWin = $this->resolveDriverOfferWindow($driverId, 'trip_' . $trip->id, $trip->created_at, false);
            if ($tripWin['is_expired']) {
                continue;
            }

            $items[] = [
                'id'                   => 'trip_' . $trip->id,
                'trip_id'              => (string) $trip->id,
                'order_number'         => null,
                'status_tag'           => $statusTag,
                'posted_ago'           => 'Posted ' . $tripWin['offered_at']->diffForHumans(null, true) . ' ago',
                'offered_at'           => $tripWin['offered_at']->toIso8601String(),
                'expires_at'           => $tripWin['expires_at']->toIso8601String(),
                'remaining_seconds'    => $tripWin['remaining_seconds'],
                'is_expired'           => $tripWin['is_expired'],
                'has_unread_dot'       => true,
                'from_city'            => $originCity,
                'from_city_en'         => $originCity,
                'from_city_ar'         => $originCityAr,
                'from_city_ur'         => $originCityUr,
                'to_city'              => $destCity,
                'to_city_en'           => $destCity,
                'to_city_ar'           => $destCityAr,
                'to_city_ur'           => $destCityUr,
                'from_country'         => $originCountryName,
                'from_country_en'      => $originCountryName,
                'from_country_ar'      => $originCountryAr,
                'from_country_ur'      => $originCountryUr,
                'to_country'           => $destCountryName,
                'to_country_en'        => $destCountryName,
                'to_country_ar'        => $destCountryAr,
                'to_country_ur'        => $destCountryUr,
                'origin_country'       => $originCountryName,
                'origin_country_en'    => $originCountryName,
                'origin_country_ar'    => $originCountryAr,
                'origin_country_ur'    => $originCountryUr,
                'destination_country'  => $destCountryName,
                'destination_country_en' => $destCountryName,
                'destination_country_ar' => $destCountryAr,
                'destination_country_ur' => $destCountryUr,
                'price_kwd'            => $price,
                'loading_date'         => $dateStr,
                'total_weight'         => $weight,
                'truck_type'           => $truckType,
                'truck_type_en'        => $truckType,
                'truck_type_ar'        => $truckTypeAr,
                'truck_type_ur'        => $truckTypeUr,
                'note'                 => $note,
                'note_en'              => TripTranslationHelper::trilingual($note)['en'],
                'note_ar'              => TripTranslationHelper::trilingual($note)['ar'],
                'note_ur'              => TripTranslationHelper::trilingual($note)['ur'],
                'cargo_type'           => $cargoType,
                'cargo_type_en'        => $cargoType,
                'cargo_type_ar'        => $cargoTypeAr,
                'cargo_type_ur'        => $cargoTypeUr,
                'distance'             => $distance,
                'category'             => $category,
                'state'                => 'pending',
                'token'                => null,
                'requested_trucks'     => 1,
                'fleet_required'       => $fleet['required'],
                'fleet_accepted'       => $fleet['accepted'],
                'fleet_remaining'      => $fleet['remaining'],
                'driver_payment_type'  => $pricing['payment_type'],
                'driver_payout_label'  => $pricing['payout_label'],
            ];
        }

        // 2. Also fetch shipment invitations directly sent to this driver with status 'pending'
        $shipmentInvs = ShipmentDriverInvitation::with([
            'shipment.pickupCountry',
            'shipment.pickupCity.country',
            'shipment.dropoffCountry',
            'shipment.dropoffCity',
            'shipment.truckType',
            'shipment.shipmentType',
        ])
            ->where('driver_id', $driverId)
            ->where('status', 'pending')
            ->latest()
            ->get();

        foreach ($shipmentInvs as $sInv) {
            $sh = $sInv->shipment;
            if (!$sh) continue;
            $shWin = $this->resolveDriverOfferWindow($driverId, 'shipment_inv_' . $sInv->id, $sInv->created_at, true);
            if ($shWin['is_expired']) {
                continue;
            }
            if ($driverTruckTypeId && $sh->truck_type_id && (int) $sh->truck_type_id !== (int) $driverTruckTypeId) {
                continue;
            }
            if ($driverTruckSubTypeId && $sh->truck_sub_type_id && (int) $sh->truck_sub_type_id !== (int) $driverTruckSubTypeId) {
                continue;
            }
            [$shCountryId, $shCountry] = $this->resolveShipmentOriginCountry($sh);
            if (!$this->matchesOriginCountry($shCountryId, $shCountry, $countryFilter)) {
                continue;
            }
            $shOriginCountryName = $shCountry ? $shCountry->name_en : 'Kuwait';
            $shOriginCountryAr = $shCountry ? ($shCountry->name_ar ?: $shOriginCountryName) : 'الكويت';
            $shOriginCountryUr = $shCountry ? ($shCountry->name_ur ?: $shOriginCountryName) : 'کویت';
            $shDestCountryName = $sh->dropoffCountry ? $sh->dropoffCountry->name_en : 'Saudi Arabia';
            $shDestCountryAr = ($sh->dropoffCountry && $sh->dropoffCountry->name_ar) ? $sh->dropoffCountry->name_ar : 'المملكة العربية السعودية';
            $shDestCountryUr = ($sh->dropoffCountry && $sh->dropoffCountry->name_ur) ? $sh->dropoffCountry->name_ur : 'سعودی عرب';
            $shFromCity = $sh->pickupCity ? $sh->pickupCity->name_en : 'Kuwait City';
            $shFromCityAr = ($sh->pickupCity && $sh->pickupCity->name_ar) ? $sh->pickupCity->name_ar : 'مدينة الكويت';
            $shFromCityUr = ($sh->pickupCity && $sh->pickupCity->name_ur) ? $sh->pickupCity->name_ur : 'کویت سٹی';
            $shToCity = $sh->dropoffCity ? $sh->dropoffCity->name_en : 'Dammam';
            $shToCityAr = ($sh->dropoffCity && $sh->dropoffCity->name_ar) ? $sh->dropoffCity->name_ar : 'الدمام';
            $shToCityUr = ($sh->dropoffCity && $sh->dropoffCity->name_ur) ? $sh->dropoffCity->name_ur : 'دمام';
            $shTruckType = $sh->truckType ? $sh->truckType->name_en : 'Flatbed';
            $shTruckTypeAr = ($sh->truckType && $sh->truckType->name_ar) ? $sh->truckType->name_ar : 'سطحة';
            $shTruckTypeUr = ($sh->truckType && $sh->truckType->name_ur) ? $sh->truckType->name_ur : 'فلیٹ بیڈ';
            $shCargoType = $sh->shipmentType ? $sh->shipmentType->name_en : 'General cargo';
            $shCargoTypeAr = ($sh->shipmentType && $sh->shipmentType->name_ar) ? $sh->shipmentType->name_ar : 'بضائع عامة';
            $shCargoTypeUr = ($sh->shipmentType && $sh->shipmentType->name_ur) ? $sh->shipmentType->name_ur : 'عام سامان';
            $shDistInfo = $this->resolveTripDistance(null, null, $sh);
            $items[] = [
                'id'                   => 'shipment_inv_' . $sInv->id,
                'trip_id'              => (string) $sh->id,
                'status_tag'           => 'New',
                'posted_ago'           => 'Posted ' . $shWin['offered_at']->diffForHumans(null, true) . ' ago',
                'offered_at'           => $shWin['offered_at']->toIso8601String(),
                'expires_at'           => $shWin['expires_at']->toIso8601String(),
                'remaining_seconds'    => $shWin['remaining_seconds'],
                'is_expired'           => $shWin['is_expired'],
                'has_unread_dot'       => true,
                'from_city'            => $shFromCity,
                'from_city_ar'         => $shFromCityAr,
                'from_city_ur'         => $shFromCityUr,
                'to_city'              => $shToCity,
                'to_city_ar'           => $shToCityAr,
                'to_city_ur'           => $shToCityUr,
                'from_country'         => $shOriginCountryName,
                'from_country_ar'      => $shOriginCountryAr,
                'from_country_ur'      => $shOriginCountryUr,
                'to_country'           => $shDestCountryName,
                'to_country_ar'        => $shDestCountryAr,
                'to_country_ur'        => $shDestCountryUr,
                'origin_country'       => $shOriginCountryName,
                'origin_country_ar'    => $shOriginCountryAr,
                'origin_country_ur'    => $shOriginCountryUr,
                'destination_country'  => $shDestCountryName,
                'destination_country_ar' => $shDestCountryAr,
                'destination_country_ur' => $shDestCountryUr,
                'price_kwd'            => floatval($sInv->offered_price > 0 ? $sInv->offered_price : $sh->total_cost),
                'loading_date'         => $sh->pickup_date ? date('d M, H:i', strtotime($sh->pickup_date)) : '',
                'total_weight'         => $this->formatWeightTons(null, $sh->weight_ton ? (float) $sh->weight_ton : null, 20.0, true),
                'truck_type'           => $shTruckType,
                'truck_type_ar'        => $shTruckTypeAr,
                'truck_type_ur'        => $shTruckTypeUr,
                'note'                 => $sh->special_instructions ?: '',
                'note_en'              => TripTranslationHelper::trilingual($sh->special_instructions ?: '')['en'],
                'note_ar'              => TripTranslationHelper::trilingual($sh->special_instructions ?: '')['ar'],
                'note_ur'              => TripTranslationHelper::trilingual($sh->special_instructions ?: '')['ur'],
                'cargo_type'           => $shCargoType,
                'cargo_type_ar'        => $shCargoTypeAr,
                'cargo_type_ur'        => $shCargoTypeUr,
                'distance'             => $shDistInfo['distance'],
                'distance_km'          => $shDistInfo['km'],
                'category'             => 'today',
                'state'                => 'pending',
                'token'                => $sInv->token,
            ];
        }

        return response()->json([
            'status'  => true,
            'message' => 'Trip requests retrieved successfully',
            'data'    => $items
        ], 200);
    }

    /**
     * Get single trip request details.
     */
    public function tripDetails(Request $request, $id)
    {
        $cleanId = trim(preg_replace('/^#?(SL-|TRP-|trip_)/i', '', (string) $id));
        $user = $request->user();
        $driverId = null;
        if ($user && $user->role === 'driver') {
            $driverId = $user->id;
        } elseif ($request->filled('driver_id')) {
            $driverId = $request->driver_id;
        } elseif ($request->filled('client_code')) {
            $found = User::where('client_code', $request->client_code)->first();
            if ($found) {
                $driverId = $found->id;
            }
        }
        if (!$driverId) {
            $driverId = 18;
        }

        // Handle direct shipment invitations (shipment_inv_{id})
        if (str_starts_with($cleanId, 'shipment_inv_')) {
            $sInvId = (int) str_replace('shipment_inv_', '', $cleanId);
            $sInv = ShipmentDriverInvitation::with([
                'shipment.originCountry',
                'shipment.originCity',
                'shipment.destinationCountry',
                'shipment.destinationCity',
                'shipment.truckType',
                'shipment.truckSubType',
                'shipment.shipmentType',
                'shipment.shipmentNature',
                'shipment.customer.companyProfile',
            ])->find($sInvId);

            if ($sInv && $sInv->shipment) {
                $sh = $sInv->shipment;
                $sOriginCity = $sh->originCity ? $sh->originCity->name_en : 'Kuwait City';
                $sOriginCityAr = ($sh->originCity && $sh->originCity->name_ar) ? $sh->originCity->name_ar : 'مدينة الكويت';
                $sOriginCityUr = ($sh->originCity && $sh->originCity->name_ur) ? $sh->originCity->name_ur : 'کویت سٹی';
                $sDestCity = $sh->destinationCity ? $sh->destinationCity->name_en : 'Dammam';
                $sDestCityAr = ($sh->destinationCity && $sh->destinationCity->name_ar) ? $sh->destinationCity->name_ar : 'الدمام';
                $sDestCityUr = ($sh->destinationCity && $sh->destinationCity->name_ur) ? $sh->destinationCity->name_ur : 'دمام';
                $sOriginCountry = $sh->originCountry ? $sh->originCountry->name_en : 'Kuwait';
                $sOriginCountryAr = ($sh->originCountry && $sh->originCountry->name_ar) ? $sh->originCountry->name_ar : 'الكويت';
                $sOriginCountryUr = ($sh->originCountry && $sh->originCountry->name_ur) ? $sh->originCountry->name_ur : 'کویت';
                $sDestCountry = $sh->destinationCountry ? $sh->destinationCountry->name_en : 'Kuwait';
                $sDestCountryAr = ($sh->destinationCountry && $sh->destinationCountry->name_ar) ? $sh->destinationCountry->name_ar : 'الكويت';
                $sDestCountryUr = ($sh->destinationCountry && $sh->destinationCountry->name_ur) ? $sh->destinationCountry->name_ur : 'کویت';
                $sCargoType = $sh->shipmentType ? $sh->shipmentType->name_en : 'General cargo';
                $sCargoTypeAr = ($sh->shipmentType && $sh->shipmentType->name_ar) ? $sh->shipmentType->name_ar : 'بضائع عامة';
                $sCargoTypeUr = ($sh->shipmentType && $sh->shipmentType->name_ur) ? $sh->shipmentType->name_ur : 'عام سامان';
                $sCargoNature = $sh->shipmentNature ? $sh->shipmentNature->name_en : 'General';
                $sCargoNatureAr = ($sh->shipmentNature && $sh->shipmentNature->name_ar) ? $sh->shipmentNature->name_ar : 'عام';
                $sCargoNatureUr = ($sh->shipmentNature && $sh->shipmentNature->name_ur) ? $sh->shipmentNature->name_ur : 'عام';
                $sTruckType = $sh->truckType ? $sh->truckType->name_en : 'Truck';
                $sTruckTypeAr = ($sh->truckType && $sh->truckType->name_ar) ? $sh->truckType->name_ar : 'شاحنة';
                $sTruckTypeUr = ($sh->truckType && $sh->truckType->name_ur) ? $sh->truckType->name_ur : 'ٹرک';
                $sTruckSubType = $sh->truckSubType ? $sh->truckSubType->name_en : '';
                $sTruckSubTypeAr = ($sh->truckSubType && $sh->truckSubType->name_ar) ? $sh->truckSubType->name_ar : $sTruckSubType;
                $sTruckSubTypeUr = ($sh->truckSubType && $sh->truckSubType->name_ur) ? $sh->truckSubType->name_ur : $sTruckSubType;
                $sIsIntl = strcasecmp($sOriginCountry, $sDestCountry) !== 0;

                $sPickupTitle = $sOriginCity . ($sOriginCountry ? " ({$sOriginCountry})" : '');
                $sDropoffTitle = $sDestCity . ($sDestCountry ? " ({$sDestCountry})" : '');

                $sCustomer = $sh->customer;
                $sCustomerName = $sCustomer ? trim(($sCustomer->fname ?? '') . ' ' . ($sCustomer->lname ?? '')) : 'Shipper';
                if (empty($sCustomerName)) $sCustomerName = 'Shipper';

                $sDistInfo = $this->resolveTripDistance(null, null, $sh);
                $sInvWin = $this->resolveDriverOfferWindow((int) $driverId, 'shipment_inv_' . $sInv->id, $sInv->created_at, true);

                return response()->json([
                    'status'  => true,
                    'message' => 'Trip details retrieved successfully',
                    'data'    => [
                        'request_id'             => '#SH-' . $sh->id,
                        'id'                     => 'shipment_inv_' . $sInv->id,
                        'order_number'           => null,
                        'trip_id'                => (string) $sh->id,
                        'status'                 => 'New request',
                        'invitation_state'       => $sInv->status ?: 'pending',
                        'posted_ago'             => 'Posted ' . $sInvWin['offered_at']->diffForHumans(null, true) . ' ago',
                        'offered_at'             => $sInvWin['offered_at']->toIso8601String(),
                        'expires_at'             => $sInvWin['expires_at']->toIso8601String(),
                        'remaining_seconds'      => $sInv->status === 'pending' ? $sInvWin['remaining_seconds'] : null,
                        'is_expired'             => $sInv->status === 'pending' ? $sInvWin['is_expired'] : false,
                        'from_city'              => $sOriginCity,
                        'from_city_ar'           => $sOriginCityAr,
                        'from_city_ur'           => $sOriginCityUr,
                        'to_city'                => $sDestCity,
                        'to_city_ar'             => $sDestCityAr,
                        'to_city_ur'             => $sDestCityUr,
                        'origin_country'         => $sOriginCountry,
                        'origin_country_ar'      => $sOriginCountryAr,
                        'origin_country_ur'      => $sOriginCountryUr,
                        'destination_country'    => $sDestCountry,
                        'destination_country_ar' => $sDestCountryAr,
                        'destination_country_ur' => $sDestCountryUr,
                        'is_international'       => $sIsIntl,
                        'route_type'             => $sIsIntl ? 'International Cross-Border' : 'Domestic Route',
                        'trip_value_kwd'         => floatval($sInv->offered_price > 0 ? $sInv->offered_price : ($sh->initial_price ?: 0)),
                        'distance'               => $sDistInfo['distance'],
                        'duration'               => $sDistInfo['duration'],
                        'payout_guarantee'       => 'Guaranteed direct payment processed to your driver wallet upon successful arrival, unloading, and delivery sign-off.',
                        'designated_truck'       => '',
                        'designated_truck_plate' => '',
                        'required_credentials'   => [
                            'Valid Heavy Driving License & National / Resident ID',
                            'Truck Registration (Mulkiya) & Insurance',
                        ],
                        'pickup_title'           => $sPickupTitle,
                        'pickup_address'         => $sh->pickup_address ?: $sPickupTitle,
                        'pickup_area'            => $sh->pickup_area ?: '',
                        'pickup_lat'             => $sh->pickup_lat !== null ? (float) $sh->pickup_lat : null,
                        'pickup_lng'             => $sh->pickup_lng !== null ? (float) $sh->pickup_lng : null,
                        'pickup_time'            => $sh->scheduled_date ? date('D d M Y', strtotime($sh->scheduled_date)) : 'Today',
                        'pickup_time_slot'       => '',
                        'loading_contact_name'   => $sh->loading_contact_name ?: '',
                        'loading_contact_phone'  => $sh->loading_contact_phone ?: '',
                        'pickup_instructions'    => '',
                        'dropoff_title'          => $sDropoffTitle,
                        'dropoff_address'        => $sh->dropoff_address ?: $sDropoffTitle,
                        'dropoff_area'           => $sh->dropoff_area ?: '',
                        'dropoff_lat'            => $sh->dropoff_lat !== null ? (float) $sh->dropoff_lat : null,
                        'dropoff_lng'            => $sh->dropoff_lng !== null ? (float) $sh->dropoff_lng : null,
                        'dropoff_time'           => 'Scheduled arrival',
                        'dropoff_time_slot'      => '',
                        'arrival_contact_name'   => $sh->arrival_contact_name ?: '',
                        'arrival_contact_phone'  => $sh->arrival_contact_phone ?: '',
                        'delivery_instructions'  => '',
                        'shipment_name'          => $sh->shipment_name ?: ('Shipment #' . $sh->id),
                        'cargo_type'             => $sCargoType,
                        'cargo_type_ar'          => $sCargoTypeAr,
                        'cargo_type_ur'          => $sCargoTypeUr,
                        'cargo_nature'           => $sCargoNature,
                        'cargo_nature_ar'        => $sCargoNatureAr,
                        'cargo_nature_ur'        => $sCargoNatureUr,
                        'total_weight'           => $this->formatWeightTons($sh->weight ? (float) $sh->weight : null, $sh->weight_ton ? (float) $sh->weight_ton : null, 20.0, true),
                        'truck_type'             => $sTruckType,
                        'truck_type_ar'          => $sTruckTypeAr,
                        'truck_type_ur'          => $sTruckTypeUr,
                        'truck_sub_type'         => $sTruckSubType,
                        'truck_sub_type_ar'      => $sTruckSubTypeAr,
                        'truck_sub_type_ur'      => $sTruckSubTypeUr,
                        'number_of_trucks'       => 1,
                        'packaging'              => 'Palletised',
                        'dimensions'             => null,
                        'volume'                 => null,
                        'packages_count'         => (int) ($sh->packages_count ?? 1),
                        'is_fragile'             => (bool) $sh->is_fragile,
                        'goods_description'      => $sh->goods_description ?: ($sh->shipment_description ?: ''),
                        'hs_code'                => $sh->hs_code ?: '',
                        'special_equipment'      => [],
                        'customs_clearance'      => false,
                        'instructions'           => $sh->goods_description ?: '',
                        'documents'              => [],
                        'customer_name'          => $sCustomerName,
                        'customer_company'       => ($sCustomer && $sCustomer->companyProfile) ? $sCustomer->companyProfile->company_name : $sCustomerName,
                        'customer_client_code'   => $sCustomer ? ($sCustomer->client_code ?? '') : '',
                        'customer_initials'      => mb_strtoupper(mb_substr($sCustomerName, 0, 2)),
                        'customer_rating'        => 4.9,
                        'customer_trips_count'   => 1,
                        'customer_phone'         => $sCustomer ? ($sCustomer->phone ?? '') : '',
                        'customer_email'         => $sCustomer ? ($sCustomer->email ?? '') : '',
                    ]
                ], 200);
            }
        }

        $trip = null;
        $invitation = null;
        $order = null;

        $eagerRelations = [
            'scheduledTripOrder.customer.companyProfile',
            'scheduledTripOrder.pickupCountry',
            'scheduledTripOrder.pickupCity',
            'scheduledTripOrder.dropoffCountry',
            'scheduledTripOrder.dropoffCity',
            'scheduledTripOrder.truckType',
            'scheduledTripOrder.truckSubType',
            'scheduledTripOrder.shipmentType',
            'scheduledTripOrder.shipmentNature',
            'scheduledTrip.route.originCountry',
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCountry',
            'scheduledTrip.route.destinationCity',
            'scheduledTrip.truckType',
            'scheduledTrip.truckSubType',
            'scheduledTrip.shipmentType',
            'scheduledTrip.shipmentNature',
            'driverTruck.truckType',
            'driverTruck.truckBrand',
            'driverTruck.truckModel',
        ];

        // 0a. Explicit inv_{id} direct invitation lookup
        if (preg_match('/^inv_(\d+)$/i', $cleanId, $im)) {
            $invitation = ScheduledTripDriverInvitation::with($eagerRelations)->find((int) $im[1]);
            if ($invitation) {
                $order = $invitation->scheduledTripOrder;
                $trip = $invitation->scheduledTrip;
            }
        }

        // 0. If explicit order_{id}, ORD-{id}, or STO-... order number is passed, resolve the exact ScheduledTripOrder first
        if (!$invitation && (preg_match('/^(?:order_|ORD-)(\d+)/i', $cleanId, $om) || str_starts_with(strtoupper($cleanId), 'STO-'))) {
            $orderQuery = ScheduledTripOrder::with([
                'customer.companyProfile',
                'pickupCountry',
                'pickupCity.country',
                'dropoffCountry',
                'dropoffCity',
                'truckType',
                'truckSubType',
                'shipmentType',
                'shipmentNature',
                'scheduledTrip.route.originCountry',
                'scheduledTrip.route.originCity',
                'scheduledTrip.route.destinationCountry',
                'scheduledTrip.route.destinationCity',
                'scheduledTrip.truckType',
                'scheduledTrip.truckSubType',
                'scheduledTrip.shipmentType',
                'scheduledTrip.shipmentNature',
            ]);
            $order = isset($om[1])
                ? $orderQuery->find((int) $om[1])
                : $orderQuery->where('order_number', $cleanId)->first();
            if ($order) {
                $trip = $order->scheduledTrip;
                $invitation = ScheduledTripDriverInvitation::with($eagerRelations)
                    ->where('scheduled_trip_order_id', $order->id)
                    ->where('driver_id', $driverId)
                    ->latest()
                    ->first();
            }
        }

        // 1. Try finding by magic link token (if token string)
        if (!$order && (strlen($cleanId) >= 15 || !ctype_digit($cleanId))) {
            $invitation = ScheduledTripDriverInvitation::with($eagerRelations)
                ->where('token', $cleanId)
                ->first();
        }

        // 2. If cleanId is numeric, try finding by invitation ID for this driver first
        if (!$invitation && ctype_digit($cleanId)) {
            $invitation = ScheduledTripDriverInvitation::with($eagerRelations)
                ->where('id', (int) $cleanId)
                ->where('driver_id', $driverId)
                ->first();
        }

        // 3. Try finding by scheduled_trip_id for this driver
        if (!$invitation && ctype_digit($cleanId)) {
            $invitation = ScheduledTripDriverInvitation::with($eagerRelations)
                ->where('scheduled_trip_id', (int) $cleanId)
                ->where('driver_id', $driverId)
                ->where('status', 'pending')
                ->latest()
                ->first();

            if (!$invitation) {
                $invitation = ScheduledTripDriverInvitation::with($eagerRelations)
                    ->where('scheduled_trip_id', (int) $cleanId)
                    ->latest()
                    ->first();
            }
        }

        if ($invitation) {
            $trip = $invitation->scheduledTrip;
            $order = $invitation->scheduledTripOrder;
            if (!$order && $trip) {
                $order = ScheduledTripOrder::with([
                    'customer.companyProfile',
                    'pickupCountry',
                    'pickupCity',
                    'dropoffCountry',
                    'dropoffCity',
                    'truckType',
                    'truckSubType',
                    'shipmentType',
                    'shipmentNature',
                ])->where('scheduled_trip_id', $trip->id)->latest()->first();
            }
        } elseif (!$order) {
            $tripId = ctype_digit($cleanId) ? (int) $cleanId : (int) str_replace('trip_', '', $cleanId);
            $trip = ScheduledTrip::with([
                'route.originCountry',
                'route.originCity',
                'route.destinationCountry',
                'route.destinationCity',
                'truckType',
                'truckSubType',
                'shipmentType',
                'shipmentNature',
            ])->find($tripId);

            if ($trip) {
                $order = ScheduledTripOrder::with([
                    'customer.companyProfile',
                    'pickupCountry',
                    'pickupCity',
                    'dropoffCountry',
                    'dropoffCity',
                    'truckType',
                    'truckSubType',
                    'shipmentType',
                    'shipmentNature',
                ])->where('scheduled_trip_id', $trip->id)->latest()->first();
            }
        }

        if (!$trip && !$order) {
            return response()->json([
                'status'  => false,
                'message' => 'Trip not found'
            ], 404);
        }

        $originCityModel = ($order && $order->pickupCity) ? $order->pickupCity : ($trip && $trip->route ? $trip->route->originCity : null);
        $originCity = $originCityModel ? $originCityModel->name_en : 'Kuwait City';
        $originCityAr = $originCityModel ? ($originCityModel->name_ar ?: $originCity) : 'مدينة الكويت';
        $originCityUr = $originCityModel ? ($originCityModel->name_ur ?: $originCity) : 'کویت سٹی';

        $destCityModel = ($order && $order->dropoffCity) ? $order->dropoffCity : ($trip && $trip->route ? $trip->route->destinationCity : null);
        $destCity = $destCityModel ? $destCityModel->name_en : 'Dammam';
        $destCityAr = $destCityModel ? ($destCityModel->name_ar ?: $destCity) : 'الدمام';
        $destCityUr = $destCityModel ? ($destCityModel->name_ur ?: $destCity) : 'دمام';

        $originCountryModel = ($order && $order->pickupCountry) ? $order->pickupCountry : ($trip && $trip->route ? $trip->route->originCountry : null);
        $originCountry = $originCountryModel ? $originCountryModel->name_en : 'Kuwait';
        $originCountryAr = $originCountryModel ? ($originCountryModel->name_ar ?: $originCountry) : 'الكويت';
        $originCountryUr = $originCountryModel ? ($originCountryModel->name_ur ?: $originCountry) : 'کویت';

        $destCountryModel = ($order && $order->dropoffCountry) ? $order->dropoffCountry : ($trip && $trip->route ? $trip->route->destinationCountry : null);
        $destCountry = $destCountryModel ? $destCountryModel->name_en : 'UAE';
        $destCountryAr = $destCountryModel ? ($destCountryModel->name_ar ?: $destCountry) : 'الإمارات';
        $destCountryUr = $destCountryModel ? ($destCountryModel->name_ur ?: $destCountry) : 'متحدہ عرب امارات';

        $isInternational = ($trip && $trip->route && $trip->route->quote_type === 'international') || ($originCountry && $destCountry && strcasecmp($originCountry, $destCountry) !== 0);
        $routeType = $isInternational ? 'International Cross-Border' : 'Domestic Route';

        $designatedTruckDesc = '';
        $designatedTruckPlate = '';
        if ($invitation && $invitation->driverTruck) {
            $dt = $invitation->driverTruck;
            $tType = $dt->truckType ? $dt->truckType->name_en : 'Truck';
            $tBrand = $dt->truckBrand ? $dt->truckBrand->name_en : '';
            $tModel = $dt->truckModel ? $dt->truckModel->name_en : '';
            $tYear = $dt->manufacturing_year ? " ({$dt->manufacturing_year})" : '';
            $designatedTruckPlate = $dt->plate_number ?? '';
            $plateStr = $designatedTruckPlate ? "Plate: {$designatedTruckPlate}" : '';
            
            $truckName = trim("{$tType} " . trim("{$tBrand} {$tModel}"));
            $designatedTruckDesc = trim("{$truckName}{$tYear}");
            if ($plateStr) {
                $designatedTruckDesc .= " · {$plateStr}";
            }
        }

        if (empty($designatedTruckDesc)) {
            $dt = DriverTruck::with(['truckType', 'truckBrand', 'truckModel'])->where('driver_id', $driverId)->where('is_default', 1)->first()
                ?: DriverTruck::with(['truckType', 'truckBrand', 'truckModel'])->where('driver_id', $driverId)->latest()->first();
            if ($dt) {
                $tType = $dt->truckType ? $dt->truckType->name_en : 'Truck';
                $tBrand = $dt->truckBrand ? $dt->truckBrand->name_en : '';
                $tModel = $dt->truckModel ? $dt->truckModel->name_en : '';
                $tYear = $dt->manufacturing_year ? " ({$dt->manufacturing_year})" : '';
                $designatedTruckPlate = $dt->plate_number ?? '';
                $plateStr = $designatedTruckPlate ? "Plate: {$designatedTruckPlate}" : '';
                
                $truckName = trim("{$tType} " . trim("{$tBrand} {$tModel}"));
                $designatedTruckDesc = trim("{$truckName}{$tYear}");
                if ($plateStr) {
                    $designatedTruckDesc .= " · {$plateStr}";
                }
            }
        }

        $credentials = [
            'Valid Heavy Driving License & Civil ID',
            'Truck Registration (Mulkiya) & Insurance',
        ];
        if ($isInternational) {
            $credentials[] = 'Valid Passport & GCC Cross-Border Transit Visa';
            $credentials[] = 'Customs Clearance & Bayan Manifest (Provided)';
        }

        // Strictly separate driver per-truck payout ONLY! Never customer total_price.
        $pricing = $this->resolveDriverTripPricing($trip, $order, $invitation);
        $fleet = $this->getOrderFleetStats($order, $trip);
        $price = (float) $pricing['driver_price'];

        $distInfo = $this->resolveTripDistance($order, $trip);
        $distance = $distInfo['distance'];
        $duration = $distInfo['duration'];

        // Coordinate, address & contact details shared between tripDetails and tripStatus
        $loc = $this->resolveTripLocationDetails($order, $trip, $originCity, $originCountry, $destCity, $destCountry);
        $pickupTitle = $loc['pickup_title'];
        $pickupAddress = $loc['pickup_address'];
        $pickupArea = $loc['pickup_area'];
        $pickupLat = $loc['pickup_lat'];
        $pickupLng = $loc['pickup_lng'];
        $pickupTimeSlot = $loc['pickup_time_slot'];
        $loadingContactName = $loc['loading_contact_name'];
        $loadingContactPhone = $loc['loading_contact_phone'];
        $pickupInstructions = $loc['pickup_instructions'];
        $pickupTime = $loc['pickup_time'];
        $dropoffTitle = $loc['dropoff_title'];
        $dropoffAddress = $loc['dropoff_address'];
        $dropoffArea = $loc['dropoff_area'];
        $dropoffLat = $loc['dropoff_lat'];
        $dropoffLng = $loc['dropoff_lng'];
        $dropoffTimeSlot = $loc['dropoff_time_slot'];
        $arrivalContactName = $loc['arrival_contact_name'];
        $arrivalContactPhone = $loc['arrival_contact_phone'];
        $deliveryInstructions = $loc['delivery_instructions'];
        $dropoffTime = $loc['dropoff_time'];

        // Cargo specs
        $shipmentName = $order ? ($order->shipment_name ?: 'Scheduled Cargo #' . ($trip ? $trip->id : $order->id)) : ($trip ? 'Scheduled Cargo #' . $trip->id : 'Cargo');
        $cargoTypeModel = ($order && $order->shipmentType) ? $order->shipmentType : ($trip ? $trip->shipmentType : null);
        $cargoType = $cargoTypeModel ? $cargoTypeModel->name_en : 'General cargo';
        $cargoTypeAr = $cargoTypeModel ? ($cargoTypeModel->name_ar ?: $cargoType) : 'بضائع عامة';
        $cargoTypeUr = $cargoTypeModel ? ($cargoTypeModel->name_ur ?: $cargoType) : 'عام سامان';

        $cargoNatureModel = ($order && $order->shipmentNature) ? $order->shipmentNature : ($trip ? $trip->shipmentNature : null);
        $cargoNature = $cargoNatureModel ? $cargoNatureModel->name_en : 'General';
        $cargoNatureAr = $cargoNatureModel ? ($cargoNatureModel->name_ar ?: $cargoNature) : 'عام';
        $cargoNatureUr = $cargoNatureModel ? ($cargoNatureModel->name_ur ?: $cargoNature) : 'عام';

        $totalWeight  = $this->formatWeightTons(
            ($order && $order->weight) ? (float) $order->weight : null,
            ($trip && $trip->total_weight_ton) ? (float) $trip->total_weight_ton : null,
            20.0,
            true
        );

        $truckTypeModel = ($order && $order->truckType) ? $order->truckType : ($trip ? $trip->truckType : null);
        $truckType = $truckTypeModel ? $truckTypeModel->name_en : 'Flatbed';
        $truckTypeAr = $truckTypeModel ? ($truckTypeModel->name_ar ?: $truckType) : 'سطحة';
        $truckTypeUr = $truckTypeModel ? ($truckTypeModel->name_ur ?: $truckType) : 'فلیٹ بیڈ';

        $truckSubTypeModel = ($order && $order->truckSubType) ? $order->truckSubType : ($trip ? $trip->truckSubType : null);
        $truckSubType = $truckSubTypeModel ? $truckSubTypeModel->name_en : '';
        $truckSubTypeAr = $truckSubTypeModel ? ($truckSubTypeModel->name_ar ?: $truckSubType) : $truckSubType;
        $truckSubTypeUr = $truckSubTypeModel ? ($truckSubTypeModel->name_ur ?: $truckSubType) : $truckSubType;
        $numberOfTrucks = $order ? (int) ($order->number_of_trucks ?: $order->booked_capacity ?: 1) : ($trip ? (int) $trip->number_of_trucks : 1);

        $dimensions = null;
        if ($order && ($order->length || $order->width || $order->height)) {
            $dimensions = number_format((float)$order->length, 2) . 'm × ' . number_format((float)$order->width, 2) . 'm × ' . number_format((float)$order->height, 2) . 'm';
        }
        $volume = null;
        if ($order && $order->length && $order->width && $order->height) {
            $volVal = (float)$order->length * (float)$order->width * (float)$order->height;
            $volume = number_format($volVal, 2) . ' m³';
        }
        $packagesCount = $order ? (int) ($order->packages_count ?? 1) : 1;
        $isFragile = $order ? (bool) $order->is_fragile : false;
        $goodsDescription = $order ? ($order->goods_description ?: ($order->shipment_description ?: '')) : '';
        if (empty($goodsDescription) && $trip) {
            $goodsDescription = $trip->description ?: '';
        }
        $hsCode = $order ? ($order->hs_code ?: '') : '';
        $specialEquipment = $order && is_array($order->special_equipment) ? array_values($order->special_equipment) : [];
        $customsClearance = $isInternational
            ? (bool) ($order ? $order->customs_clearance : ($trip ? $trip->customs_clearance : false))
            : false;
        // Use customer's entered cargo description for instructions/notes
        $instructions = $goodsDescription ?: ($order && $order->notes ? $order->notes : '');
        $customerNotesRaw = $order && $order->notes ? (string) $order->notes : '';
        $truckNotesRaw = $order && $order->truck_notes ? (string) $order->truck_notes : '';
        $shipmentNameTr = TripTranslationHelper::trilingual($shipmentName);
        $goodsDescTr = TripTranslationHelper::trilingual($goodsDescription);
        $instructionsTr = TripTranslationHelper::trilingual($instructions);
        $customerNotesTr = TripTranslationHelper::trilingual($customerNotesRaw);
        $truckNotesTr = TripTranslationHelper::trilingual($truckNotesRaw);
        $pickupInstTr = TripTranslationHelper::trilingual($pickupInstructions);
        $deliveryInstTr = TripTranslationHelper::trilingual($deliveryInstructions);

        // Customer details (strictly real DB data, no mock fallbacks)
        $customer = $order ? $order->customer : null;
        if (!$customer && $trip) {
            $trip->loadMissing('orders.customer.companyProfile');
            $firstOrd = $trip->orders->first();
            $customer = $firstOrd ? $firstOrd->customer : null;
        }
        $customerName = $customer ? trim(($customer->fname ?? '') . ' ' . ($customer->lname ?? '')) : '';
        $customerCompany = ($customer && $customer->companyProfile && !empty($customer->companyProfile->company_name))
            ? trim((string) $customer->companyProfile->company_name)
            : $customerName;
        $customerClientCode = $customer ? ($customer->client_code ?? '') : '';
        $customerPhone = $customer ? ($customer->phone ?? '') : '';
        $customerEmail = $customer ? ($customer->email ?? '') : '';

        // Initials
        $parts = array_filter(preg_split('/\s+/', $customerName));
        $customerInitials = 'CU';
        if (count($parts) >= 2) {
            $first = mb_substr(reset($parts), 0, 1);
            $last = mb_substr(end($parts), 0, 1);
            $customerInitials = mb_strtoupper($first . $last);
        } elseif (count($parts) === 1) {
            $customerInitials = mb_strtoupper(mb_substr(reset($parts), 0, 2));
        }

        $customerTripsCount = $customer ? \App\Models\ScheduledTripOrder::where('customer_id', $customer->id)->count() : 0;

        // Customer & Admin shared documents for this order
        $documents = $order
            ? \App\Services\DriverSharedDocumentService::normalizeOrderDocumentsList($order, (int) $driverId)
            : [];

        $invState = $invitation ? ($invitation->status ?: 'pending') : 'pending';
        $detailWin = $invitation
            ? $this->resolveDriverOfferWindow((int) $driverId, 'inv_' . $invitation->id, $invitation->created_at, true)
            : ($order
                ? $this->resolveDriverOfferWindow((int) $driverId, 'order_' . $order->id, $order->created_at, false)
                : $this->resolveDriverOfferWindow((int) $driverId, 'trip_' . ($trip ? $trip->id : '1'), $trip ? $trip->created_at : null, false));

        $postedAgo = 'Posted ' . $detailWin['offered_at']->diffForHumans(null, true) . ' ago';

        $payoutGuarantee = $pricing['payment_type'] === 'split_50_50'
            ? 'Split payout: 50% credited to your wallet when starting transit + 50% upon delivery sign-off.'
            : 'Guaranteed direct payment (100%) processed to your driver wallet upon delivery sign-off.';

        return response()->json([
            'status'  => true,
            'message' => 'Trip details retrieved successfully',
            'data'    => [
                'request_id'             => '#SL-' . ($trip ? $trip->id : ($invitation ? $invitation->id : ($order ? $order->id : '1'))),
                'id'                     => (string) ($invitation ? $invitation->id : ($order ? 'order_' . $order->id : ($trip ? 'trip_' . $trip->id : '1'))),
                'order_number'           => $order ? $order->order_number : null,
                'trip_id'                => $trip ? (string) $trip->id : ($order ? (string) $order->scheduled_trip_id : ''),
                'status'                 => 'New request',
                'invitation_state'       => $invState,
                'posted_ago'             => $postedAgo,
                'offered_at'             => $detailWin['offered_at']->toIso8601String(),
                'expires_at'             => $detailWin['expires_at']->toIso8601String(),
                'remaining_seconds'      => $invState === 'pending' ? $detailWin['remaining_seconds'] : null,
                'is_expired'             => $invState === 'pending' ? $detailWin['is_expired'] : false,
                'from_city'              => $originCity,
                'from_city_en'           => $originCity,
                'from_city_ar'           => $originCityAr,
                'from_city_ur'           => $originCityUr,
                'to_city'                => $destCity,
                'to_city_en'             => $destCity,
                'to_city_ar'             => $destCityAr,
                'to_city_ur'             => $destCityUr,
                'origin_country'         => $originCountry,
                'origin_country_en'      => $originCountry,
                'origin_country_ar'      => $originCountryAr,
                'origin_country_ur'      => $originCountryUr,
                'destination_country'    => $destCountry,
                'destination_country_en' => $destCountry,
                'destination_country_ar' => $destCountryAr,
                'destination_country_ur' => $destCountryUr,
                'is_international'       => $isInternational,
                'route_type'             => $routeType,
                'trip_value_kwd'         => $price,
                'driver_payment_type'    => $pricing['payment_type'],
                'driver_payout_label'    => $pricing['payout_label'],
                'distance'               => $distance,
                'duration'               => $duration,
                'payout_guarantee'       => $payoutGuarantee,
                'designated_truck'       => $designatedTruckDesc,
                'designated_truck_plate' => $designatedTruckPlate,
                'required_credentials'   => $credentials,
                'pickup_title'           => $pickupTitle,
                'pickup_address'         => $pickupAddress,
                'pickup_area'            => $pickupArea,
                'pickup_lat'             => $pickupLat,
                'pickup_lng'             => $pickupLng,
                'pickup_time'            => $pickupTime,
                'pickup_time_slot'       => $pickupTimeSlot,
                'loading_contact_name'   => $loadingContactName,
                'loading_contact_phone'  => $loadingContactPhone,
                'pickup_instructions'      => $pickupInstructions,
                'pickup_instructions_en'   => $pickupInstTr['en'],
                'pickup_instructions_ar'   => $pickupInstTr['ar'],
                'pickup_instructions_ur'   => $pickupInstTr['ur'],
                'dropoff_title'            => $dropoffTitle,
                'dropoff_address'          => $dropoffAddress,
                'dropoff_area'             => $dropoffArea,
                'dropoff_lat'              => $dropoffLat,
                'dropoff_lng'              => $dropoffLng,
                'dropoff_time'             => $dropoffTime,
                'dropoff_time_slot'        => $dropoffTimeSlot,
                'arrival_contact_name'     => $arrivalContactName,
                'arrival_contact_phone'    => $arrivalContactPhone,
                'delivery_instructions'    => $deliveryInstructions,
                'delivery_instructions_en' => $deliveryInstTr['en'],
                'delivery_instructions_ar' => $deliveryInstTr['ar'],
                'delivery_instructions_ur' => $deliveryInstTr['ur'],
                'shipment_name'            => $shipmentName,
                'shipment_name_en'         => $shipmentNameTr['en'],
                'shipment_name_ar'         => $shipmentNameTr['ar'],
                'shipment_name_ur'         => $shipmentNameTr['ur'],
                'cargo_type'             => $cargoType,
                'cargo_type_en'          => $cargoType,
                'cargo_type_ar'          => $cargoTypeAr,
                'cargo_type_ur'          => $cargoTypeUr,
                'cargo_nature'           => $cargoNature,
                'cargo_nature_en'        => $cargoNature,
                'cargo_nature_ar'        => $cargoNatureAr,
                'cargo_nature_ur'        => $cargoNatureUr,
                'total_weight'           => $totalWeight,
                'truck_type'             => $truckType,
                'truck_type_en'          => $truckType,
                'truck_type_ar'          => $truckTypeAr,
                'truck_type_ur'          => $truckTypeUr,
                'truck_sub_type'         => $truckSubType,
                'truck_sub_type_en'      => $truckSubType,
                'truck_sub_type_ar'      => $truckSubTypeAr,
                'truck_sub_type_ur'      => $truckSubTypeUr,
                'number_of_trucks'       => max(1, (int) $numberOfTrucks),
                'fleet_required'         => $fleet['required'],
                'fleet_accepted'         => $fleet['accepted'],
                'fleet_remaining'        => $fleet['remaining'],
                'fleet_ready'            => $fleet['fleet_ready'],
                'packaging'              => 'Palletised',
                'dimensions'             => $dimensions,
                'volume'                 => $volume,
                'packages_count'         => $packagesCount,
                'is_fragile'             => $isFragile,
                'goods_description'      => $goodsDescription,
                'goods_description_en'   => $goodsDescTr['en'],
                'goods_description_ar'   => $goodsDescTr['ar'],
                'goods_description_ur'   => $goodsDescTr['ur'],
                'hs_code'                => $hsCode,
                'special_equipment'      => $specialEquipment,
                'customs_clearance'      => $customsClearance,
                'instructions'           => $instructions,
                'instructions_en'        => $instructionsTr['en'],
                'instructions_ar'        => $instructionsTr['ar'],
                'instructions_ur'        => $instructionsTr['ur'],
                'customer_notes'         => $customerNotesRaw,
                'customer_notes_en'      => $customerNotesTr['en'],
                'customer_notes_ar'      => $customerNotesTr['ar'],
                'customer_notes_ur'      => $customerNotesTr['ur'],
                'truck_notes'            => $truckNotesRaw,
                'truck_notes_en'         => $truckNotesTr['en'],
                'truck_notes_ar'         => $truckNotesTr['ar'],
                'truck_notes_ur'         => $truckNotesTr['ur'],
                'documents'              => $documents,
                'customer_name'          => $customerName,
                'customer_company'       => $customerCompany,
                'customer_client_code'   => $customerClientCode,
                'customer_initials'      => $customerInitials,
                'customer_rating'        => 4.9,
                'customer_trips_count'      => $customerTripsCount,
                'customer_phone'            => $customerPhone,
                'customer_email'            => $customerEmail,
                'is_direct_customer_invite' => (bool) ($invitation && ($invitation->invited_by ?? null) === 'customer'),
            ]
        ], 200);
    }

    /**
     * Find any ongoing (accepted and not yet delivered/completed) scheduled trip invitation
     * for the given driver, excluding the current target trip/order if provided.
     */
    private function findDriverOngoingInvitation(
        int $driverId,
        ?ScheduledTripDriverInvitation $excludeInv = null,
        ?ScheduledTripOrder $excludeOrder = null,
        ?ScheduledTrip $excludeTrip = null
    ): ?ScheduledTripDriverInvitation {
        $query = ScheduledTripDriverInvitation::where('driver_id', $driverId)
            ->where('status', 'accepted')
            ->where(function ($q) {
                $q->whereNull('driver_stage')
                  ->orWhere('driver_stage', '!=', 'delivered');
            })
            ->whereHas('scheduledTrip', function ($sq) {
                $sq->whereNotIn('status', ['completed', 'cancelled', 'canceled']);
            })
            ->where(function ($q) {
                $q->whereNull('scheduled_trip_order_id')
                  ->orWhereHas('scheduledTripOrder', function ($oq) {
                      $oq->whereNotIn('status', ['delivered', 'completed', 'canceled', 'cancelled']);
                  });
            });

        if ($excludeInv) {
            $query->where('id', '!=', $excludeInv->id);
        }
        if ($excludeOrder) {
            $query->where(function ($q) use ($excludeOrder) {
                $q->whereNull('scheduled_trip_order_id')
                  ->orWhere('scheduled_trip_order_id', '!=', $excludeOrder->id);
            });
        } elseif ($excludeTrip) {
            $query->where(function ($q) use ($excludeTrip) {
                $q->where('scheduled_trip_id', '!=', $excludeTrip->id)
                  ->orWhereNotNull('scheduled_trip_order_id');
            });
        }

        return $query->lockForUpdate()->first();
    }

    /**
     * Respond (Accept or Reject) to a trip request from mobile app.
     */
    public function respondTripRequest(Request $request, $id)
    {
        $id = preg_replace('/^#?SL-?/i', '', (string) $id);
        $action = $request->input('action', 'accept'); // 'accept' or 'reject'
        $rawReason = trim((string) ($request->input('rejection_reason') ?? $request->input('reason') ?? ''));
        $rejectionReason = $rawReason !== '' ? mb_substr($rawReason, 0, 1000) : null;
        $user = $request->user();
        if (!$user && $request->filled('client_code')) {
            $user = User::where('client_code', $request->client_code)->first();
        }
        $driverId = $user ? $user->id : ($request->input('driver_id') ?: 18);

        // Handle direct shipment invitations (shipment_inv_{id})
        if (preg_match('/^#?shipment_inv_(\d+)/i', $id, $sm)) {
            $sInv = ShipmentDriverInvitation::with('shipment')->find((int) $sm[1]);
            if (!$sInv) {
                return response()->json([
                    'status'  => false,
                    'message' => 'Shipment invitation not found.',
                ], 404);
            }

            $wasAlreadyAccepted = $sInv->status === 'accepted';
            if ($action === 'accept' && !$wasAlreadyAccepted) {
                $sWin = $this->resolveDriverOfferWindow((int) $driverId, 'shipment_inv_' . $sInv->id, $sInv->created_at, true);
                if ($sWin['is_expired']) {
                    return response()->json([
                        'status'  => false,
                        'code'    => 'REQUEST_EXPIRED',
                        'message' => $this->localizedExpiredOfferMessage($request),
                    ], 422);
                }
            }
            if ($action === 'accept') {
                $sInv->status = 'accepted';
                $sInv->rejection_reason = null;
                if (empty($sInv->driver_truck_id)) {
                    $sInv->driver_truck_id = \App\Services\CustomerTripNotificationService::resolveDefaultTruckId((int) $driverId);
                }
                if ($sInv->shipment) {
                    $sInv->shipment->driver_id = $driverId;
                    if (in_array(strtolower((string) $sInv->shipment->status), ['pending', 'new', 'approved', ''])) {
                        $sInv->shipment->status = 'assigned';
                    }
                    $sInv->shipment->save();
                }
            } else {
                $sInv->status = 'rejected';
                $sInv->rejection_reason = $rejectionReason;
            }
            $sInv->save();

            if ($action === 'accept' && !$wasAlreadyAccepted && $sInv->shipment) {
                \App\Services\CustomerTripNotificationService::notifyShipmentAccepted(
                    $sInv->shipment,
                    (int) $driverId,
                    $user
                );
            }

            return response()->json([
                'status'  => true,
                'message' => 'Shipment request ' . ($action === 'accept' ? 'accepted' : 'rejected') . ' successfully.',
                'data'    => [
                    'invitation' => $sInv,
                ],
            ], 200);
        }

        $targetOrder = null;
        $targetTrip = null;
        $invitation = null;

        if (preg_match('/^inv_(\d+)$/i', $id, $im)) {
            $invitation = ScheduledTripDriverInvitation::find((int) $im[1]);
            if ($invitation) {
                $targetOrder = $invitation->scheduledTripOrder;
                $targetTrip = $invitation->scheduledTrip;
            }
        } elseif (preg_match('/^order_(\d+)/i', $id, $om) || str_starts_with(strtoupper($id), 'STO-')) {
            $targetOrder = isset($om[1])
                ? ScheduledTripOrder::with('scheduledTrip')->find((int) $om[1])
                : ScheduledTripOrder::with('scheduledTrip')->where('order_number', $id)->first();
            $targetTrip = $targetOrder ? $targetOrder->scheduledTrip : null;
        } elseif (str_starts_with($id, 'trip_')) {
            $tripId = (int) str_replace('trip_', '', $id);
            $targetTrip = ScheduledTrip::find($tripId);
        } else {
            $invId = (int) $id;
            $invitation = ScheduledTripDriverInvitation::find($invId);
            if (!$invitation) {
                $invitation = ScheduledTripDriverInvitation::where(function ($q) use ($invId) {
                    $q->where('scheduled_trip_id', $invId)
                      ->orWhere('scheduled_trip_order_id', $invId);
                })
                    ->where('driver_id', $driverId)
                    ->where('status', 'pending')
                    ->latest()
                    ->first();
            }
            if ($invitation) {
                $targetOrder = $invitation->scheduledTripOrder;
                $targetTrip = $invitation->scheduledTrip;
            } else {
                $targetTrip = ScheduledTrip::find($invId);
            }
        }

        if (!$targetOrder && !$targetTrip && !$invitation) {
            return response()->json([
                'status'  => false,
                'message' => 'Trip request not found.',
            ], 404);
        }

        // Enforce strict 24-hour acceptance window for THIS driver
        // Enforce strict 24-hour (or custom offer_expires_at) acceptance window for THIS driver
        $responderMeta = \App\Services\TransportCompanyService::resolveDriverAccountMeta($user);
        $isTransportCompanyResponder = (bool) $responderMeta['is_transport_company'];
        $rawAssignments = $request->input('assignments');
        $companyAssignments = [];
        if ($isTransportCompanyResponder && is_array($rawAssignments) && !empty($rawAssignments)) {
            $seenSubDrv = [];
            foreach ($rawAssignments as $aRow) {
                if (is_array($aRow) && !empty($aRow['driver_id'])) {
                    $dId = (int) $aRow['driver_id'];
                    if ($dId > 0 && !in_array($dId, $seenSubDrv, true)) {
                        $seenSubDrv[] = $dId;
                        $companyAssignments[] = [
                            'driver_id' => $dId,
                            'truck_id'  => !empty($aRow['truck_id']) ? (int) $aRow['truck_id'] : null,
                        ];
                    }
                }
            }
        } elseif ($isTransportCompanyResponder && $request->filled('assigned_driver_id')) {
            $companyAssignments[] = [
                'driver_id' => (int) $request->input('assigned_driver_id'),
                'truck_id'  => $request->filled('assigned_truck_id') ? (int) $request->input('assigned_truck_id') : null,
            ];
        }

        if ($action === 'accept') {
            $alreadyAcceptedByDriver = !$isTransportCompanyResponder && ($invitation && in_array($invitation->status, ['accepted', 'completed'], true));
            if (!$isTransportCompanyResponder && !$alreadyAcceptedByDriver && $targetOrder) {
                $existingOrdInv = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $targetOrder->id)
                    ->where('driver_id', $driverId)
                    ->latest()
                    ->first();
                if ($existingOrdInv && in_array($existingOrdInv->status, ['accepted', 'completed'], true)) {
                    $alreadyAcceptedByDriver = true;
                } elseif ($existingOrdInv && $existingOrdInv->status === 'pending') {
                    $invitation = $existingOrdInv;
                }
            } elseif (!$isTransportCompanyResponder && !$alreadyAcceptedByDriver && $targetTrip && !$invitation) {
                $existingTrpInv = ScheduledTripDriverInvitation::where('scheduled_trip_id', $targetTrip->id)
                    ->whereNull('scheduled_trip_order_id')
                    ->where('driver_id', $driverId)
                    ->latest()
                    ->first();
                if ($existingTrpInv && in_array($existingTrpInv->status, ['accepted', 'completed'], true)) {
                    $alreadyAcceptedByDriver = true;
                } elseif ($existingTrpInv && $existingTrpInv->status === 'pending') {
                    $invitation = $existingTrpInv;
                }
            }

            if (!$alreadyAcceptedByDriver) {
                $explicitOrderExpiry = ($targetOrder && !empty($targetOrder->offer_expires_at))
                    ? $targetOrder->offer_expires_at
                    : null;
                $acceptWin = $invitation
                    ? $this->resolveDriverOfferWindow((int) $driverId, 'inv_' . $invitation->id, $invitation->created_at, true, $explicitOrderExpiry)
                    : ($targetOrder
                        ? $this->resolveDriverOfferWindow((int) $driverId, 'order_' . $targetOrder->id, $targetOrder->created_at, false, $explicitOrderExpiry)
                        : $this->resolveDriverOfferWindow((int) $driverId, 'trip_' . $targetTrip->id, $targetTrip->created_at, false));
                if ($acceptWin['is_expired']) {
                    return response()->json([
                        'status'  => false,
                        'code'    => 'REQUEST_EXPIRED',
                        'message' => $this->localizedExpiredOfferMessage($request),
                    ], 422);
                }
            }
        }

        $slotError = null;
        $slotErrorCode = null;
        $activeTripId = null;
        $fleetStats = null;
        $newlyAccepted = false;
        $notifiedCompanyDriverIds = [];
        $hasTransportCompCol = Schema::hasColumn('scheduled_trip_driver_invitations', 'transport_company_id');

        DB::transaction(function () use (
            $action,
            $driverId,
            $rejectionReason,
            $isTransportCompanyResponder,
            $companyAssignments,
            $hasTransportCompCol,
            &$targetOrder,
            &$targetTrip,
            &$invitation,
            &$slotError,
            &$slotErrorCode,
            &$activeTripId,
            &$fleetStats,
            &$newlyAccepted,
            &$notifiedCompanyDriverIds
        ) {
            if ($action === 'accept' && !$isTransportCompanyResponder) {
                // Serialize concurrent accept attempts by the same individual/company-employed driver
                User::where('id', $driverId)->lockForUpdate()->first();
                $ongoingInv = $this->findDriverOngoingInvitation(
                    (int) $driverId,
                    $invitation,
                    $targetOrder,
                    $targetTrip
                );
                if ($ongoingInv) {
                    $slotErrorCode = 'ACTIVE_TRIP_EXISTS';
                    $activeTripId = $ongoingInv->scheduled_trip_id
                        ? ('TRP-' . $ongoingInv->scheduled_trip_id)
                        : ($ongoingInv->scheduled_trip_order_id ? ('order_' . $ongoingInv->scheduled_trip_order_id) : null);
                    $slotError = 'You already have an active trip in progress. Please complete your current trip before accepting a new one.';
                    return;
                }
            }

            if ($targetOrder) {
                $targetOrder = ScheduledTripOrder::where('id', $targetOrder->id)->lockForUpdate()->first();
                if ($targetOrder && !$targetTrip) {
                    $targetTrip = $targetOrder->scheduledTrip;
                }
            }
            if ($targetTrip) {
                $targetTrip = ScheduledTrip::where('id', $targetTrip->id)->lockForUpdate()->first();
            }

            $pricing = $this->resolveDriverTripPricing($targetTrip, $targetOrder, $invitation);
            $offeredPrice = (float) $pricing['driver_price'];

            // Transport company multi-truck / specific-driver dispatch branch
            if ($action === 'accept' && $isTransportCompanyResponder && !empty($companyAssignments)) {
                $allowedSubIds = array_merge(
                    [(int) $driverId],
                    \App\Services\TransportCompanyService::getCompanyDriverIds((int) $driverId)
                );
                $requestedCount = count($companyAssignments);

                if ($targetOrder) {
                    $required = max(1, (int) ($targetOrder->number_of_trucks ?: $targetOrder->booked_capacity ?: 1));
                    $alreadyClaimedTotal = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $targetOrder->id)
                        ->whereIn('status', ['accepted', 'completed'])
                        ->count()
                        + count($this->extractActiveOrderExternalDrivers($targetOrder));
                    $reservedByDirectOthers = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $targetOrder->id)
                        ->where('status', 'pending')
                        ->when(Schema::hasColumn('scheduled_trip_driver_invitations', 'invited_by'), fn($q) => $q->where('invited_by', 'customer'))
                        ->where('driver_id', '!=', $driverId)
                        ->where('created_at', '>', now()->subHours(self::REQUEST_ACCEPT_TTL_HOURS))
                        ->count();
                    $remainingSlots = max(0, $required - $alreadyClaimedTotal - $reservedByDirectOthers);
                    if ($remainingSlots < $requestedCount) {
                        $slotError = $remainingSlots <= 0
                            ? "All {$required} truck slot(s) for this order have already been claimed."
                            : "Only {$remainingSlots} truck slot(s) remain available on this order (you selected {$requestedCount}).";
                        return;
                    }
                } elseif ($targetTrip) {
                    $required = max(1, (int) ($targetTrip->number_of_trucks ?: 1));
                    $alreadyClaimedTotal = ScheduledTripDriverInvitation::where('scheduled_trip_id', $targetTrip->id)
                        ->whereNull('scheduled_trip_order_id')
                        ->whereIn('status', ['accepted', 'completed'])
                        ->count();
                    $remainingSlots = max(0, $required - $alreadyClaimedTotal);
                    if ($remainingSlots < $requestedCount) {
                        $slotError = "Only {$remainingSlots} truck slot(s) remain available on this trip.";
                        return;
                    }
                }

                foreach ($companyAssignments as $aItem) {
                    $subDrvId = (int) $aItem['driver_id'];
                    if (!in_array($subDrvId, $allowedSubIds, true)) {
                        $slotError = 'Selected driver does not belong to your transport company.';
                        return;
                    }
                    if ($subDrvId !== (int) $driverId && \App\Services\TransportCompanyService::isDriverCurrentlyBusy($subDrvId)) {
                        $busyUser = User::find($subDrvId);
                        $bName = $busyUser ? (trim(($busyUser->fname ?? '') . ' ' . ($busyUser->lname ?? '')) ?: ('#' . $subDrvId)) : ('#' . $subDrvId);
                        $slotError = "Driver {$bName} is currently executing another active trip.";
                        return;
                    }
                }

                foreach ($companyAssignments as $idx => $aItem) {
                    $subDrvId = (int) $aItem['driver_id'];
                    $subProf = DriverProfile::where('user_id', $subDrvId)->first();
                    $subTruckId = !empty($aItem['truck_id'])
                        ? (int) $aItem['truck_id']
                        : (($subProf && !empty($subProf->assigned_truck_id))
                            ? (int) $subProf->assigned_truck_id
                            : \App\Services\CustomerTripNotificationService::resolveDefaultTruckId($subDrvId));

                    $invPayload = [
                        'scheduled_trip_id'       => $targetOrder ? $targetOrder->scheduled_trip_id : ($targetTrip ? $targetTrip->id : null),
                        'scheduled_trip_order_id' => $targetOrder ? $targetOrder->id : null,
                        'driver_id'               => $subDrvId,
                        'driver_truck_id'         => $subTruckId,
                        'offered_price'           => $offeredPrice,
                        'channel'                 => 'in_app',
                        'status'                  => 'accepted',
                        'driver_stage'            => 'confirmed',
                        'accepted_at'             => now(),
                        'rejection_reason'        => null,
                    ];
                    if ($hasTransportCompCol) {
                        $invPayload['transport_company_id'] = (int) $driverId;
                    }

                    if ($idx === 0 && $invitation && $invitation->status === 'pending') {
                        $invitation->fill($invPayload);
                        $invitation->save();
                    } else {
                        $invitation = ScheduledTripDriverInvitation::updateOrCreate(
                            [
                                'scheduled_trip_order_id' => $targetOrder ? $targetOrder->id : null,
                                'scheduled_trip_id'       => $targetOrder ? $targetOrder->scheduled_trip_id : ($targetTrip ? $targetTrip->id : null),
                                'driver_id'               => $subDrvId,
                            ],
                            $invPayload
                        );
                    }
                    $newlyAccepted = true;
                    if ($subDrvId !== (int) $driverId) {
                        $notifiedCompanyDriverIds[] = ['driver_id' => $subDrvId, 'invitation_id' => $invitation->id];
                    }
                }

                if ($targetOrder) {
                    if (empty($targetOrder->driver_id)) {
                        $targetOrder->driver_id = (int) $companyAssignments[0]['driver_id'];
                    }
                    if (in_array(strtolower((string) $targetOrder->status), ['new', 'pending', ''])) {
                        $targetOrder->status = 'confirmed';
                    }
                    $targetOrder->save();
                }
                if ($targetTrip) {
                    if (empty($targetTrip->driver_id)) {
                        $targetTrip->driver_id = (int) $companyAssignments[0]['driver_id'];
                    }
                    if (in_array(strtolower((string) $targetTrip->status), ['completed', 'cancelled', 'canceled'])) {
                        $targetTrip->status = 'boarding';
                    }
                    $targetTrip->save();
                }

                $fleetStats = $this->getOrderFleetStats($targetOrder, $targetTrip);
                return;
            }

            if ($action === 'accept') {
                if ($targetOrder) {
                    $required = max(1, (int) ($targetOrder->number_of_trucks ?: $targetOrder->booked_capacity ?: 1));
                    $alreadyClaimedOther = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $targetOrder->id)
                        ->whereIn('status', ['accepted', 'completed'])
                        ->where('driver_id', '!=', $driverId)
                        ->count()
                        + count($this->extractActiveOrderExternalDrivers($targetOrder));
                    $reservedByDirectOthers = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $targetOrder->id)
                        ->where('status', 'pending')
                        ->when(Schema::hasColumn('scheduled_trip_driver_invitations', 'invited_by'), fn($q) => $q->where('invited_by', 'customer'))
                        ->where('driver_id', '!=', $driverId)
                        ->where('created_at', '>', now()->subHours(self::REQUEST_ACCEPT_TTL_HOURS))
                        ->count();
                    if (($alreadyClaimedOther + $reservedByDirectOthers) >= $required) {
                        $slotError = "All {$required} truck slot(s) for this order have already been claimed by other drivers.";
                        return;
                    }
                } elseif ($targetTrip) {
                    $required = max(1, (int) ($targetTrip->number_of_trucks ?: 1));
                    $alreadyClaimedOther = ScheduledTripDriverInvitation::where('scheduled_trip_id', $targetTrip->id)
                        ->whereNull('scheduled_trip_order_id')
                        ->whereIn('status', ['accepted', 'completed'])
                        ->where('driver_id', '!=', $driverId)
                        ->count();
                    if ($alreadyClaimedOther >= $required) {
                        $slotError = "All {$required} truck slot(s) for this trip have already been claimed.";
                        return;
                    }
                }
            }

            $defaultTruckId = $action === 'accept'
                ? \App\Services\CustomerTripNotificationService::resolveDefaultTruckId((int) $driverId)
                : null;

            if ($invitation) {
                $wasAlreadyAccepted = in_array($invitation->status, ['accepted', 'completed'], true);
                $invitation->status = $action === 'accept' ? 'accepted' : 'rejected';
                $invitation->offered_price = $offeredPrice;
                if ($action === 'accept') {
                    $invitation->driver_stage = $invitation->driver_stage ?: 'confirmed';
                    $invitation->accepted_at = $invitation->accepted_at ?: now();
                    $invitation->rejection_reason = null;
                    if (empty($invitation->driver_truck_id) && $defaultTruckId) {
                        $invitation->driver_truck_id = $defaultTruckId;
                    }
                    $newlyAccepted = !$wasAlreadyAccepted;
                } else {
                    $invitation->rejection_reason = $rejectionReason;
                }
                $invitation->save();
            } elseif ($targetOrder) {
                $existingOrderInv = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $targetOrder->id)
                    ->where('driver_id', $driverId)
                    ->first();
                $wasAlreadyAccepted = $existingOrderInv && in_array($existingOrderInv->status, ['accepted', 'completed'], true);
                $invitation = ScheduledTripDriverInvitation::updateOrCreate(
                    [
                        'scheduled_trip_order_id' => $targetOrder->id,
                        'driver_id'               => $driverId,
                    ],
                    [
                        'scheduled_trip_id' => $targetOrder->scheduled_trip_id,
                        'driver_truck_id'   => ($existingOrderInv && $existingOrderInv->driver_truck_id) ? $existingOrderInv->driver_truck_id : $defaultTruckId,
                        'offered_price'     => $offeredPrice,
                        'channel'           => 'in_app',
                        'status'            => $action === 'accept' ? 'accepted' : 'rejected',
                        'driver_stage'      => $action === 'accept' ? 'confirmed' : null,
                        'accepted_at'       => $action === 'accept' ? now() : null,
                        'rejection_reason'  => $action === 'accept' ? null : $rejectionReason,
                    ]
                );
                if ($action === 'accept') {
                    $newlyAccepted = !$wasAlreadyAccepted;
                }
            } elseif ($targetTrip) {
                $existingTripInv = ScheduledTripDriverInvitation::where('scheduled_trip_id', $targetTrip->id)
                    ->where('driver_id', $driverId)
                    ->whereNull('scheduled_trip_order_id')
                    ->first();
                $wasAlreadyAccepted = $existingTripInv && in_array($existingTripInv->status, ['accepted', 'completed'], true);
                $invitation = ScheduledTripDriverInvitation::updateOrCreate(
                    [
                        'scheduled_trip_id'       => $targetTrip->id,
                        'driver_id'               => $driverId,
                        'scheduled_trip_order_id' => null,
                    ],
                    [
                        'driver_truck_id'  => ($existingTripInv && $existingTripInv->driver_truck_id) ? $existingTripInv->driver_truck_id : $defaultTruckId,
                        'offered_price'    => $offeredPrice,
                        'channel'          => 'in_app',
                        'status'           => $action === 'accept' ? 'accepted' : 'rejected',
                        'driver_stage'     => $action === 'accept' ? 'confirmed' : null,
                        'accepted_at'      => $action === 'accept' ? now() : null,
                        'rejection_reason' => $action === 'accept' ? null : $rejectionReason,
                    ]
                );
                if ($action === 'accept') {
                    $newlyAccepted = !$wasAlreadyAccepted;
                }
            }

            if ($action === 'accept') {
                if ($targetOrder) {
                    if (empty($targetOrder->driver_id)) {
                        $targetOrder->driver_id = $driverId;
                    }
                    if (in_array(strtolower((string) $targetOrder->status), ['new', 'pending', ''])) {
                        $targetOrder->status = 'confirmed';
                    }
                    $targetOrder->save();
                }

                if ($targetTrip) {
                    if (empty($targetTrip->driver_id)) {
                        $targetTrip->driver_id = $driverId;
                    }
                    if (in_array(strtolower((string) $targetTrip->status), ['completed', 'cancelled', 'canceled'])) {
                        $targetTrip->status = 'boarding';
                    }
                    $targetTrip->save();
                }
            }

            $fleetStats = $this->getOrderFleetStats($targetOrder, $targetTrip);
        });

        if ($slotError !== null) {
            return response()->json([
                'status'         => false,
                'code'           => $slotErrorCode,
                'active_trip_id' => $activeTripId,
                'message'        => $slotError,
            ], 422);
        }

        if ($action === 'accept' && $newlyAccepted && ($targetOrder || $targetTrip)) {
            $primaryAcceptedDriverId = !empty($companyAssignments)
                ? (int) $companyAssignments[0]['driver_id']
                : (int) $driverId;
            $primaryAcceptedUser = $primaryAcceptedDriverId === (int) $driverId
                ? $user
                : User::find($primaryAcceptedDriverId);

            $this->notifyCustomerTripStage($targetOrder, $targetTrip, 'accepted', $primaryAcceptedDriverId, [
                'driver' => $primaryAcceptedUser ?: $user,
                'fleet'  => $fleetStats,
            ]);

            if (!empty($notifiedCompanyDriverIds)) {
                $compName = $responderMeta['transport_company_name'] ?: (trim(($user->fname ?? '') . ' ' . ($user->lname ?? '')) ?: 'Transport Company');
                $ordCode = $targetOrder ? ($targetOrder->order_number ?: ('STO-' . $targetOrder->id)) : ('TRP-' . ($targetTrip ? $targetTrip->id : '1'));
                $origCity = ($targetOrder && $targetOrder->pickupCity) ? $targetOrder->pickupCity : ($targetTrip && $targetTrip->route ? $targetTrip->route->originCity : null);
                $destCity = ($targetOrder && $targetOrder->dropoffCity) ? $targetOrder->dropoffCity : ($targetTrip && $targetTrip->route ? $targetTrip->route->destinationCity : null);
                $rEn = ($origCity && $destCity) ? (($origCity->name_en ?: '') . ' → ' . ($destCity->name_en ?: '')) : '';
                $rAr = ($origCity && $destCity) ? (($origCity->name_ar ?: $origCity->name_en ?: '') . ' ← ' . ($destCity->name_ar ?: $destCity->name_en ?: '')) : '';
                $rUr = ($origCity && $destCity) ? (($origCity->name_ur ?: $origCity->name_ar ?: '') . ' ← ' . ($destCity->name_ur ?: $destCity->name_ar ?: '')) : '';

                foreach ($notifiedCompanyDriverIds as $nRow) {
                    \App\Services\TransportCompanyService::notifyCompanyDriverOfAssignment(
                        (int) $nRow['driver_id'],
                        $compName,
                        $ordCode,
                        $rEn,
                        $rAr,
                        $rUr,
                        $targetOrder ? $targetOrder->id : null,
                        (int) $nRow['invitation_id']
                    );
                    if ($targetOrder) {
                        \App\Services\DriverSharedDocumentService::notifyDriverOfExistingOrderDocuments((int) $nRow['driver_id'], $targetOrder);
                    }
                }
            } elseif ($targetOrder) {
                \App\Services\DriverSharedDocumentService::notifyDriverOfExistingOrderDocuments((int) $driverId, $targetOrder);
            }
        }

        if ($action === 'reject' && $invitation && ($invitation->invited_by ?? null) === 'customer' && $targetOrder && $targetOrder->customer_id) {
            try {
                $custUser = User::find($targetOrder->customer_id);
                if ($custUser) {
                    $drvObj = $user ?: User::find($driverId);
                    $drvName = $drvObj ? (trim(($drvObj->fname ?? '') . ' ' . ($drvObj->lname ?? '')) ?: ($drvObj->client_code ?: 'Captain')) : 'Captain';
                    $drvCodeSuffix = ($drvObj && !empty($drvObj->client_code)) ? " ({$drvObj->client_code})" : '';
                    $ordCode = $targetOrder->order_number ?: ('STO-' . $targetOrder->id);
                    $reasonEn = $rejectionReason ? " · Reason: {$rejectionReason}" : '';
                    $reasonAr = $rejectionReason ? " · السبب: {$rejectionReason}" : '';
                    $reasonUr = $rejectionReason ? " · وجہ: {$rejectionReason}" : '';

                    $custUser->notify(new \App\Notifications\CustomerActivityNotification([
                        'title'        => "Driver Declined Invitation · #{$ordCode}",
                        'title_en'     => "Driver Declined Invitation · #{$ordCode}",
                        'title_ar'     => "اعتذر الكابتن عن الدعوة · #{$ordCode}",
                        'title_ur'     => "ڈرائیور نے دعوت مسترد کر دی · #{$ordCode}",
                        'body'         => "{$drvName}{$drvCodeSuffix} declined your direct invitation for order #{$ordCode}{$reasonEn}. You can invite another driver or assign an external driver.",
                        'body_en'      => "{$drvName}{$drvCodeSuffix} declined your direct invitation for order #{$ordCode}{$reasonEn}. You can invite another driver or assign an external driver.",
                        'body_ar'      => "اعتذر الكابتن {$drvName}{$drvCodeSuffix} عن قبول الدعوة المباشرة للطلب #{$ordCode}{$reasonAr}. يمكنك دعوة كابتن آخر أو تعيين سائق خارجي.",
                        'body_ur'      => "کیپٹن {$drvName}{$drvCodeSuffix} نے آرڈر #{$ordCode} کی براہِ راست دعوت مسترد کر دی{$reasonUr}۔ آپ دوسرے ڈرائیور کو مدعو کر سکتے ہیں یا بیرونی ڈرائیور مقرر کر سکتے ہیں۔",
                        'type'         => 'order',
                        'reference_id' => $ordCode,
                        'action_route' => '/order_tracking_screen',
                        'metadata'     => [
                            'order_id'         => $targetOrder->id,
                            'order_number'     => $ordCode,
                            'stage'            => 'invitation_rejected',
                            'driver_id'        => $driverId,
                            'driver_name'      => $drvName,
                            'rejection_reason' => $rejectionReason,
                        ],
                    ]));
                }
            } catch (\Throwable $ignoreRejectNotif) {}
        }

        return response()->json([
            'status'  => true,
            'message' => 'Trip request ' . ($action === 'accept' ? 'accepted' : 'rejected') . ' successfully.',
            'data'    => [
                'fleet'            => $fleetStats,
                'rejection_reason' => $invitation ? $invitation->rejection_reason : $rejectionReason,
            ],
        ], 200);
    }

    /**
     * Send a professional in-app bell notification to the customer who owns the trip/order
     * whenever the driver accepts the trip or advances to a new trip stage.
     */
    private function notifyCustomerTripStage(
        ?ScheduledTripOrder $order,
        ?ScheduledTrip $trip,
        string $stageKey,
        int $driverId,
        array $extra = []
    ): void {
        try {
            $driverUser = $extra['driver'] ?? User::find($driverId);
            $driverName = $driverUser
                ? trim(($driverUser->fname ?? '') . ' ' . ($driverUser->lname ?? ''))
                : '';
            if ($driverName === '') {
                $driverName = 'Your driver';
            }

            $ordersToNotify = [];
            if ($order) {
                $order->loadMissing([
                    'scheduledTrip.route.originCity',
                    'scheduledTrip.route.destinationCity',
                    'pickupCity',
                    'dropoffCity',
                ]);
                $ordersToNotify[] = $order;
            } elseif ($trip) {
                $trip->loadMissing([
                    'route.originCity',
                    'route.destinationCity',
                    'orders.pickupCity',
                    'orders.dropoffCity',
                ]);
                foreach ($trip->orders as $o) {
                    if ($o->customer_id) {
                        $ordersToNotify[] = $o;
                    }
                }
            }

            foreach ($ordersToNotify as $targetOrder) {
                if (!$targetOrder->customer_id) {
                    continue;
                }
                $custUser = User::find($targetOrder->customer_id);
                if (!$custUser) {
                    continue;
                }

                $targetTrip = $trip ?: $targetOrder->scheduledTrip;
                $fleet = $extra['fleet'] ?? $this->getOrderFleetStats($targetOrder, $targetTrip);

                $originCity = $targetTrip && $targetTrip->route && $targetTrip->route->originCity
                    ? ($targetTrip->route->originCity->name_en ?: $targetTrip->route->originCity->name_ar)
                    : ($targetOrder->pickupCity ? ($targetOrder->pickupCity->name_en ?: $targetOrder->pickupCity->name_ar) : 'Pick-Up');
                $destCity = $targetTrip && $targetTrip->route && $targetTrip->route->destinationCity
                    ? ($targetTrip->route->destinationCity->name_en ?: $targetTrip->route->destinationCity->name_ar)
                    : ($targetOrder->dropoffCity ? ($targetOrder->dropoffCity->name_en ?: $targetOrder->dropoffCity->name_ar) : 'Drop-Off');
                $routeText = "{$originCity} → {$destCity}";

                $orderNumber = $targetOrder->order_number ?: ('ORD-' . $targetOrder->id);
                $tripCode = $targetTrip ? ('TRP-' . $targetTrip->id) : ('TRP-' . $targetOrder->id);

                $required = (int) ($fleet['required'] ?? 1);
                $accepted = (int) ($fleet['accepted'] ?? 1);
                $remaining = (int) ($fleet['remaining'] ?? 0);
                $truckTag = $required > 1 ? " (Fleet {$accepted}/{$required})" : '';

                $pickupAddress = trim((string) ($targetOrder->pickup_address ?? ''));
                $pickupHint = ($pickupAddress !== '' && $pickupAddress !== $originCity)
                    ? " ({$pickupAddress})"
                    : '';
                $dropoffAddress = trim((string) ($targetOrder->dropoff_address ?? ''));
                $dropoffHint = ($dropoffAddress !== '' && $dropoffAddress !== $destCity)
                    ? " ({$dropoffAddress})"
                    : '';
                $receiverName = trim((string) ($extra['receiver_name'] ?? ''));

                switch ($stageKey) {
                    case 'accepted':
                        if ($required > 1 && $remaining > 0) {
                            $title = "Truck {$accepted} of {$required} Assigned · #{$orderNumber}";
                            $body = "{$driverName} accepted truck {$accepted} of {$required} for {$routeText}. Waiting for {$remaining} remaining truck(s) to confirm.";
                        } elseif ($required > 1) {
                            $title = "Full Fleet Confirmed ({$accepted}/{$required}) · #{$orderNumber}";
                            $body = "{$driverName} confirmed the final truck for {$routeText}. All {$required} trucks are assigned and ready for departure.";
                        } else {
                            $title = "Trip Accepted by Driver · #{$orderNumber}";
                            $body = "{$driverName} accepted your shipment on {$routeText} and is heading to pick-up ({$originCity}).";
                        }
                        break;

                    case 'arrived_pickup':
                        $title = "Driver Arrived at Pick-Up · #{$orderNumber}";
                        $body = "{$driverName}{$truckTag} arrived at the pick-up location{$pickupHint} on {$routeText} to begin loading.";
                        break;

                    case 'loaded':
                        $title = "Loading Confirmed · #{$orderNumber}";
                        $body = "{$driverName}{$truckTag} confirmed cargo loading on {$routeText}. Your shipment is secured and ready to depart.";
                        break;

                    case 'in_transit':
                        $title = "Shipment In Transit · #{$orderNumber}";
                        $body = "{$driverName}{$truckTag} is now on the road to {$destCity} ({$routeText}). Tap to track live progress.";
                        break;

                    case 'arrived_dropoff':
                        $title = "Driver Arrived at Drop-Off · #{$orderNumber}";
                        $body = "{$driverName}{$truckTag} reached the drop-off destination{$dropoffHint} on {$routeText} for delivery handover.";
                        break;

                    case 'delivered':
                        $receiverNote = $receiverName !== '' ? " Signed by {$receiverName}." : '';
                        $title = "Delivery Completed & Signed · #{$orderNumber}";
                        $body = "{$driverName}{$truckTag} successfully completed delivery on {$routeText}.{$receiverNote} Tap to view trip summary.";
                        break;

                    default:
                        $label = ucfirst(str_replace('_', ' ', $stageKey));
                        $title = "Trip Update: {$label} · #{$orderNumber}";
                        $body = "{$driverName} updated your shipment ({$routeText}) to {$label}.";
                        break;
                }

                $custUser->notify(new \App\Notifications\CustomerActivityNotification([
                    'title'        => $title,
                    'body'         => $body,
                    'type'         => 'order',
                    'reference_id' => $orderNumber,
                    'action_route' => '/order_tracking_screen',
                    'metadata'     => [
                        'order_id'        => $targetOrder->id,
                        'order_number'    => $orderNumber,
                        'trip_code'       => $tripCode,
                        'stage'           => $stageKey,
                        'driver_id'       => $driverId,
                        'driver_name'     => $driverName,
                        'route_text'      => $routeText,
                        'fleet_accepted'  => $accepted,
                        'fleet_required'  => $required,
                        'fleet_remaining' => $remaining,
                    ],
                ]));
            }
        } catch (\Throwable $ignoreNotif) {
        }
    }

    /**
     * Compute accurate trip distance (km) and estimated travel duration from GPS coordinates
     * (Haversine) or route estimated_distance, avoiding hardcoded placeholder distances.
     */
    private function resolveTripDistance(?ScheduledTripOrder $order, ?ScheduledTrip $trip, ?Shipment $shipment = null): array
    {
        $pickupLat = null;
        $pickupLng = null;
        $dropoffLat = null;
        $dropoffLng = null;

        if ($order) {
            if (is_numeric($order->pickup_lat) && (float) $order->pickup_lat != 0.0 && is_numeric($order->pickup_lng) && (float) $order->pickup_lng != 0.0) {
                $pickupLat = (float) $order->pickup_lat;
                $pickupLng = (float) $order->pickup_lng;
            }
            if (is_numeric($order->dropoff_lat) && (float) $order->dropoff_lat != 0.0 && is_numeric($order->dropoff_lng) && (float) $order->dropoff_lng != 0.0) {
                $dropoffLat = (float) $order->dropoff_lat;
                $dropoffLng = (float) $order->dropoff_lng;
            }
        }

        if ($trip && (($pickupLat === null || $dropoffLat === null))) {
            $trip->loadMissing('orders', 'route');
            if ($trip->orders) {
                foreach ($trip->orders as $sib) {
                    if ($pickupLat === null && is_numeric($sib->pickup_lat) && (float) $sib->pickup_lat != 0.0 && is_numeric($sib->pickup_lng) && (float) $sib->pickup_lng != 0.0) {
                        $pickupLat = (float) $sib->pickup_lat;
                        $pickupLng = (float) $sib->pickup_lng;
                    }
                    if ($dropoffLat === null && is_numeric($sib->dropoff_lat) && (float) $sib->dropoff_lat != 0.0 && is_numeric($sib->dropoff_lng) && (float) $sib->dropoff_lng != 0.0) {
                        $dropoffLat = (float) $sib->dropoff_lat;
                        $dropoffLng = (float) $sib->dropoff_lng;
                    }
                }
            }
            if ($trip->route) {
                if ($pickupLat === null && is_numeric($trip->route->origin_lat) && (float) $trip->route->origin_lat != 0.0 && is_numeric($trip->route->origin_lng) && (float) $trip->route->origin_lng != 0.0) {
                    $pickupLat = (float) $trip->route->origin_lat;
                    $pickupLng = (float) $trip->route->origin_lng;
                }
                if ($dropoffLat === null && is_numeric($trip->route->destination_lat) && (float) $trip->route->destination_lat != 0.0 && is_numeric($trip->route->destination_lng) && (float) $trip->route->destination_lng != 0.0) {
                    $dropoffLat = (float) $trip->route->destination_lat;
                    $dropoffLng = (float) $trip->route->destination_lng;
                }
            }
        }

        if ($shipment) {
            if ($pickupLat === null && is_numeric($shipment->pickup_lat) && (float) $shipment->pickup_lat != 0.0 && is_numeric($shipment->pickup_lng) && (float) $shipment->pickup_lng != 0.0) {
                $pickupLat = (float) $shipment->pickup_lat;
                $pickupLng = (float) $shipment->pickup_lng;
            }
            $shDropLat = $shipment->dropoff_lat ?? $shipment->delivery_lat ?? null;
            $shDropLng = $shipment->dropoff_lng ?? $shipment->delivery_lng ?? null;
            if ($dropoffLat === null && is_numeric($shDropLat) && (float) $shDropLat != 0.0 && is_numeric($shDropLng) && (float) $shDropLng != 0.0) {
                $dropoffLat = (float) $shDropLat;
                $dropoffLng = (float) $shDropLng;
            }
        }

        $haversineKm = 0.0;
        if ($pickupLat !== null && $pickupLng !== null && $dropoffLat !== null && $dropoffLng !== null) {
            if (abs($pickupLat - $dropoffLat) > 0.0001 || abs($pickupLng - $dropoffLng) > 0.0001) {
                $earthRadiusKm = 6371.0;
                $dLat = deg2rad($dropoffLat - $pickupLat);
                $dLng = deg2rad($dropoffLng - $pickupLng);
                $a = sin($dLat / 2) * sin($dLat / 2)
                    + cos(deg2rad($pickupLat)) * cos(deg2rad($dropoffLat))
                    * sin($dLng / 2) * sin($dLng / 2);
                $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1 - $a)));
                $haversineKm = $earthRadiusKm * $c;
            }
        }

        $routeEstKm = ($trip && $trip->route && is_numeric($trip->route->estimated_distance))
            ? (float) $trip->route->estimated_distance
            : 0.0;

        // Prefer real GPS coordinate distance when coordinates are pinned on order or route default placeholder (100 km) differs materially
        $km = 0.0;
        if ($haversineKm >= 1.0 && (
            ($order && is_numeric($order->pickup_lat) && is_numeric($order->dropoff_lat))
            || $routeEstKm <= 0
            || (abs($routeEstKm - 100.0) < 0.01 && abs($haversineKm - 100.0) > 15.0)
        )) {
            $km = $haversineKm;
        } elseif ($routeEstKm > 0) {
            $km = $routeEstKm;
        } elseif ($haversineKm > 0) {
            $km = $haversineKm;
        }

        $roundedKm = $km > 0 ? max(1, (int) round($km)) : 0;
        if ($roundedKm > 0) {
            $totalHours = $roundedKm / 75.0;
            $hours = (int) floor($totalHours);
            $mins = (int) round(($totalHours - $hours) * 60);
            if ($mins >= 60) {
                $hours += 1;
                $mins = 0;
            }
            $duration = $hours > 0
                ? ('~' . $hours . ' h' . ($mins > 0 ? " {$mins} m" : ''))
                : ('~' . max(5, $mins) . ' m');
        } else {
            $duration = '--';
        }

        return [
            'km'       => $roundedKm,
            'distance' => $roundedKm > 0 ? number_format($roundedKm, 0) . ' km' : '--',
            'duration' => $duration,
        ];
    }

    /**
     * Resolve customer company or full name cleanly without mock fallbacks.
     */
    private function resolveCustomerDisplayName(?ScheduledTripOrder $order, ?ScheduledTrip $trip, ?Shipment $shipment = null): array
    {
        $custUser = null;
        if ($order && $order->customer_id) {
            $order->loadMissing('customer.companyProfile');
            $custUser = $order->customer;
        } elseif ($shipment && $shipment->user_id) {
            $shipment->loadMissing('user.companyProfile');
            $custUser = $shipment->user;
        } elseif ($trip) {
            $trip->loadMissing('orders.customer.companyProfile');
            $firstOrder = $trip->orders->first();
            $custUser = $firstOrder ? $firstOrder->customer : null;
        }

        $company = ($custUser && $custUser->companyProfile && !empty($custUser->companyProfile->company_name))
            ? trim((string) $custUser->companyProfile->company_name)
            : ($custUser && !empty($custUser->company_name) ? trim((string) $custUser->company_name) : '');
        $name = $custUser ? trim(($custUser->fname ?? '') . ' ' . ($custUser->lname ?? '')) : '';

        return [
            'customer_name'    => $name,
            'customer_company' => $company,
            'display_name'     => $company !== '' ? $company : ($name !== '' ? $name : 'Customer'),
        ];
    }

    /**
     * Resolve the driver's real designated truck description and plate number.
     */
    private function resolveDriverDesignatedTruck(?User $driver, ?ScheduledTripOrder $order, ?ScheduledTrip $trip): string
    {
        $truckType = ($order && $order->truckType)
            ? ($order->truckType->name_en ?: $order->truckType->name_ar)
            : (($trip && $trip->truckType) ? ($trip->truckType->name_en ?: $trip->truckType->name_ar) : '');

        if ($driver) {
            $defaultTruck = DriverTruck::with(['truckType', 'truckBrand', 'truckModel'])
                ->where('driver_id', $driver->id)
                ->where('is_default', 1)
                ->first()
                ?: DriverTruck::with(['truckType', 'truckBrand', 'truckModel'])
                    ->where('driver_id', $driver->id)
                    ->latest()
                    ->first();
            $profile = $driver->driverProfile ?: DriverProfile::where('user_id', $driver->id)->first();

            if ($defaultTruck) {
                $tName = $defaultTruck->truckType ? ($defaultTruck->truckType->name_en ?: $truckType) : $truckType;
                $tBrand = $defaultTruck->truckBrand ? $defaultTruck->truckBrand->name_en : '';
                $tModel = $defaultTruck->truckModel ? $defaultTruck->truckModel->name_en : '';
                $plate = trim((string) ($defaultTruck->plate_number ?? ''));
                $modelYear = trim((string) ($defaultTruck->manufacturing_year ?? ''));
                $fullType = trim("{$tName} " . trim("{$tBrand} {$tModel}"));
                $label = trim($fullType . ($modelYear !== '' ? " ({$modelYear})" : ''));
                if ($plate !== '') {
                    $label .= " · Plate: {$plate}";
                }
                if ($label !== '') {
                    return $label;
                }
            }
            if ($profile) {
                $profile->loadMissing('truckType');
                $tName = $profile->truckType ? ($profile->truckType->name_en ?: $truckType) : $truckType;
                $plate = trim((string) ($profile->plate_number ?? ''));
                $modelYear = trim((string) ($profile->model_year ?? ''));
                $label = trim(($tName ?: 'Commercial Truck') . ($modelYear !== '' ? " ({$modelYear})" : ''));
                if ($plate !== '') {
                    $label .= " · Plate: {$plate}";
                }
                return $label;
            }
        }

        return $truckType !== '' ? $truckType : 'Assigned Truck';
    }

    /**
     * Resolve pickup/dropoff addresses, coordinates, schedule, and contacts for trip details & status.
     */
    private function resolveTripLocationDetails(
        ?ScheduledTripOrder $order,
        ?ScheduledTrip $trip,
        string $originCity,
        string $originCountry,
        string $destCity,
        string $destCountry
    ): array {
        $pickupTitle = $originCity . ($originCountry ? " ({$originCountry})" : '');
        $pickupAddress = $order && $order->pickup_address ? $order->pickup_address : $pickupTitle;
        $pickupArea = $order ? ($order->pickup_area ?: '') : '';
        $pickupLat = ($order && $order->pickup_lat !== null && $order->pickup_lat !== '') ? (float) $order->pickup_lat : null;
        $pickupLng = ($order && $order->pickup_lng !== null && $order->pickup_lng !== '') ? (float) $order->pickup_lng : null;
        $pickupTimeSlot = $order ? ($order->loading_time_slot ?: '') : '';
        $loadingContactName = $order ? ($order->loading_contact_name ?: '') : '';
        $loadingContactPhone = $order ? ($order->loading_contact_phone ?: '') : '';
        $pickupInstructions = $order ? ($order->pickup_instructions ?: '') : '';

        $pickupTime = $order && $order->loading_date
            ? date('D d M Y', strtotime($order->loading_date)) . ($order->loading_time ? ' · ' . substr($order->loading_time, 0, 5) : '')
            : ($trip && $trip->trip_date ? date('D d M Y', strtotime($trip->trip_date)) . ($trip->trip_time ? ' · ' . substr($trip->trip_time, 0, 5) : '') : '');

        $dropoffTitle = $destCity . ($destCountry ? " ({$destCountry})" : '');
        $dropoffAddress = $order && $order->dropoff_address ? $order->dropoff_address : $dropoffTitle;
        $dropoffArea = $order ? ($order->dropoff_area ?: '') : '';
        $dropoffLat = ($order && $order->dropoff_lat !== null && $order->dropoff_lat !== '') ? (float) $order->dropoff_lat : null;
        $dropoffLng = ($order && $order->dropoff_lng !== null && $order->dropoff_lng !== '') ? (float) $order->dropoff_lng : null;
        $dropoffTimeSlot = $order ? ($order->receiving_time_slot ?: '') : '';
        $arrivalContactName = $order ? ($order->arrival_contact_name ?: '') : '';
        $arrivalContactPhone = $order ? ($order->arrival_contact_phone ?: '') : '';
        $deliveryInstructions = $order ? ($order->delivery_instructions ?: '') : '';

        if ($trip && ($pickupLat === null || $pickupLng === null)) {
            $coordOrder = ScheduledTripOrder::where('scheduled_trip_id', $trip->id)
                ->whereNotNull('pickup_lat')
                ->whereNotNull('pickup_lng')
                ->latest()
                ->first();
            if ($coordOrder) {
                $pickupLat = (float) $coordOrder->pickup_lat;
                $pickupLng = (float) $coordOrder->pickup_lng;
            } else {
                $coordShipment = Shipment::where('scheduled_trip_id', $trip->id)
                    ->whereNotNull('pickup_lat')
                    ->whereNotNull('pickup_lng')
                    ->latest()
                    ->first();
                if ($coordShipment) {
                    $pickupLat = (float) $coordShipment->pickup_lat;
                    $pickupLng = (float) $coordShipment->pickup_lng;
                }
            }
        }
        if ($trip && ($dropoffLat === null || $dropoffLng === null)) {
            $coordDropOrder = ScheduledTripOrder::where('scheduled_trip_id', $trip->id)
                ->whereNotNull('dropoff_lat')
                ->whereNotNull('dropoff_lng')
                ->latest()
                ->first();
            if ($coordDropOrder) {
                $dropoffLat = (float) $coordDropOrder->dropoff_lat;
                $dropoffLng = (float) $coordDropOrder->dropoff_lng;
            } else {
                $coordDropShipment = Shipment::where('scheduled_trip_id', $trip->id)
                    ->whereNotNull('dropoff_lat')
                    ->whereNotNull('dropoff_lng')
                    ->latest()
                    ->first();
                if ($coordDropShipment) {
                    $dropoffLat = (float) $coordDropShipment->dropoff_lat;
                    $dropoffLng = (float) $coordDropShipment->dropoff_lng;
                }
            }
        }

        $dropoffTime = $order && $order->receiving_date
            ? date('D d M Y', strtotime($order->receiving_date)) . ($order->receiving_time ? ' · ' . substr($order->receiving_time, 0, 5) : '')
            : ($trip && $trip->trip_date ? date('D d M Y', strtotime($trip->trip_date . ' +1 day')) . ' · 09:00' : 'Fri 17 Jul 2026 · 09:00');

        $pickupInstLocTr = TripTranslationHelper::trilingual($pickupInstructions);
        $deliveryInstLocTr = TripTranslationHelper::trilingual($deliveryInstructions);

        return [
            'pickup_title'             => $pickupTitle,
            'pickup_address'           => $pickupAddress,
            'pickup_area'              => $pickupArea,
            'pickup_lat'               => $pickupLat,
            'pickup_lng'               => $pickupLng,
            'pickup_time'              => $pickupTime,
            'pickup_time_slot'         => $pickupTimeSlot,
            'loading_contact_name'     => $loadingContactName,
            'loading_contact_phone'    => $loadingContactPhone,
            'pickup_instructions'      => $pickupInstructions,
            'pickup_instructions_en'   => $pickupInstLocTr['en'],
            'pickup_instructions_ar'   => $pickupInstLocTr['ar'],
            'pickup_instructions_ur'   => $pickupInstLocTr['ur'],
            'dropoff_title'            => $dropoffTitle,
            'dropoff_address'          => $dropoffAddress,
            'dropoff_area'             => $dropoffArea,
            'dropoff_lat'              => $dropoffLat,
            'dropoff_lng'              => $dropoffLng,
            'dropoff_time'             => $dropoffTime,
            'dropoff_time_slot'        => $dropoffTimeSlot,
            'arrival_contact_name'     => $arrivalContactName,
            'arrival_contact_phone'    => $arrivalContactPhone,
            'delivery_instructions'    => $deliveryInstructions,
            'delivery_instructions_en' => $deliveryInstLocTr['en'],
            'delivery_instructions_ar' => $deliveryInstLocTr['ar'],
            'delivery_instructions_ur' => $deliveryInstLocTr['ur'],
        ];
    }

    /**
     * Get live trip status, stages, and checklist connected to scheduled-trip-orders.
     */
    public function tripStatus(Request $request, $id)
    {
        $driverId = (int) $this->resolveDriverId($request);

        // Normalize ID (TRP-14, SL-14, STO-20261103-9F58, order_13, 14, trip_14, etc.)
        $resolved = $this->resolveTripEntities($id, $driverId);
        $order = $resolved['order'];
        $trip = $resolved['trip'];
        $inv = $resolved['invitation'];

        if ($order) {
            $order->loadMissing([
                'scheduledTrip.route.originCountry',
                'scheduledTrip.route.originCity',
                'scheduledTrip.route.destinationCountry',
                'scheduledTrip.route.destinationCity',
                'scheduledTrip.orders',
                'pickupCountry',
                'pickupCity.country',
                'dropoffCountry',
                'dropoffCity',
                'driver',
            ]);
            if (!$trip) {
                $trip = $order->scheduledTrip;
            }
        }
        if ($trip) {
            $trip->loadMissing([
                'route.originCountry',
                'route.originCity',
                'route.destinationCountry',
                'route.destinationCity',
                'orders.pickupCity',
                'orders.dropoffCity',
                'driverInvitations',
            ]);
        }

        // Fallback to active trip if not found
        if (!$trip && !$order) {
            $activeInv = ScheduledTripDriverInvitation::with([
                'scheduledTrip.route.originCity',
                'scheduledTrip.route.destinationCity',
                'scheduledTrip.orders'
            ])
            ->where('driver_id', $driverId)
            ->where('status', 'accepted')
            ->latest()
            ->first();

            if ($activeInv) {
                $inv = $activeInv;
                $trip = $activeInv->scheduledTrip;
                $order = $activeInv->scheduledTripOrder ?: ($trip ? $trip->orders()->latest()->first() : null);
            }
        }

        $fleet = $this->getOrderFleetStats($order, $trip);
        $pricing = $this->resolveDriverTripPricing($trip, $order, $inv);

        // Determine THIS driver's current stage first (supports multi-driver independent progress)
        $orderStatus = 'new';
        if ($inv && !empty($inv->driver_stage)) {
            $orderStatus = strtolower(trim($inv->driver_stage));
        } elseif ($inv && $inv->status === 'completed') {
            $orderStatus = 'delivered';
        } elseif ($order && !empty($order->status)) {
            $orderStatus = strtolower(trim($order->status));
        } elseif ($trip && in_array($trip->status, ['completed'])) {
            $orderStatus = 'delivered';
        }

        // Determine route text
        $originName = 'Farwaniya';
        $originNameAr = 'الفروانية';
        $originNameUr = 'فروانیہ';
        $destName = 'Dubai';
        $destNameAr = 'دبي';
        $destNameUr = 'دبئی';
        if ($order) {
            if ($order->pickupCity) {
                $originName = $order->pickupCity->name_en ?: $order->pickupCity->name_ar;
                $originNameAr = $order->pickupCity->name_ar ?: $originName;
                $originNameUr = $order->pickupCity->name_ur ?: $originName;
            } elseif ($trip && $trip->route && $trip->route->originCity) {
                $originName = $trip->route->originCity->name_en;
                $originNameAr = $trip->route->originCity->name_ar ?: $originName;
                $originNameUr = $trip->route->originCity->name_ur ?: $originName;
            }
            if ($order->dropoffCity) {
                $destName = $order->dropoffCity->name_en ?: $order->dropoffCity->name_ar;
                $destNameAr = $order->dropoffCity->name_ar ?: $destName;
                $destNameUr = $order->dropoffCity->name_ur ?: $destName;
            } elseif ($trip && $trip->route && $trip->route->destinationCity) {
                $destName = $trip->route->destinationCity->name_en;
                $destNameAr = $trip->route->destinationCity->name_ar ?: $destName;
                $destNameUr = $trip->route->destinationCity->name_ur ?: $destName;
            }
        } elseif ($trip && $trip->route) {
            $originName = $trip->route->originCity ? $trip->route->originCity->name_en : 'Farwaniya';
            $originNameAr = ($trip->route->originCity && $trip->route->originCity->name_ar) ? $trip->route->originCity->name_ar : $originName;
            $originNameUr = ($trip->route->originCity && $trip->route->originCity->name_ur) ? $trip->route->originCity->name_ur : $originName;
            $destName = $trip->route->destinationCity ? $trip->route->destinationCity->name_en : 'Dubai';
            $destNameAr = ($trip->route->destinationCity && $trip->route->destinationCity->name_ar) ? $trip->route->destinationCity->name_ar : $destName;
            $destNameUr = ($trip->route->destinationCity && $trip->route->destinationCity->name_ur) ? $trip->route->destinationCity->name_ur : $destName;
        }
        $routeTextAr = $originNameAr . ' ← ' . $destNameAr;
        $routeTextUr = $originNameUr . ' ← ' . $destNameUr;

        $tripCode = $trip ? 'TRP-' . $trip->id : ($order ? 'TRP-' . $order->scheduled_trip_id : '');
        $orderNumber = $order ? ($order->order_number ?? '') : '';
        $routeText = $originName . ' → ' . $destName;

        // Calculate the 6 stages based on $orderStatus
        $loadingTime = $order && $order->loading_date
            ? date('d M', strtotime($order->loading_date))
            : ($trip && $trip->trip_date ? date('d M', strtotime($trip->trip_date)) : '');

        switch ($orderStatus) {
            case 'new':
                $stages = [
                    [
                        'title'              => 'Trip accepted',
                        'time_subtitle'      => 'Pending acceptance',
                        'is_completed'       => false,
                        'is_current'         => true,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Arrived at pickup',
                        'time_subtitle'      => 'Pending',
                        'is_completed'       => false,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Loading confirmed',
                        'time_subtitle'      => 'Pending',
                        'is_completed'       => false,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'In transit',
                        'time_subtitle'      => 'Pending',
                        'is_completed'       => false,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Arrived at drop-off',
                        'time_subtitle'      => 'Pending',
                        'is_completed'       => false,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Delivered & signed',
                        'time_subtitle'      => 'Pending',
                        'is_completed'       => false,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                ];
                break;

            case 'confirmed':
                // 1 of 6 done: Trip accepted is completed, next step is to arrive at pickup
                $stages = [
                    [
                        'title'              => 'Trip accepted',
                        'time_subtitle'      => $loadingTime . ' · ' . date('H:i', strtotime($order && $order->created_at ? $order->created_at : 'now')),
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Arrived at pickup',
                        'time_subtitle'      => 'Heading to pickup location',
                        'is_completed'       => false,
                        'is_current'         => true,
                        'action_button_text' => 'I have arrived at pickup',
                    ],
                    [
                        'title'              => 'Loading confirmed',
                        'time_subtitle'      => 'Pending',
                        'is_completed'       => false,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'In transit',
                        'time_subtitle'      => 'Pending',
                        'is_completed'       => false,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Arrived at drop-off',
                        'time_subtitle'      => 'Pending',
                        'is_completed'       => false,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Delivered & signed',
                        'time_subtitle'      => 'Pending',
                        'is_completed'       => false,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                ];
                break;

            case 'arrived_pickup':
                // 2 of 6 done: Arrived at pickup completed, next step is confirming loading
                $stages = [
                    [
                        'title'              => 'Trip accepted',
                        'time_subtitle'      => $loadingTime . ' · ' . date('H:i', strtotime($order && $order->created_at ? $order->created_at : 'now')),
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Arrived at pickup',
                        'time_subtitle'      => $loadingTime . ' · 13:40',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Loading confirmed',
                        'time_subtitle'      => 'In progress',
                        'is_completed'       => false,
                        'is_current'         => true,
                        'action_button_text' => 'Confirm loading',
                    ],
                    [
                        'title'              => 'In transit',
                        'time_subtitle'      => 'Pending',
                        'is_completed'       => false,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Arrived at drop-off',
                        'time_subtitle'      => 'Pending',
                        'is_completed'       => false,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Delivered & signed',
                        'time_subtitle'      => 'Pending',
                        'is_completed'       => false,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                ];
                break;

            case 'loaded':
                // 3 of 6 done: Loading confirmed, next step is starting transit
                $stages = [
                    [
                        'title'              => 'Trip accepted',
                        'time_subtitle'      => $loadingTime . ' · 09:12',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Arrived at pickup',
                        'time_subtitle'      => $loadingTime . ' · 13:40',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Loading confirmed',
                        'time_subtitle'      => $loadingTime . ' · 14:25',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'In transit',
                        'time_subtitle'      => 'Ready to depart',
                        'is_completed'       => false,
                        'is_current'         => true,
                        'action_button_text' => 'Start transit',
                    ],
                    [
                        'title'              => 'Arrived at drop-off',
                        'time_subtitle'      => 'Pending',
                        'is_completed'       => false,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Delivered & signed',
                        'time_subtitle'      => 'Pending',
                        'is_completed'       => false,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                ];
                break;

            case 'in_transit':
                // 4 of 6 done: In transit completed, next step is arriving at drop-off
                $stages = [
                    [
                        'title'              => 'Trip accepted',
                        'time_subtitle'      => $loadingTime . ' · 09:12',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Arrived at pickup',
                        'time_subtitle'      => $loadingTime . ' · 13:40',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Loading confirmed',
                        'time_subtitle'      => $loadingTime . ' · 14:25',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'In transit',
                        'time_subtitle'      => 'Started ' . date('H:i'),
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Arrived at drop-off',
                        'time_subtitle'      => 'Approaching drop-off location',
                        'is_completed'       => false,
                        'is_current'         => true,
                        'action_button_text' => 'I have arrived at drop-off',
                    ],
                    [
                        'title'              => 'Delivered & signed',
                        'time_subtitle'      => 'Pending',
                        'is_completed'       => false,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                ];
                break;

            case 'arrived_dropoff':
                // 5 of 6 done: Arrived at drop-off completed, next step is delivery & signature
                $stages = [
                    [
                        'title'              => 'Trip accepted',
                        'time_subtitle'      => $loadingTime . ' · 09:12',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Arrived at pickup',
                        'time_subtitle'      => $loadingTime . ' · 13:40',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Loading confirmed',
                        'time_subtitle'      => $loadingTime . ' · 14:25',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'In transit',
                        'time_subtitle'      => 'Completed',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Arrived at drop-off',
                        'time_subtitle'      => 'Just now',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Delivered & signed',
                        'time_subtitle'      => 'Ready to deliver and sign',
                        'is_completed'       => false,
                        'is_current'         => true,
                        'action_button_text' => 'Proceed to delivery',
                    ],
                ];
                break;

            case 'delivered':
                $stages = [
                    [
                        'title'              => 'Trip accepted',
                        'time_subtitle'      => $loadingTime . ' · 09:12',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Arrived at pickup',
                        'time_subtitle'      => $loadingTime . ' · 13:40',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Loading confirmed',
                        'time_subtitle'      => $loadingTime . ' · 14:25',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'In transit',
                        'time_subtitle'      => 'Completed',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Arrived at drop-off',
                        'time_subtitle'      => 'Completed',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                    [
                        'title'              => 'Delivered & signed',
                        'time_subtitle'      => 'Delivered & confirmed',
                        'is_completed'       => true,
                        'is_current'         => false,
                        'action_button_text' => null,
                    ],
                ];
                break;

            case 'canceled':
            default:
                $stages = [
                    [
                        'title'              => 'Trip canceled',
                        'time_subtitle'      => 'Canceled in admin panel',
                        'is_completed'       => false,
                        'is_current'         => true,
                        'action_button_text' => null,
                    ],
                ];
                break;
        }

        // Checklist
        $isLoadedOrAfter = in_array($orderStatus, ['loaded', 'in_transit', 'arrived_dropoff', 'delivered']);
        $checklist = [
            [
                'id'         => '1',
                'title'      => 'Cargo secured with straps',
                'is_checked' => $isLoadedOrAfter,
            ],
            [
                'id'         => '2',
                'title'      => 'Weight verified at weighbridge',
                'is_checked' => $isLoadedOrAfter,
            ],
            [
                'id'         => '3',
                'title'      => 'Documents received from shipper',
                'is_checked' => $isLoadedOrAfter,
            ],
            [
                'id'         => '4',
                'title'      => 'Photos of loaded cargo uploaded',
                'is_checked' => in_array($orderStatus, ['in_transit', 'arrived_dropoff', 'delivered']),
            ],
        ];

        $pickupCountryModel = ($order && $order->pickupCountry) ? $order->pickupCountry : ($trip && $trip->route ? $trip->route->originCountry : null);
        $pickupCountryName = $pickupCountryModel ? $pickupCountryModel->name_en : 'Kuwait';
        $pickupCountryNameAr = $pickupCountryModel ? ($pickupCountryModel->name_ar ?: $pickupCountryName) : 'الكويت';
        $pickupCountryNameUr = $pickupCountryModel ? ($pickupCountryModel->name_ur ?: $pickupCountryName) : 'کویت';

        $dropoffCountryModel = ($order && $order->dropoffCountry) ? $order->dropoffCountry : ($trip && $trip->route ? $trip->route->destinationCountry : null);
        $dropoffCountryName = $dropoffCountryModel ? $dropoffCountryModel->name_en : 'UAE';
        $dropoffCountryNameAr = $dropoffCountryModel ? ($dropoffCountryModel->name_ar ?: $dropoffCountryName) : 'الإمارات';
        $dropoffCountryNameUr = $dropoffCountryModel ? ($dropoffCountryModel->name_ur ?: $dropoffCountryName) : 'متحدہ عرب امارات';
        $loc = $this->resolveTripLocationDetails($order, $trip, $originName, $pickupCountryName, $destName, $dropoffCountryName);
        $distInfo = $this->resolveTripDistance($order, $trip);
        $distance = $distInfo['distance'];
        $duration = $distInfo['duration'];
        $custInfo = $this->resolveCustomerDisplayName($order, $trip);
        $statusDriver = $driverId > 0 ? User::find($driverId) : null;
        $designatedTruck = $this->resolveDriverDesignatedTruck($statusDriver, $order, $trip);

        // Independent per-truck execution: accepted drivers proceed through their stages immediately
        // without waiting for remaining truck slots to be accepted.
        $fleetGateMessage = null;
        $pickupAtIso = $this->resolvePickupIsoTimestamp($order, $trip);

        return response()->json([
            'status'  => true,
            'message' => 'Trip status fetched successfully',
            'data'    => array_merge([
                'trip_id'                => $trip ? $trip->id : 14,
                'trip_code'              => $tripCode,
                'pickup_at'              => $pickupAtIso,
                'order_id'               => $order ? $order->id : 5,
                'order_number'           => $orderNumber,
                'order_status'           => $orderStatus,
                'route_text'             => $routeText,
                'route_text_ar'          => $routeTextAr,
                'route_text_ur'          => $routeTextUr,
                'origin'                 => $originName,
                'origin_ar'              => $originNameAr,
                'origin_ur'              => $originNameUr,
                'destination'            => $destName,
                'destination_ar'         => $destNameAr,
                'destination_ur'         => $destNameUr,
                'from_city'              => $originName,
                'from_city_ar'           => $originNameAr,
                'from_city_ur'           => $originNameUr,
                'to_city'                => $destName,
                'to_city_ar'             => $destNameAr,
                'to_city_ur'             => $destNameUr,
                'origin_country'         => $pickupCountryName,
                'origin_country_ar'      => $pickupCountryNameAr,
                'origin_country_ur'      => $pickupCountryNameUr,
                'destination_country'    => $dropoffCountryName,
                'destination_country_ar' => $dropoffCountryNameAr,
                'destination_country_ur' => $dropoffCountryNameUr,
                'distance'               => $distance,
                'distance_km'            => $distInfo['km'],
                'duration'               => $duration,
                'trip_value_kwd'         => (float) $pricing['driver_price'],
                'customer_name'          => $custInfo['display_name'],
                'customer_company'       => $custInfo['customer_company'],
                'designated_truck'       => $designatedTruck,
                'fleet_required'         => $fleet['required'],
                'fleet_accepted'         => $fleet['accepted'],
                'fleet_remaining'        => $fleet['remaining'],
                'fleet_ready'            => $fleet['fleet_ready'],
                'fleet_override'         => $fleet['fleet_override'],
                'fleet_gate_message'     => $fleetGateMessage,
                'driver_price'           => (float) $pricing['driver_price'],
                'driver_payment_type'    => $pricing['payment_type'],
                'upfront_paid'           => (bool) ($inv && $inv->upfront_paid_at),
                'final_paid'             => (bool) ($inv && $inv->final_paid_at),
                'driver_payout_label'    => $pricing['payment_type'] === 'split_50_50'
                    ? (($inv && $inv->final_paid_at)
                        ? '100% Paid ✓ (Both 50% installments credited)'
                        : (($inv && $inv->upfront_paid_at)
                            ? 'First 50% Paid upon loading ✓ · Remaining 50% upon delivery'
                            : $pricing['payout_label']))
                    : (($inv && $inv->final_paid_at)
                        ? '100% Paid ✓ (Credited to wallet)'
                        : $pricing['payout_label']),
                'stages'                 => $stages,
                'checklist'              => $checklist,
                'documents'              => $order
                    ? \App\Services\DriverSharedDocumentService::normalizeOrderDocumentsList($order, (int) $driverId)
                    : [],
            ], $loc),
        ], 200);
    }

    /**
     * Advance or update trip stage from driver app, syncing order status to admin dashboard.
     */
    public function updateTripStage(Request $request, $id)
    {
        $driverId = (int) $this->resolveDriverId($request);
        $action = $request->input('action');
        $targetStatus = $request->input('status');

        $resolved = $this->resolveTripEntities($id, $driverId);
        $order = $resolved['order'];
        $trip = $resolved['trip'];
        $inv = $resolved['invitation'];
        $inv = $resolved['invitation'];

        if (!$order && $trip) {
            $order = $trip->orders()->latest()->first();
        }

        $newStatus = $targetStatus;
        if (!$newStatus) {
            switch ($action) {
                case 'arrived_pickup':
                    $newStatus = 'arrived_pickup';
                    break;
                case 'confirm_loading':
                    $newStatus = 'loaded';
                    break;
                case 'start_transit':
                    $newStatus = 'in_transit';
                    break;
                case 'arrived_dropoff':
                    $newStatus = 'arrived_dropoff';
                    break;
                case 'proceed_delivery':
                case 'delivered':
                    $newStatus = 'delivered';
                    break;
                default:
                    $newStatus = 'in_transit';
                    break;
            }
        }

        $fleet = $this->getOrderFleetStats($order, $trip);
        // Independent per-truck execution: each accepted driver updates their own driver_stage freely.

        if (!$inv && ($order || $trip)) {
            $inv = ScheduledTripDriverInvitation::firstOrCreate(
                [
                    'scheduled_trip_id'       => $trip ? $trip->id : ($order ? $order->scheduled_trip_id : null),
                    'driver_id'               => $driverId,
                    'scheduled_trip_order_id' => $order ? $order->id : null,
                ],
                [
                    'offered_price' => $this->resolveDriverTripPricing($trip, $order)['driver_price'],
                    'channel'       => 'in_app',
                    'status'        => 'accepted',
                    'driver_stage'  => 'confirmed',
                    'accepted_at'   => now(),
                ]
            );
        }

        if ($inv && $newStatus) {
            $inv->driver_stage = $newStatus;
            if ($newStatus === 'in_transit' && !$inv->started_at) {
                $inv->started_at = now();
            }
            if ($newStatus === 'delivered') {
                $inv->status = 'completed';
                $inv->completed_at = $inv->completed_at ?: now();
            }
            $inv->save();
        }

        // Credit 50% upfront upon loading ('loaded') — or fallback on 'in_transit' if skipped — on split_50_50 payout trips
        if ($newStatus === 'loaded' || $newStatus === 'in_transit') {
            $this->creditDriverInvitationPayout($driverId, $inv, $trip, $order, 'upfront');
        }
        // Credit remaining 50% (or full 100%) upon delivery completion
        if ($newStatus === 'delivered') {
            $this->creditDriverInvitationPayout($driverId, $inv, $trip, $order, 'final');
        }

        if ($order && $newStatus) {
            if ($fleet['required'] > 1) {
                $this->syncMultiTruckOrderStatus($order, $trip);
            } else {
                $order->status = $newStatus;
                $order->save();
                $isUnlimitedTrip = $trip && (
                    (int) ($trip->number_of_trucks ?? 0) <= 0
                    || (int) ($trip->total_capacity ?? 0) <= 0
                    || (int) ($trip->total_capacity ?? 0) >= 999
                );
                if ($trip && !$isUnlimitedTrip && $newStatus === 'in_transit' && !in_array($trip->status, ['completed', 'canceled'])) {
                    $trip->status = 'in_transit';
                    $trip->save();
                } elseif ($trip && !$isUnlimitedTrip && $newStatus === 'delivered') {
                    $trip->status = 'completed';
                    $trip->save();
                }
            }
        } elseif ($trip && $newStatus === 'delivered') {
            $isUnlimitedTrip = (
                (int) ($trip->number_of_trucks ?? 0) <= 0
                || (int) ($trip->total_capacity ?? 0) <= 0
                || (int) ($trip->total_capacity ?? 0) >= 999
            );
            $updatedFleet = $this->getOrderFleetStats(null, $trip);
            if (!$isUnlimitedTrip && $updatedFleet['completed'] >= $updatedFleet['required']) {
                $trip->status = 'completed';
                $trip->save();
            }
        }

        if ($newStatus) {
            $this->notifyCustomerTripStage($order, $trip, $newStatus, $driverId, [
                'fleet' => $fleet,
            ]);
        }

        return $this->tripStatus($request, $id);
    }

    /**
     * Get Driver Documents (Registration and Truck credentials) — real DB state, no fake expiry dates or numbers.
     */
    public function driverDocuments(Request $request)
    {
        $driverId = $this->resolveRequestDriverId($request, false);
        if (!$driverId) {
            return response()->json([
                'status'  => false,
                'message' => 'Unauthenticated driver',
            ], 401);
        }

        $user = User::with(['driverProfile.truckType', 'trucks.truckType'])->find($driverId);
        if (!$user) {
            return response()->json([
                'status'  => false,
                'message' => 'Driver not found',
            ], 404);
        }

        $profile = $user->driverProfile;
        $mainTruck = $user->trucks
            ? ($user->trucks->firstWhere('is_default', true) ?: $user->trucks->first())
            : null;

        $civilIdPhoto = $profile ? $profile->civil_id_photo : null;
        $licensePhoto = $profile ? $profile->license_photo : null;
        $passportPhoto = $profile ? $profile->passport_photo : null;
        $truckRegPhoto = $profile ? $profile->truck_registration_photo : null;
        $profileUpdatedAt = ($profile && $profile->updated_at) ? $profile->updated_at->format('d M Y') : null;

        $plateNumber = ($mainTruck && !empty($mainTruck->plate_number))
            ? trim((string) $mainTruck->plate_number)
            : (($profile && !empty($profile->plate_number)) ? trim((string) $profile->plate_number) : null);

        $buildDoc = function (
            string $id,
            string $typeKey,
            string $titleEn,
            string $titleAr,
            string $titleUr,
            string $category,
            ?string $fileName,
            ?string $docNumber
        ) use ($profileUpdatedAt) {
            $isUploaded = !empty($fileName);
            $ext = $isUploaded ? strtolower((string) pathinfo($fileName, PATHINFO_EXTENSION)) : null;
            $isPdf = ($ext === 'pdf');

            if ($isUploaded) {
                $status = 'valid';
                $subEn = $profileUpdatedAt ? "Uploaded · Updated {$profileUpdatedAt}" : 'Uploaded on file';
                $subAr = $profileUpdatedAt ? "مرفوع · آخر تحديث {$profileUpdatedAt}" : 'مرفوع في الملف';
                $subUr = $profileUpdatedAt ? "اپ لوڈ شدہ · آخری اپ ڈیٹ {$profileUpdatedAt}" : 'فائل میں اپ لوڈ ہے';
            } else {
                $status = 'missing';
                $subEn = 'Not uploaded yet';
                $subAr = 'لم يتم الرفع بعد';
                $subUr = 'ابھی اپ لوڈ نہیں ہوا';
            }

            return [
                'id'              => $id,
                'type_key'        => $typeKey,
                'title'           => $titleEn,
                'title_en'        => $titleEn,
                'title_ar'        => $titleAr,
                'title_ur'        => $titleUr,
                'expiry_text'     => $subEn,
                'expiry_text_en'  => $subEn,
                'expiry_text_ar'  => $subAr,
                'expiry_text_ur'  => $subUr,
                'status'          => $status,
                'category'        => $category,
                'file_name'       => $isUploaded ? $fileName : null,
                'file_url'        => $isUploaded ? asset('upload/driver_docs/' . $fileName) : null,
                'file_extension'  => $ext,
                'is_pdf'          => $isPdf,
                'document_number' => $docNumber,
                'is_uploaded'     => $isUploaded,
                'updated_at'      => $isUploaded ? $profileUpdatedAt : null,
            ];
        };

        $docs = [
            $buildDoc(
                'doc_civil_id',
                'civil_id',
                'National / Resident ID',
                'الهوية / الإقامة',
                'شناختی کارڈ / اقامہ',
                'driver',
                $civilIdPhoto,
                !empty($user->civil_id) ? trim((string) $user->civil_id) : null
            ),
            $buildDoc(
                'doc_driving_licence',
                'license',
                'Driving licence',
                'رخصة القيادة',
                'ڈرائیونگ لائسنس',
                'driver',
                $licensePhoto,
                ($profile && !empty($profile->license_number)) ? trim((string) $profile->license_number) : null
            ),
            $buildDoc(
                'doc_passport_copy',
                'passport',
                'Passport copy',
                'نسخة جواز السفر',
                'پاسپورٹ کی کاپی',
                'driver',
                $passportPhoto,
                null
            ),
            $buildDoc(
                'doc_vehicle_reg',
                'vehicle_reg',
                'Vehicle registration',
                'استمارة المركبة (الدفتر)',
                'گاڑی کی رجسٹریشن',
                'truck',
                $truckRegPhoto,
                $plateNumber
            ),
        ];

        $uploadedCount = count(array_filter($docs, fn ($d) => !empty($d['is_uploaded'])));
        $missingCount = count($docs) - $uploadedCount;

        return response()->json([
            'status'  => true,
            'message' => 'Driver documents retrieved successfully',
            'data'    => $docs,
            'summary' => [
                'total_count'     => count($docs),
                'uploaded_count'  => $uploadedCount,
                'missing_count'   => $missingCount,
                'expired_count'   => 0,
                'expiring_count'  => 0,
                'attention_count' => $missingCount,
            ],
        ]);
    }

    /**
     * Update or upload a specific driver document with strict file validation & admin alert.
     */
    public function updateDriverDocument(Request $request)
    {
        $driverId = $this->resolveRequestDriverId($request, false);
        if (!$driverId) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated driver'], 401);
        }

        $user = User::with('driverProfile')->find($driverId);
        if (!$user) {
            return response()->json(['status' => false, 'message' => 'Driver not found'], 404);
        }

        $driver = $user->driverProfile;
        if (!$driver) {
            $driver = \App\Models\DriverProfile::firstOrCreate(['user_id' => $driverId]);
        }

        $file = $request->file('file') ?? ($request->file('document') ?? $request->file('photo'));
        if (!$file || !$file->isValid()) {
            return response()->json(['status' => false, 'message' => 'No valid file uploaded'], 422);
        }

        $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        $ext = strtolower((string) ($file->getClientOriginalExtension() ?: $file->guessExtension() ?: ''));
        if (!in_array($ext, $allowedExts, true)) {
            return response()->json([
                'status'  => false,
                'message' => 'Unsupported file format. Allowed formats: JPG, PNG, WEBP, PDF.',
            ], 422);
        }

        if ($file->getSize() > 10 * 1024 * 1024) {
            return response()->json([
                'status'  => false,
                'message' => 'Document size must not exceed 10MB.',
            ], 422);
        }

        $typeKey = trim((string) $request->input('document_type', $request->input('type_key', 'civil_id')));
        $columnMap = [
            'civil_id'            => ['col' => 'civil_id_photo', 'label' => 'National / Resident ID'],
            'doc_civil_id'        => ['col' => 'civil_id_photo', 'label' => 'National / Resident ID'],
            'license'             => ['col' => 'license_photo', 'label' => 'Driving Licence'],
            'doc_driving_licence' => ['col' => 'license_photo', 'label' => 'Driving Licence'],
            'driving_licence'     => ['col' => 'license_photo', 'label' => 'Driving Licence'],
            'passport'            => ['col' => 'passport_photo', 'label' => 'Passport Copy'],
            'doc_passport_copy'   => ['col' => 'passport_photo', 'label' => 'Passport Copy'],
            'passport_copy'       => ['col' => 'passport_photo', 'label' => 'Passport Copy'],
            'vehicle_reg'         => ['col' => 'truck_registration_photo', 'label' => 'Vehicle Registration'],
            'doc_vehicle_reg'     => ['col' => 'truck_registration_photo', 'label' => 'Vehicle Registration'],
            'truck_registration'  => ['col' => 'truck_registration_photo', 'label' => 'Vehicle Registration'],
        ];

        if (!isset($columnMap[$typeKey])) {
            return response()->json([
                'status'  => false,
                'message' => 'Invalid document type.',
            ], 422);
        }

        $targetCol = $columnMap[$typeKey]['col'];
        $docLabel = $columnMap[$typeKey]['label'];

        $uploadDir = public_path('upload/driver_docs');
        if (!File::exists($uploadDir)) {
            File::makeDirectory($uploadDir, 0755, true, true);
        }

        $prefix = preg_replace('/[^a-zA-Z0-9]/', '', $typeKey);
        $fileName = date('YmdHi') . '_' . $prefix . '_' . uniqid() . '.' . $ext;
        $file->move($uploadDir, $fileName);

        $cpanelDir = base_path('../public_html/upload/driver_docs');
        $hasCpanelDir = is_dir(base_path('../public_html')) && realpath($uploadDir) !== realpath($cpanelDir);
        if ($hasCpanelDir) {
            if (!File::exists($cpanelDir)) {
                File::makeDirectory($cpanelDir, 0755, true, true);
            }
            @copy($uploadDir . '/' . $fileName, $cpanelDir . '/' . $fileName);
        }

        // Remove previous file cleanly from both public and cPanel mirror
        $oldFile = $driver->{$targetCol};
        if (!empty($oldFile)) {
            if (File::exists($uploadDir . '/' . $oldFile)) {
                @unlink($uploadDir . '/' . $oldFile);
            }
            if ($hasCpanelDir && File::exists($cpanelDir . '/' . $oldFile)) {
                @unlink($cpanelDir . '/' . $oldFile);
            }
        }

        $driver->{$targetCol} = $fileName;
        $driver->save();

        // Notify admins in dashboard
        try {
            $driverName = trim(($user->fname ?? '') . ' ' . ($user->lname ?? '')) ?: ($user->email ?: ('Driver #' . $user->id));
            \App\Services\AdminNotificationService::send([
                'type'         => 'driver_document_updated',
                'title'        => "Driver Document Updated ({$docLabel})",
                'title_en'     => "Driver Document Updated ({$docLabel})",
                'title_ar'     => "تحديث مستند سائق ({$docLabel})",
                'message'      => "{$driverName} uploaded/updated their {$docLabel}.",
                'target_url'   => route('edit.user', $user->id, false),
                'icon'         => 'bx-file',
                'icon_bg'      => 'rgba(2, 132, 199, 0.15)',
                'icon_color'   => '#0284C7',
                'status'       => 'info',
                'reference_id' => $user->id,
                'metadata'     => [
                    'driver_id'     => $user->id,
                    'document_type' => $typeKey,
                    'file_name'     => $fileName,
                ],
            ]);
        } catch (\Throwable $ignoreDocNotif) {
        }

        return response()->json([
            'status'  => true,
            'message' => 'Document updated successfully',
            'data'    => [
                'type_key'       => $typeKey,
                'file_name'      => $fileName,
                'file_url'       => asset('upload/driver_docs/' . $fileName),
                'file_extension' => $ext,
                'is_pdf'         => ($ext === 'pdf'),
            ],
        ]);
    }

    /**
     * Update driver profile details (Name, Phone, Email, License, Photo).
     */
    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $driverId = null;
        if ($user && $user->role === 'driver') {
            $driverId = $user->id;
        } elseif ($request->filled('driver_id')) {
            $driverId = $request->driver_id;
        } elseif ($request->filled('user_id')) {
            $driverId = $request->user_id;
        } elseif ($request->filled('client_code')) {
            $found = User::where('client_code', $request->client_code)->first();
            if ($found) {
                $driverId = $found->id;
            }
        }
        if (!$driverId) {
            $driverId = 18;
        }

        $driver = User::with('driverProfile')->find($driverId);
        if (!$driver) {
            return response()->json(['status' => false, 'message' => 'Driver not found'], 404);
        }

        if ($request->filled('full_name') || $request->filled('name')) {
            $fullName = trim($request->input('full_name') ?: $request->input('name'));
            $parts = explode(' ', $fullName);
            $driver->fname = $parts[0] ?: $driver->fname;
            $driver->lname = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : $driver->lname;
        }

        if ($request->filled('email')) {
            $email = strtolower(trim($request->input('email')));
            $existing = User::where('email', $email)->where('id', '!=', $driverId)->first();
            if (!$existing) {
                $driver->email = $email;
            }
        }

        if ($request->filled('phone')) {
            $cleanPhone = preg_replace('/[^0-9]/', '', (string)$request->input('phone'));
            if (str_starts_with($cleanPhone, '965') && strlen($cleanPhone) > 8) {
                $cleanPhone = substr($cleanPhone, 3);
            }
            if (!empty($cleanPhone)) {
                $driver->phone = $cleanPhone;
            }
        }

        if ($request->filled('country_code')) {
            $driver->country_code = $request->input('country_code');
        }

        if ($request->hasFile('photo')) {
            $file = $request->file('photo');
            if ($file->isValid()) {
                $ext = $file->getClientOriginalExtension() ?: ($file->guessExtension() ?: 'jpg');
                $filename = date('YmdHis') . '_driver_' . uniqid() . '.' . strtolower($ext);
                $destPath = public_path('upload/user_images');
                if (!file_exists($destPath)) {
                    mkdir($destPath, 0755, true);
                }
                $oldPhoto = $driver->photo;
                $file->move($destPath, $filename);
                $driver->photo = $filename;

                if ($oldPhoto && !str_contains($oldPhoto, '/') && File::exists($destPath . '/' . $oldPhoto)) {
                    @unlink($destPath . '/' . $oldPhoto);
                }

                $cpanelDir = base_path('../public_html/upload/user_images');
                if (is_dir(base_path('../public_html')) && realpath($destPath) !== realpath($cpanelDir)) {
                    if (!File::exists($cpanelDir)) {
                        File::makeDirectory($cpanelDir, 0755, true, true);
                    }
                    @copy($destPath . '/' . $filename, $cpanelDir . '/' . $filename);
                    if ($oldPhoto && !str_contains($oldPhoto, '/') && File::exists($cpanelDir . '/' . $oldPhoto)) {
                        @unlink($cpanelDir . '/' . $oldPhoto);
                    }
                }
            }
        }

        $driver->save();

        // Update driver profile record (license_number, etc.)
        $driverProfile = $driver->driverProfile;
        if (!$driverProfile) {
            $driverProfile = \App\Models\DriverProfile::firstOrCreate(['user_id' => $driverId]);
        }

        if ($request->filled('license_number')) {
            $driverProfile->license_number = trim($request->input('license_number'));
        }

        $driverProfile->save();

        $name = trim(($driver->fname ?? '') . ' ' . ($driver->lname ?? ''));
        $initials = 'MD';
        $parts = explode(' ', $name);
        if (count($parts) >= 2 && !empty($parts[0]) && !empty($parts[1])) {
            $initials = strtoupper(mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1));
        } elseif (!empty($parts[0])) {
            $initials = strtoupper(mb_substr($parts[0], 0, 1));
        }

        $photoUrl = $this->resolveDriverPhotoUrl($driver);

        return response()->json([
            'status'  => true,
            'message' => 'Profile updated successfully',
            'data'    => [
                'driver_id'       => $driver->client_code ?: ('DR-' . $driver->id),
                'driver_name'     => $name,
                'driver_initials' => $initials,
                'driver_email'    => $driver->email,
                'driver_phone'    => ($driver->country_code ?: '+965') . ' ' . $driver->phone,
                'license_number'  => $driverProfile->license_number,
                'photo'           => $photoUrl,
                'photo_url'       => $photoUrl,
            ]
        ], 200);
    }

    /**
     * Get in-app notifications for the driver.
     * Notifications strictly arrive for the driver in case of new trip requests.
     */
    public function notifications(Request $request)
    {
        $driverId = $this->resolveDriverId($request);
        $driverSettings = $this->resolveDriverAppSettings((int) $driverId);
        $allowNewTripsNotif = !empty($driverSettings['new_trip_requests_notification']);
        $allowTripStatusNotif = !empty($driverSettings['trip_status_updates_notification']);
        $allowPaymentsNotif = !empty($driverSettings['payments_payouts_notification']);
        $allowOffersNotif = !empty($driverSettings['offers_promotions_notification']);

        // 1. Sync pending trip requests (ScheduledTripDriverInvitation & ShipmentDriverInvitation) into notifications table
        if ($allowNewTripsNotif) {
        $pendingScheduled = ScheduledTripDriverInvitation::with([
            'scheduledTripOrder.pickupCity',
            'scheduledTripOrder.dropoffCity',
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCity',
        ])
            ->where('driver_id', $driverId)
            ->where('status', 'pending')
            ->get();

        foreach ($pendingScheduled as $inv) {
            $trip = $inv->scheduledTrip;
            $order = $inv->scheduledTripOrder;
            $orderNumber = $order ? $order->order_number : ($trip ? 'TRP-' . $trip->id : 'INV-' . $inv->id);
            $origin = $order && $order->pickupCity ? $order->pickupCity->name_en : ($trip && $trip->route && $trip->route->originCity ? $trip->route->originCity->name_en : 'Kuwait City');
            $dest = $order && $order->dropoffCity ? $order->dropoffCity->name_en : ($trip && $trip->route && $trip->route->destinationCity ? $trip->route->destinationCity->name_en : 'Dammam');
            $price = floatval($inv->offered_price > 0 ? $inv->offered_price : ($trip ? $trip->price : 0));

            $existing = DB::table('notifications')
                ->where('notifiable_id', $driverId)
                ->where('data->metadata->invitation_id', $inv->id)
                ->first();

            if (!$existing) {
                DB::table('notifications')->insert([
                    'id'              => (string) Str::uuid(),
                    'notifiable_type' => User::class,
                    'notifiable_id'   => $driverId,
                    'type'            => 'App\Notifications\NewTripRequestNotification',
                    'data'            => json_encode([
                        'title'        => 'New Trip Request Available',
                        'body'         => "New trip request #{$orderNumber} from {$origin} to {$dest} (Offered: {$price} KWD). Tap to view and accept.",
                        'type'         => 'order',
                        'reference_id' => $orderNumber,
                        'action_route' => '/driver_trip_requests_screen',
                        'metadata'     => [
                            'invitation_id' => $inv->id,
                            'trip_id'       => $trip ? $trip->id : null,
                            'order_number'  => $orderNumber,
                            'from_city'     => $origin,
                            'to_city'       => $dest,
                            'price_kwd'     => $price,
                        ],
                    ]),
                    'read_at'         => null,
                    'created_at'      => $inv->created_at ?: now(),
                    'updated_at'      => now(),
                ]);
            }
        }

        $pendingShipments = ShipmentDriverInvitation::with([
            'shipment.originCity',
            'shipment.destinationCity',
        ])
            ->where('driver_id', $driverId)
            ->where('status', 'pending')
            ->get();

        foreach ($pendingShipments as $sinv) {
            $shipment = $sinv->shipment;
            $shipmentCode = $shipment ? ($shipment->tracking_number ?: 'SHP-' . $shipment->id) : 'SHP-' . $sinv->id;
            $origin = $shipment && $shipment->originCity ? $shipment->originCity->name_en : 'Kuwait City';
            $dest = $shipment && $shipment->destinationCity ? $shipment->destinationCity->name_en : 'Riyadh';
            $price = floatval($sinv->offered_price > 0 ? $sinv->offered_price : ($shipment ? $shipment->driver_cost : 0));

            $existing = DB::table('notifications')
                ->where('notifiable_id', $driverId)
                ->where('data->metadata->shipment_invitation_id', $sinv->id)
                ->first();

            if (!$existing) {
                DB::table('notifications')->insert([
                    'id'              => (string) Str::uuid(),
                    'notifiable_type' => User::class,
                    'notifiable_id'   => $driverId,
                    'type'            => 'App\Notifications\NewTripRequestNotification',
                    'data'            => json_encode([
                        'title'        => 'New Shipment Request Available',
                        'body'         => "New shipment request #{$shipmentCode} from {$origin} to {$dest} (Offered: {$price} KWD). Tap to view and accept.",
                        'type'         => 'order',
                        'reference_id' => $shipmentCode,
                        'action_route' => '/driver_trip_requests_screen',
                        'metadata'     => [
                            'shipment_invitation_id' => $sinv->id,
                            'shipment_id'            => $shipment ? $shipment->id : null,
                            'from_city'              => $origin,
                            'to_city'                => $dest,
                            'price_kwd'              => $price,
                        ],
                    ]),
                    'read_at'         => null,
                    'created_at'      => $sinv->created_at ?: now(),
                    'updated_at'      => now(),
                ]);
            }
        }
        } // end if ($allowNewTripsNotif)

        // 1b. Sync recent direct customer-to-driver payments ("Pay to a Driver") that may predate notification creation
        if ($allowPaymentsNotif) {
        try {
            $recentDirectPayments = WalletTransaction::where('user_id', $driverId)
                ->where('type', 'trip_earnings')
                ->whereNull('scheduled_trip_id')
                ->whereNull('shipment_id')
                ->where('description', 'like', 'Payment received from%')
                ->latest('id')
                ->take(15)
                ->get();

            foreach ($recentDirectPayments as $wtxn) {
                $alreadyNotified = DB::table('notifications')
                    ->where('notifiable_id', $driverId)
                    ->where('data->metadata->wallet_txn_id', $wtxn->id)
                    ->exists();

                if (!$alreadyNotified) {
                    $amt = number_format((float) $wtxn->amount, 3);
                    $bal = number_format((float) $wtxn->balance_after, 3);
                    $desc = trim((string) $wtxn->description);
                    $senderLabel = preg_replace('/^Payment received from\s*/i', '', $desc);
                    $senderLabel = trim((string) $senderLabel) ?: 'Customer';

                    DB::table('notifications')->insert([
                        'id'              => (string) Str::uuid(),
                        'notifiable_type' => User::class,
                        'notifiable_id'   => $driverId,
                        'type'            => 'App\Notifications\CustomerActivityNotification',
                        'data'            => json_encode([
                            'title'        => "Payment Received · +{$amt} KWD",
                            'body'         => "You received {$amt} KWD from {$senderLabel}. Updated wallet balance: {$bal} KWD.",
                            'type'         => 'payment',
                            'reference_id' => 'WAL-' . $wtxn->id,
                            'action_route' => '/driver_earnings_screen',
                            'metadata'     => [
                                'event'           => 'pay_to_driver',
                                'wallet_txn_id'   => $wtxn->id,
                                'amount_kwd'      => round((float) $wtxn->amount, 3),
                                'currency'        => 'KWD',
                                'customer_name'   => $senderLabel,
                                'new_balance_kwd' => round((float) $wtxn->balance_after, 3),
                            ],
                        ]),
                        'read_at'         => null,
                        'created_at'      => $wtxn->created_at ?: now(),
                        'updated_at'      => now(),
                    ]);
                }
            }
        } catch (\Throwable $ignoreWalletSync) {
        }
        } // end if ($allowPaymentsNotif)

        // 2. Query all driver notifications (trip requests, payments, invoices, system, support)
        $rawNotifications = DB::table('notifications')
            ->where('notifiable_id', $driverId)
            ->latest('created_at')
            ->take(50)
            ->get();

        $formatted = $rawNotifications->map(function ($n) {
            $data = is_array($n->data) ? $n->data : json_decode($n->data, true);
            if (!is_array($data)) {
                $data = [];
            }

            $resolvedType = strtolower((string) ($data['type'] ?? ''));
            if ($resolvedType === '') {
                $resolvedType = ($n->type === 'App\Notifications\NewTripRequestNotification')
                    ? 'order'
                    : 'system';
            }

            $defaultRoute = $resolvedType === 'order'
                ? '/driver_trip_requests_screen'
                : ($resolvedType === 'payment'
                    ? '/driver_earnings_screen'
                    : ($resolvedType === 'document' ? '/driver_received_documents_screen' : null));

            $titleEn = $data['title_en'] ?? ($data['title'] ?? 'Notification');
            $bodyEn  = $data['body_en'] ?? ($data['body'] ?? '');
            [$autoTitleAr, $autoBodyAr] = \App\Services\NotificationTranslator::translate($titleEn, $bodyEn);
            [$autoTitleUr, $autoBodyUr] = \App\Services\NotificationTranslator::translateUrdu($titleEn, $bodyEn);

            return [
                'id'           => (string) $n->id,
                'title'        => $data['title'] ?? 'Notification',
                'body'         => $data['body'] ?? '',
                'title_en'     => $titleEn,
                'body_en'      => $bodyEn,
                'title_ar'     => $data['title_ar'] ?? $autoTitleAr,
                'body_ar'      => $data['body_ar'] ?? $autoBodyAr,
                'title_ur'     => $data['title_ur'] ?? $autoTitleUr,
                'body_ur'      => $data['body_ur'] ?? $autoBodyUr,
                'type'         => $resolvedType,
                'reference_id' => $data['reference_id'] ?? null,
                'action_route' => $data['action_route'] ?? $defaultRoute,
                'is_read'      => !is_null($n->read_at),
                'read_at'      => $n->read_at,
                'created_at'   => $n->created_at,
                'metadata'     => $data['metadata'] ?? null,
                '_raw_class'   => (string) $n->type,
            ];
        })->filter(function ($item) use ($allowNewTripsNotif, $allowTripStatusNotif, $allowPaymentsNotif, $allowOffersNotif) {
            $meta = is_array($item['metadata'] ?? null) ? $item['metadata'] : [];
            // Never hide Admin Panel broadcasts or direct customer invitations by DR-XXXXX code
            if (($meta['source'] ?? '') === 'admin_push_panel' || !empty($meta['is_direct_customer_invite'])) {
                return true;
            }

            $type = $item['type'];
            $rawClass = $item['_raw_class'];
            if ($rawClass === 'App\Notifications\DirectCustomerTripInvitationNotification'
                || $rawClass === 'App\Notifications\DirectCustomerInvitationCanceledNotification') {
                return true;
            }

            $titleLower = strtolower((string) $item['title_en']);
            $isNewTripReq = ($rawClass === 'App\Notifications\NewTripRequestNotification')
                || str_contains($titleLower, 'new trip request')
                || str_contains($titleLower, 'new shipment request');

            if ($isNewTripReq && !$allowNewTripsNotif) {
                return false;
            }
            if (!$isNewTripReq && $type === 'order' && !$allowTripStatusNotif) {
                return false;
            }
            if (in_array($type, ['payment', 'payout', 'wallet', 'invoice'], true) && !$allowPaymentsNotif) {
                return false;
            }
            if (in_array($type, ['offer', 'offers', 'promo', 'promotion', 'promotions'], true) && !$allowOffersNotif) {
                return false;
            }
            return true;
        })->map(function ($item) {
            unset($item['_raw_class']);
            return $item;
        })->values();

        $unreadCount = $formatted->where('is_read', false)->count();

        return response()->json([
            'status'       => true,
            'message'      => 'Driver notifications retrieved successfully',
            'unread_count' => $unreadCount,
            'data'         => $formatted,
        ], 200);
    }

    /**
     * Mark a single driver notification as read.
     */
    public function markNotificationRead($id, Request $request)
    {
        DB::table('notifications')
            ->where('id', $id)
            ->update([
                'read_at'    => now(),
                'updated_at' => now(),
            ]);

        return response()->json([
            'status'  => true,
            'message' => 'Notification marked as read',
        ], 200);
    }

    /**
     * Mark all driver notifications as read.
     */
    public function markAllNotificationsRead(Request $request)
    {
        $driverId = $this->resolveDriverId($request);

        DB::table('notifications')
            ->where('notifiable_id', $driverId)
            ->whereNull('read_at')
            ->update([
                'read_at'    => now(),
                'updated_at' => now(),
            ]);

        return response()->json([
            'status'  => true,
            'message' => 'All driver notifications marked as read',
        ], 200);
    }

    /**
     * Delete a single driver notification.
     */
    public function deleteNotification($id, Request $request)
    {
        DB::table('notifications')
            ->where('id', $id)
            ->delete();

        return response()->json([
            'status'  => true,
            'message' => 'Notification deleted successfully',
        ], 200);
    }

    /**
     * Clear all driver notifications.
     */
    public function clearAllNotifications(Request $request)
    {
        $driverId = $this->resolveDriverId($request);

        DB::table('notifications')
            ->where('notifiable_id', $driverId)
            ->delete();

        return response()->json([
            'status'  => true,
            'message' => 'All driver notifications cleared successfully',
        ], 200);
    }

    /**
     * Register / update FCM push notification token for the driver app.
     */
    public function registerFcmToken(Request $request)
    {
        $token = trim((string) $request->input('firebase_token', $request->input('fcm_token', '')));
        if ($token === '') {
            return response()->json([
                'status'  => false,
                'message' => 'firebase_token is required.',
            ], 422);
        }

        $driverId = $this->resolveRequestDriverId($request, false);
        if (!$driverId) {
            return response()->json([
                'status'  => false,
                'message' => 'Authenticated driver identity is required.',
            ], 401);
        }

        $driver = User::find($driverId);
        if (!$driver) {
            return response()->json([
                'status'  => false,
                'message' => 'Driver not found.',
            ], 404);
        }

        \App\Services\FcmPushService::registerToken(
            $driver,
            $token,
            $request->input('platform'),
            $request->input('app_type', 'driver'),
            $request->input('device_name'),
            $request->input('locale')
        );

        return response()->json([
            'status'       => true,
            'message'      => 'Driver FCM token saved successfully.',
            'unread_count' => \App\Services\FcmPushService::getUnreadCountForUser($driver->id),
        ], 200);
    }

    /**
     * Remove FCM token for the driver app on logout.
     */
    public function removeFcmToken(Request $request)
    {
        $driverId = $this->resolveRequestDriverId($request, false);
        $driver = $driverId ? User::find($driverId) : null;
        $rawToken = $request->input('firebase_token', $request->input('fcm_token'));
        if ($driver || !empty($rawToken)) {
            \App\Services\FcmPushService::removeToken($driver, $rawToken);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Driver FCM token removed successfully.',
        ], 200);
    }

    /**
     * Ensure legacy driver profiles have at least one matching row in driver_trucks
     * and that one truck is flagged is_default = 1 when trucks exist.
     */
    private function ensureDriverInitialTruck(int $driverId, ?User $driver = null): ?DriverProfile
    {
        $driver = $driver ?: User::find($driverId);
        $driverProfile = $driver ? $driver->driverProfile : null;
        if (!$driverProfile && $driver) {
            $driverProfile = DriverProfile::where('user_id', $driverId)->first();
        }

        $count = DriverTruck::where('driver_id', $driverId)->count();
        if ($count === 0 && $driverProfile && $driverProfile->truck_type_id) {
            DriverTruck::create([
                'driver_id'          => $driverId,
                'truck_type_id'      => $driverProfile->truck_type_id,
                'plate_number'       => $driverProfile->plate_number,
                'manufacturing_year' => $driverProfile->model_year ? (int) $driverProfile->model_year : null,
                'is_default'         => 1,
                'is_verified'        => 0,
            ]);
        } elseif ($count > 0 && !DriverTruck::where('driver_id', $driverId)->where('is_default', 1)->exists()) {
            $firstTruck = DriverTruck::where('driver_id', $driverId)->latest('id')->first();
            if ($firstTruck) {
                $firstTruck->is_default = 1;
                $firstTruck->save();
            }
        }

        return $driverProfile;
    }

    /**
     * Keep DriverProfile primary truck columns synchronized with the active main DriverTruck.
     */
    private function syncMainTruckToProfile(int $driverId, ?DriverTruck $mainTruck): void
    {
        if (!$mainTruck) {
            return;
        }
        $driverProfile = DriverProfile::firstOrCreate(['user_id' => $driverId]);
        $driverProfile->truck_type_id = $mainTruck->truck_type_id;
        if (!empty($mainTruck->plate_number)) {
            $driverProfile->plate_number = $mainTruck->plate_number;
        }
        if (!empty($mainTruck->manufacturing_year)) {
            $driverProfile->model_year = (string) $mainTruck->manufacturing_year;
        }
        $driverProfile->is_main_truck = 1;
        $driverProfile->save();
    }

    /**
     * Resolve plate country (from countries table managed in admin/country/all)
     * and normalize plate_number with a clear country prefix (e.g. "KW - 12345").
     */
    private function resolvePlateWithCountry(Request $request, string $rawPlate): array
    {
        $cleanPlate = trim(preg_replace('/\s+/', ' ', $rawPlate));
        $country = null;

        if ($request->filled('plate_country_id')) {
            $country = Country::find((int) $request->input('plate_country_id'));
        }
        if (!$country && $request->filled('plate_country_code')) {
            $codeInput = strtoupper(trim((string) $request->input('plate_country_code')));
            $country = Country::whereRaw('UPPER(code) = ?', [$codeInput])->first();
        }

        $code = $country && !empty($country->code)
            ? strtoupper(trim((string) $country->code))
            : strtoupper(trim((string) $request->input('plate_country_code', '')));

        $formattedPlate = $cleanPlate;
        if ($cleanPlate !== '' && $code !== '') {
            // Strip existing matching prefix so we never duplicate "KW - KW - 12345"
            $stripped = preg_replace('/^' . preg_quote($code, '/') . '\s*[-·:|]\s*/i', '', $cleanPlate);
            $formattedPlate = $code . ' - ' . trim($stripped);
        }

        return [
            'plate_number'       => $formattedPlate,
            'plate_country_id'   => $country ? $country->id : null,
            'plate_country_code' => $code !== '' ? $code : null,
        ];
    }

    /**
     * Format a DriverTruck model (or DriverProfile fallback) consistently for API responses.
     */
    private function formatDriverTruckPayload(?DriverTruck $truck, int $driverId, ?DriverProfile $driverProfile = null): array
    {
        $truckTypeId = $truck ? $truck->truck_type_id : ($driverProfile && $driverProfile->truck_type_id ? $driverProfile->truck_type_id : null);
        $truckType = $truck && $truck->truckType ? $truck->truckType : ($truckTypeId ? TruckType::find($truckTypeId) : null);
        $truckTypeName = $truckType ? ($truckType->name_en ?: $truckType->name_ar) : '';
        $truckTypeNameAr = $truckType ? ($truckType->name_ar ?: $truckType->name_en) : '';
        $truckTypeNameUr = $truckType ? ($truckType->name_ur ?: null) : null;

        $truckSubType = $truck ? $truck->truckSubType : null;
        $truckSubTypeName = $truckSubType ? ($truckSubType->name_en ?: $truckSubType->name_ar) : null;
        $truckSubTypeNameAr = $truckSubType ? ($truckSubType->name_ar ?: $truckSubType->name_en) : null;
        $truckSubTypeNameUr = $truckSubType ? ($truckSubType->name_ur ?: null) : null;

        $plateNumber = $truck && $truck->plate_number ? $truck->plate_number : ($driverProfile && $driverProfile->plate_number ? $driverProfile->plate_number : '');
        $plateCountryId = null;
        $plateCountryCode = null;
        $plateCountryName = null;
        $plateCountryNameAr = null;
        $plateCountryNameUr = null;

        if ($truck && Schema::hasColumn('driver_trucks', 'plate_country_id') && !empty($truck->plate_country_id)) {
            $plateCountryId = (int) $truck->plate_country_id;
            $pc = $truck->relationLoaded('plateCountry') ? $truck->plateCountry : Country::find($plateCountryId);
            if ($pc) {
                $plateCountryCode = strtoupper((string) $pc->code);
                $plateCountryName = $pc->name_en;
                $plateCountryNameAr = $pc->name_ar;
                $plateCountryNameUr = $pc->name_ur ?? null;
            }
        }
        if (!$plateCountryCode && $truck && Schema::hasColumn('driver_trucks', 'plate_country_code') && !empty($truck->plate_country_code)) {
            $plateCountryCode = strtoupper((string) $truck->plate_country_code);
        }
        if (!$plateCountryCode && preg_match('/^([A-Z]{2,3})\s*[-·:|]\s*/', $plateNumber, $pm)) {
            $plateCountryCode = strtoupper($pm[1]);
        }

        $modelYear = $truck && $truck->manufacturing_year ? (string) $truck->manufacturing_year : ($driverProfile && $driverProfile->model_year ? (string) $driverProfile->model_year : '');

        $maxWeightTons = null;
        if ($truckSubType && $truckSubType->max_payload) {
            $rawPayload = (float) $truckSubType->max_payload;
            $maxWeightTons = $rawPayload >= 500 ? ($rawPayload / 1000.0) : $rawPayload;
        } elseif ($truckType && $truckType->max_weight) {
            $rawWeight = (float) $truckType->max_weight;
            $maxWeightTons = $rawWeight >= 500 ? ($rawWeight / 1000.0) : $rawWeight;
        }
        $maxCapacity = $maxWeightTons !== null
            ? $this->formatWeightTons($maxWeightTons, null, 20.0, false)
            : null;

        $brandName = $truck && $truck->truckBrand ? ($truck->truckBrand->name_en ?: $truck->truckBrand->name_ar) : null;
        $brandNameAr = $truck && $truck->truckBrand ? ($truck->truckBrand->name_ar ?: $brandName) : null;
        $brandNameUr = $truck && $truck->truckBrand ? ($truck->truckBrand->name_ur ?: null) : null;
        $modelName = $truck && $truck->truckModel ? ($truck->truckModel->name_en ?: $truck->truckModel->name_ar) : null;
        $modelNameAr = $truck && $truck->truckModel ? ($truck->truckModel->name_ar ?: $modelName) : null;
        $modelNameUr = $truck && $truck->truckModel ? ($truck->truckModel->name_ur ?: null) : null;

        if ($brandName && $modelName) {
            $fullModelTitle = $brandName . ' ' . $modelName;
            $fullModelTitleAr = ($brandNameAr ?: $brandName) . ' ' . ($modelNameAr ?: $modelName);
            $fullModelTitleUr = ($brandNameUr ?: $brandName) . ' ' . ($modelNameUr ?: $modelName);
        } elseif ($truckSubTypeName) {
            $fullModelTitle = $truckSubTypeName;
            $fullModelTitleAr = $truckSubTypeNameAr ?: $truckSubTypeName;
            $fullModelTitleUr = $truckSubTypeNameUr ?: $truckSubTypeName;
        } else {
            $fullModelTitle = 'General (No Sub-type)';
            $fullModelTitleAr = 'عام (بدون نوع فرعي)';
            $fullModelTitleUr = 'جنرل (کوئی ذیلی قسم نہیں)';
        }

        $isDefault = $truck ? (bool) $truck->is_default : true;
        $isVerified = $truck ? (bool) $truck->is_verified : false;
        $axlesCount = $truck && $truck->axles_count ? (string) $truck->axles_count : null;
        $title = trim($truckTypeName . ($modelYear ? ' · ' . $modelYear : ''));

        return [
            'id'                     => $truck ? $truck->id : 0,
            'driver_id'              => $driverId,
            'truck_type_id'          => $truckTypeId,
            'truck_type_name'        => $truckTypeName,
            'truck_type_name_ar'     => $truckTypeNameAr,
            'truck_type_name_ur'     => $truckTypeNameUr,
            'truck_sub_type_id'      => $truck ? $truck->truck_sub_type_id : null,
            'truck_sub_type_name'    => $truckSubTypeName,
            'truck_sub_type_name_ar' => $truckSubTypeNameAr,
            'truck_sub_type_name_ur' => $truckSubTypeNameUr,
            'title'                  => $title,
            'brand_name'             => $brandName,
            'brand_name_ar'          => $brandNameAr,
            'brand_name_ur'          => $brandNameUr,
            'model_name'             => $fullModelTitle,
            'model_name_ar'          => $fullModelTitleAr,
            'model_name_ur'          => $fullModelTitleUr,
            'plate_number'           => $plateNumber,
            'plate_country_id'       => $plateCountryId,
            'plate_country_code'     => $plateCountryCode,
            'plate_country_name'     => $plateCountryName,
            'plate_country_name_ar'  => $plateCountryNameAr,
            'plate_country_name_ur'  => $plateCountryNameUr,
            'model_year'             => $modelYear,
            'max_capacity'           => $maxCapacity,
            'axles'                  => $axlesCount,
            'is_default'             => $isDefault,
            'is_verified'            => $isVerified,
            'status'                 => $isDefault ? 'Default Truck' : 'Secondary',
            'verification_status'    => $isVerified ? 'Verified' : 'Unverified',
            'photo_url'              => $truckType && $truckType->photo ? url('upload/truck_images/' . $truckType->photo) : null,
        ];
    }

    /**
     * Build formatted list of all trucks belonging to a driver ordered with Main Truck first.
     */
    private function buildDriverTrucksList(int $driverId, ?DriverProfile $driverProfile = null): array
    {
        $ownerIds = [$driverId];
        if ($driverProfile && strtolower((string) $driverProfile->account_type) === 'transport_company') {
            $ownerIds = array_values(array_unique(array_merge(
                [$driverId],
                \App\Services\TransportCompanyService::getCompanyDriverIds($driverId)
            )));
        }

        $trucks = DriverTruck::with(['truckType', 'truckSubType', 'truckBrand', 'truckModel'])
            ->whereIn('driver_id', $ownerIds)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();

        if ($trucks->isEmpty() && $driverProfile) {
            return [$this->formatDriverTruckPayload(null, $driverId, $driverProfile)];
        }

        return $trucks->map(function ($t) use ($driverId, $driverProfile) {
            return $this->formatDriverTruckPayload($t, $driverId, $driverProfile);
        })->values()->all();
    }

    /**
     * Get the current driver's main truck details.
     */
    public function getDriverTruck(Request $request)
    {
        $driverId = (int) $this->resolveDriverId($request);
        $driver = User::find($driverId);
        $driverProfile = $this->ensureDriverInitialTruck($driverId, $driver);

        $truck = DriverTruck::with(['truckType', 'truckSubType', 'truckBrand', 'truckModel'])
            ->where('driver_id', $driverId)
            ->where('is_default', 1)
            ->first()
            ?: DriverTruck::with(['truckType', 'truckSubType', 'truckBrand', 'truckModel'])
                ->where('driver_id', $driverId)
                ->latest('id')
                ->first();

        return response()->json([
            'status'  => true,
            'message' => 'Driver truck retrieved successfully',
            'data'    => $this->formatDriverTruckPayload($truck, $driverId, $driverProfile),
        ], 200);
    }

    /**
     * List all trucks registered for the driver, with the active Main Truck first.
     */
    public function getDriverTrucks(Request $request)
    {
        $driverId = (int) $this->resolveDriverId($request);
        $driver = User::find($driverId);
        $driverProfile = $this->ensureDriverInitialTruck($driverId, $driver);
        $list = $this->buildDriverTrucksList($driverId, $driverProfile);

        $mainTruck = null;
        foreach ($list as $item) {
            if (!empty($item['is_default'])) {
                $mainTruck = $item;
                break;
            }
        }
        if (!$mainTruck && !empty($list)) {
            $mainTruck = $list[0];
        }

        return response()->json([
            'status'     => true,
            'message'    => 'Driver trucks retrieved successfully',
            'total'      => count($list),
            'main_truck' => $mainTruck,
            'data'       => $list,
        ], 200);
    }

    /**
     * Add a new truck to the driver's fleet, optionally setting it as the Main Truck for requests.
     */
    public function addDriverTruck(Request $request)
    {
        $driverId = (int) $this->resolveDriverId($request);
        $driver = User::find($driverId);

        $validator = Validator::make($request->all(), [
            'truck_type_id'     => 'required|exists:truck_types,id',
            'truck_sub_type_id' => 'nullable|exists:truck_sub_types,id',
            'plate_number'      => 'required|string|max:50',
            'model_year'        => 'nullable|string|max:10',
            'axles_count'       => 'nullable|integer|min:1|max:10',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $truckTypeId = (int) $request->input('truck_type_id');
        $truckSubTypeId = $request->filled('truck_sub_type_id') ? (int) $request->input('truck_sub_type_id') : null;
        if ($truckSubTypeId !== null) {
            $validSub = TruckSubType::where('id', $truckSubTypeId)->where('truck_type_id', $truckTypeId)->exists();
            if (!$validSub) {
                $truckSubTypeId = null;
            }
        }

        $driverProfile = null;
        $truck = null;

        DB::transaction(function () use ($driverId, $driver, $request, $truckTypeId, $truckSubTypeId, &$driverProfile, &$truck) {
            $driverProfile = $this->ensureDriverInitialTruck($driverId, $driver);
            $existingCount = DriverTruck::where('driver_id', $driverId)->count();
            $reqDefault = filter_var(
                $request->input('is_default', $request->input('set_as_main', false)),
                FILTER_VALIDATE_BOOLEAN
            );
            $makeDefault = $existingCount === 0 || $reqDefault;

            if ($makeDefault) {
                DriverTruck::where('driver_id', $driverId)->update(['is_default' => 0]);
            }

            $plateMeta = $this->resolvePlateWithCountry($request, (string) $request->input('plate_number'));

            $truck = new DriverTruck();
            $truck->driver_id = $driverId;
            $truck->truck_type_id = $truckTypeId;
            $truck->truck_sub_type_id = $truckSubTypeId;
            $truck->plate_number = $plateMeta['plate_number'];
            if (Schema::hasColumn('driver_trucks', 'plate_country_id')) {
                $truck->plate_country_id = $plateMeta['plate_country_id'];
            }
            if (Schema::hasColumn('driver_trucks', 'plate_country_code')) {
                $truck->plate_country_code = $plateMeta['plate_country_code'];
            }
            $truck->manufacturing_year = $request->filled('model_year') ? (int) preg_replace('/\D/', '', (string) $request->input('model_year')) : null;
            $truck->axles_count = $request->filled('axles_count') ? (int) $request->input('axles_count') : null;
            $truck->is_default = $makeDefault ? 1 : 0;
            $truck->is_verified = 0;
            $truck->save();

            if ($makeDefault) {
                $this->syncMainTruckToProfile($driverId, $truck);
                $driverProfile = DriverProfile::where('user_id', $driverId)->first();
            }
        });

        $truck->load(['truckType', 'truckSubType', 'truckBrand', 'truckModel']);
        $list = $this->buildDriverTrucksList($driverId, $driverProfile);

        return response()->json([
            'status'  => true,
            'message' => 'Truck added successfully',
            'data'    => $this->formatDriverTruckPayload($truck, $driverId, $driverProfile),
            'trucks'  => $list,
        ], 201);
    }

    /**
     * Update the driver's main (default) truck specifications.
     */
    public function updateDriverTruck(Request $request)
    {
        return $this->saveDriverTruckUpdate($request, null);
    }

    /**
     * Update a specific truck in the driver's fleet by ID.
     */
    public function updateDriverTruckById(Request $request, $id)
    {
        return $this->saveDriverTruckUpdate($request, (int) $id);
    }

    /**
     * Shared update helper for both main truck endpoint and truck-by-ID endpoint.
     */
    private function saveDriverTruckUpdate(Request $request, ?int $truckId = null)
    {
        $driverId = (int) $this->resolveDriverId($request);
        $driver = User::find($driverId);

        $validator = Validator::make($request->all(), [
            'truck_type_id'     => 'required|exists:truck_types,id',
            'truck_sub_type_id' => 'nullable|exists:truck_sub_types,id',
            'plate_number'      => 'nullable|string|max:50',
            'model_year'        => 'nullable|string|max:10',
            'axles_count'       => 'nullable|integer|min:1|max:10',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $truckTypeId = (int) $request->input('truck_type_id');
        $truckSubTypeId = $request->filled('truck_sub_type_id') ? (int) $request->input('truck_sub_type_id') : null;
        if ($truckSubTypeId !== null) {
            $validSub = TruckSubType::where('id', $truckSubTypeId)->where('truck_type_id', $truckTypeId)->exists();
            if (!$validSub) {
                $truckSubTypeId = null;
            }
        }

        $notFound = false;
        $truck = null;
        $driverProfile = null;

        DB::transaction(function () use ($driverId, $driver, $request, $truckId, $truckTypeId, $truckSubTypeId, &$notFound, &$truck, &$driverProfile) {
            $driverProfile = $this->ensureDriverInitialTruck($driverId, $driver);

            if ($truckId !== null && $truckId > 0) {
                $truck = DriverTruck::where('driver_id', $driverId)->find($truckId);
                if (!$truck) {
                    $notFound = true;
                    return;
                }
            } else {
                $truck = DriverTruck::where('driver_id', $driverId)->where('is_default', 1)->first()
                    ?: DriverTruck::where('driver_id', $driverId)->latest('id')->first();
                if (!$truck) {
                    $truck = new DriverTruck();
                    $truck->driver_id = $driverId;
                    $truck->is_default = 1;
                }
            }

            $truck->truck_type_id = $truckTypeId;
            $truck->truck_sub_type_id = $truckSubTypeId;

            if ($request->filled('plate_number')) {
                $plateMeta = $this->resolvePlateWithCountry($request, (string) $request->input('plate_number'));
                $truck->plate_number = $plateMeta['plate_number'];
                if (Schema::hasColumn('driver_trucks', 'plate_country_id') && ($request->filled('plate_country_id') || $request->filled('plate_country_code'))) {
                    $truck->plate_country_id = $plateMeta['plate_country_id'];
                }
                if (Schema::hasColumn('driver_trucks', 'plate_country_code') && ($request->filled('plate_country_id') || $request->filled('plate_country_code'))) {
                    $truck->plate_country_code = $plateMeta['plate_country_code'];
                }
            }
            if ($request->filled('model_year')) {
                $yearNum = (int) preg_replace('/\D/', '', (string) $request->input('model_year'));
                $truck->manufacturing_year = $yearNum > 0 ? $yearNum : null;
            }
            if ($request->filled('axles_count')) {
                $truck->axles_count = (int) $request->input('axles_count');
            }

            if ($request->has('is_default') || $request->has('set_as_main')) {
                $reqDefault = filter_var(
                    $request->input('is_default', $request->input('set_as_main', false)),
                    FILTER_VALIDATE_BOOLEAN
                );
                if ($reqDefault) {
                    DriverTruck::where('driver_id', $driverId)
                        ->where('id', '!=', $truck->id)
                        ->update(['is_default' => 0]);
                    $truck->is_default = 1;
                }
            }

            $truck->save();

            if ($truck->is_default) {
                $this->syncMainTruckToProfile($driverId, $truck);
                $driverProfile = DriverProfile::where('user_id', $driverId)->first();
            }
        });

        if ($notFound) {
            return response()->json([
                'status'  => false,
                'message' => 'Truck not found for this driver',
            ], 404);
        }

        $truck->load(['truckType', 'truckSubType', 'truckBrand', 'truckModel']);
        $list = $this->buildDriverTrucksList($driverId, $driverProfile);

        return response()->json([
            'status'  => true,
            'message' => 'Driver truck updated successfully',
            'data'    => $this->formatDriverTruckPayload($truck, $driverId, $driverProfile),
            'trucks'  => $list,
        ], 200);
    }

    /**
     * Designate a registered truck as the driver's Main Truck (used to match incoming trip requests).
     */
    public function setMainDriverTruck(Request $request, $id)
    {
        $driverId = (int) $this->resolveDriverId($request);
        $driver = User::find($driverId);
        $driverProfile = $this->ensureDriverInitialTruck($driverId, $driver);

        $truck = DriverTruck::where('driver_id', $driverId)->find((int) $id);
        if (!$truck) {
            return response()->json([
                'status'  => false,
                'message' => 'Truck not found for this driver',
            ], 404);
        }

        DB::transaction(function () use ($driverId, $truck, &$driverProfile) {
            DriverTruck::where('driver_id', $driverId)->update(['is_default' => 0]);
            $truck->is_default = 1;
            $truck->save();
            $this->syncMainTruckToProfile($driverId, $truck);
            $driverProfile = DriverProfile::where('user_id', $driverId)->first();
        });

        $list = $this->buildDriverTrucksList($driverId, $driverProfile);
        $truck->load(['truckType', 'truckSubType', 'truckBrand', 'truckModel']);

        return response()->json([
            'status'     => true,
            'message'    => 'Main truck updated successfully. Trip requests will now match this truck.',
            'main_truck' => $this->formatDriverTruckPayload($truck, $driverId, $driverProfile),
            'data'       => $list,
        ], 200);
    }

    /**
     * Remove a secondary truck from the driver's fleet.
     */
    public function deleteDriverTruck(Request $request, $id)
    {
        $driverId = (int) $this->resolveDriverId($request);
        $driver = User::find($driverId);
        $driverProfile = $this->ensureDriverInitialTruck($driverId, $driver);

        $truck = DriverTruck::where('driver_id', $driverId)->find((int) $id);
        if (!$truck) {
            return response()->json([
                'status'  => false,
                'message' => 'Truck not found for this driver',
            ], 404);
        }

        if (DriverTruck::where('driver_id', $driverId)->count() <= 1) {
            return response()->json([
                'status'  => false,
                'message' => 'You must keep at least one registered truck.',
            ], 422);
        }

        DB::transaction(function () use ($driverId, $truck, &$driverProfile) {
            $wasDefault = (bool) $truck->is_default;
            $truck->delete();
            if ($wasDefault) {
                $replacement = DriverTruck::where('driver_id', $driverId)->latest('id')->first();
                if ($replacement) {
                    $replacement->is_default = 1;
                    $replacement->save();
                    $this->syncMainTruckToProfile($driverId, $replacement);
                }
                $driverProfile = DriverProfile::where('user_id', $driverId)->first();
            }
        });

        $list = $this->buildDriverTrucksList($driverId, $driverProfile);

        return response()->json([
            'status'  => true,
            'message' => 'Truck removed successfully',
            'data'    => $list,
        ], 200);
    }

    /**
     * List all shared documents (sent by Customer during booking/mid-trip or by Administration) for this driver.
     */
    public function sharedDocuments(Request $request)
    {
        $driverId = (int) $this->resolveDriverId($request);
        $summary = \App\Services\DriverSharedDocumentService::listForDriver($driverId);

        return response()->json([
            'status'                => true,
            'message'               => 'Driver shared documents retrieved successfully',
            'unread_count'          => $summary['unread_count'],
            'unread_customer_count' => $summary['unread_customer_count'],
            'unread_admin_count'    => $summary['unread_admin_count'],
            'data'                  => $summary['documents'],
        ], 200);
    }

    /**
     * Mark a shared document (or all unread documents when doc_id === "all") as seen by this driver.
     */
    public function markSharedDocumentSeen(Request $request)
    {
        $driverId = (int) $this->resolveDriverId($request);
        $docId = trim((string) $request->input('doc_id', ''));
        $orderId = $request->filled('order_id') && is_numeric($request->input('order_id'))
            ? (int) $request->input('order_id')
            : null;

        if ($docId === '') {
            return response()->json([
                'status'  => false,
                'message' => 'doc_id is required',
            ], 422);
        }

        \App\Services\DriverSharedDocumentService::markSeenByDriver($driverId, $docId, $orderId);
        $summary = \App\Services\DriverSharedDocumentService::listForDriver($driverId);

        return response()->json([
            'status'                => true,
            'message'               => 'Document marked as seen',
            'unread_count'          => $summary['unread_count'],
            'unread_customer_count' => $summary['unread_customer_count'],
            'unread_admin_count'    => $summary['unread_admin_count'],
            'data'                  => $summary['documents'],
        ], 200);
    }

    /**
     * Helper to resolve driver ID consistently.
     */
    private function resolveDriverId(Request $request)
    {
        return $this->resolveRequestDriverId($request, true);
    }
}
