<?php

namespace App\Services;

use App\Models\DriverTruck;
use App\Models\ScheduledTrip;
use App\Models\ScheduledTripDriverInvitation;
use App\Models\ScheduledTripOrder;
use App\Models\Shipment;
use App\Models\User;
use App\Notifications\CustomerActivityNotification;

class CustomerTripNotificationService
{
    /**
     * Resolve the driver's default truck ID if none was explicitly attached to the invitation.
     */
    public static function resolveDefaultTruckId(int $driverId): ?int
    {
        if ($driverId <= 0) {
            return null;
        }
        $truck = DriverTruck::where('driver_id', $driverId)->where('is_default', 1)->first()
            ?: DriverTruck::where('driver_id', $driverId)->latest('id')->first();

        return $truck ? (int) $truck->id : null;
    }

    /**
     * Compute required/accepted/remaining truck slots for an order or scheduled trip.
     */
    public static function computeFleetStats(?ScheduledTripOrder $order, ?ScheduledTrip $trip = null): array
    {
        if ($order) {
            $required = max(1, (int) ($order->number_of_trucks ?: $order->booked_capacity ?: 1));
            $accepted = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                ->whereIn('status', ['accepted', 'completed'])
                ->count();
            if ($accepted === 0 && $order->driver_id) {
                $accepted = 1;
            }
        } elseif ($trip) {
            $required = max(1, (int) ($trip->number_of_trucks ?: 1));
            $accepted = ScheduledTripDriverInvitation::where('scheduled_trip_id', $trip->id)
                ->whereNull('scheduled_trip_order_id')
                ->whereIn('status', ['accepted', 'completed'])
                ->count();
            if ($accepted === 0 && $trip->driver_id) {
                $accepted = 1;
            }
        } else {
            $required = 1;
            $accepted = 1;
        }

        $remaining = max(0, $required - $accepted);

        return [
            'required'  => $required,
            'accepted'  => $accepted,
            'remaining' => $remaining,
        ];
    }

    /**
     * Notify customer(s) in-app whenever a driver accepts a scheduled trip or scheduled trip order.
     */
    public static function notifyScheduledTripAccepted(
        ?ScheduledTripOrder $order,
        ?ScheduledTrip $trip,
        int $driverId,
        ?User $driverUser = null,
        ?array $fleetOverride = null
    ): void {
        try {
            $driver = $driverUser ?: User::find($driverId);
            $driverName = $driver
                ? trim(($driver->fname ?? '') . ' ' . ($driver->lname ?? ''))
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
                $fleet = $fleetOverride ?? self::computeFleetStats($targetOrder, $targetTrip);

                $originCity = $targetTrip && $targetTrip->route && $targetTrip->route->originCity
                    ? ($targetTrip->route->originCity->name_en ?: $targetTrip->route->originCity->name_ar)
                    : ($targetOrder->pickupCity ? ($targetOrder->pickupCity->name_en ?: $targetOrder->pickupCity->name_ar) : 'Pick-Up');
                $destCity = $targetTrip && $targetTrip->route && $targetTrip->route->destinationCity
                    ? ($targetTrip->route->destinationCity->name_en ?: $targetTrip->route->destinationCity->name_ar)
                    : ($targetOrder->dropoffCity ? ($targetOrder->dropoffCity->name_en ?: $targetOrder->dropoffCity->name_ar) : 'Drop-Off');
                $routeText = "{$originCity} → {$destCity}";

                $orderNumber = $targetOrder->order_number ?: ('ORD-' . $targetOrder->id);
                $tripCode = $targetTrip ? ('TRP-' . $targetTrip->id) : ('TRP-' . $targetOrder->id);

                $required = max(1, (int) ($fleet['required'] ?? 1));
                $accepted = max(1, (int) ($fleet['accepted'] ?? 1));
                $remaining = max(0, (int) ($fleet['remaining'] ?? max(0, $required - $accepted)));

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

                $custUser->notify(new CustomerActivityNotification([
                    'title'        => $title,
                    'body'         => $body,
                    'type'         => 'order',
                    'reference_id' => $orderNumber,
                    'action_route' => '/order_tracking_screen',
                    'metadata'     => [
                        'order_id'        => $targetOrder->id,
                        'order_number'    => $orderNumber,
                        'trip_code'       => $tripCode,
                        'stage'           => 'accepted',
                        'driver_id'       => $driverId,
                        'driver_name'     => $driverName,
                        'route_text'      => $routeText,
                        'fleet_accepted'  => $accepted,
                        'fleet_required'  => $required,
                        'fleet_remaining' => $remaining,
                    ],
                ]));
            }
        } catch (\Throwable $e) {
            // Silently ignore notification errors so booking/acceptance never fails
        }
    }

    /**
     * Notify customer in-app when a driver accepts a direct shipment invitation.
     */
    public static function notifyShipmentAccepted(
        ?Shipment $shipment,
        int $driverId,
        ?User $driverUser = null
    ): void {
        try {
            if (!$shipment) {
                return;
            }
            $customerId = $shipment->customer_id ?: ($shipment->user_id ?? null);
            if (!$customerId) {
                return;
            }
            $custUser = User::find($customerId);
            if (!$custUser) {
                return;
            }

            $shipment->loadMissing(['pickupCity', 'dropoffCity']);
            $driver = $driverUser ?: User::find($driverId);
            $driverName = $driver
                ? trim(($driver->fname ?? '') . ' ' . ($driver->lname ?? ''))
                : '';
            if ($driverName === '') {
                $driverName = 'Your driver';
            }

            $originCity = $shipment->pickupCity
                ? ($shipment->pickupCity->name_en ?: $shipment->pickupCity->name_ar)
                : ($shipment->pickup_address ?: 'Pick-Up');
            $destCity = $shipment->dropoffCity
                ? ($shipment->dropoffCity->name_en ?: $shipment->dropoffCity->name_ar)
                : ($shipment->dropoff_address ?: 'Drop-Off');
            $routeText = "{$originCity} → {$destCity}";
            $refCode = $shipment->tracking_number ?: ('SHP-' . $shipment->id);

            $custUser->notify(new CustomerActivityNotification([
                'title'        => "Trip Accepted by Driver · #{$refCode}",
                'body'         => "{$driverName} accepted your shipment on {$routeText} and is heading to pick-up ({$originCity}).",
                'type'         => 'order',
                'reference_id' => $refCode,
                'action_route' => '/order_tracking_screen',
                'metadata'     => [
                    'shipment_id'     => $shipment->id,
                    'tracking_number' => $refCode,
                    'stage'           => 'accepted',
                    'driver_id'       => $driverId,
                    'driver_name'     => $driverName,
                    'route_text'      => $routeText,
                ],
            ]));
        } catch (\Throwable $e) {
            // Silently ignore notification errors
        }
    }
}
