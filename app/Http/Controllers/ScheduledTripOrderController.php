<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ScheduledTripOrder;
use App\Models\ScheduledTrip;
use App\Models\User;
use App\Models\ShipmentType;
use App\Models\ShipmentNature;
use App\Models\TruckType;
use App\Models\TruckSubType;
use App\Models\Country;
use App\Models\City;
use App\Models\Invoice;
use App\Models\WalletTransaction;
use App\Models\ProofOfDelivery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\HeaderUtils;

class ScheduledTripOrderController extends Controller
{
    /**
     * Display all scheduled trip orders with stats, filters & data table.
     */
    public function AllOrders(Request $request)
    {
        $query = ScheduledTripOrder::with([
            'scheduledTrip.route.originCountry',
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCountry',
            'scheduledTrip.route.destinationCity',
            'scheduledTrip.truckType',
            'scheduledTrip.driver',
            'customer.companyProfile',
            'driver',
            'truckType',
            'truckSubType',
            'pickupCity',
            'dropoffCity',
            'invoice',
            'proofOfDelivery'
        ])->latest();

        // Filter by Status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by Scheduled Trip
        if ($request->filled('trip_id')) {
            $query->where('scheduled_trip_id', $request->trip_id);
        }

        // Filter by Customer
        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        // Filter by Payment Status
        if ($request->filled('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }

        // Search Filter
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                  ->orWhere('id', 'like', "%{$search}%")
                  ->orWhere('shipment_name', 'like', "%{$search}%")
                  ->orWhereHas('customer', function($cq) use ($search) {
                      $cq->where('fname', 'like', "%{$search}%")
                         ->orWhere('lname', 'like', "%{$search}%")
                         ->orWhere('email', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%");
                  })
                  ->orWhereHas('scheduledTrip.route.originCity', function($oc) use ($search) {
                      $oc->where('name_en', 'like', "%{$search}%")->orWhere('name_ar', 'like', "%{$search}%");
                  })
                  ->orWhereHas('scheduledTrip.route.destinationCity', function($dc) use ($search) {
                      $dc->where('name_en', 'like', "%{$search}%")->orWhere('name_ar', 'like', "%{$search}%");
                  });
            });
        }

        $orders = $query->get();

        // Statistics
        $stats = [
            'total'       => ScheduledTripOrder::count(),
            'new'         => ScheduledTripOrder::where('status', 'new')->count(),
            'confirmed'   => ScheduledTripOrder::whereIn('status', ['confirmed', 'arrived_pickup', 'loaded'])->count(),
            'in_transit'  => ScheduledTripOrder::whereIn('status', ['in_transit', 'arrived_dropoff'])->count(),
            'delivered'   => ScheduledTripOrder::where('status', 'delivered')->count(),
            'canceled'    => ScheduledTripOrder::where('status', 'canceled')->count(),
            'total_sales' => ScheduledTripOrder::where('status', '!=', 'canceled')->sum('total_price'),
        ];

        $trips     = ScheduledTrip::with(['route.originCity', 'route.destinationCity'])->latest()->get();
        $customers = User::whereIn('role', ['individual_customer', 'company_customer'])->orderBy('fname', 'asc')->get();

        return view('admin.backend.scheduled_trip_order.all_orders', compact('orders', 'stats', 'trips', 'customers'));
    }

    /**
     * Show the Add Scheduled Trip Order 8-Step Wizard.
     */
    public function AddOrder(Request $request)
    {
        // Scheduled trips available for booking
        $trips = ScheduledTrip::with([
            'route.originCountry',
            'route.originCity',
            'route.destinationCountry',
            'route.destinationCity',
            'truckType',
            'truckSubType',
            'shipmentType',
            'shipmentNature',
            'driver'
        ])
        ->whereIn('status', ['published', 'boarding'])
        ->latest()
        ->get();

        $selectedTripId = $request->query('trip_id');

        // If a specific trip was requested that is not in published/boarding, load it too
        if ($selectedTripId && !$trips->contains('id', $selectedTripId)) {
            $extraTrip = ScheduledTrip::with([
                'route.originCountry',
                'route.originCity',
                'route.destinationCountry',
                'route.destinationCity',
                'truckType',
                'truckSubType',
                'shipmentType',
                'shipmentNature',
                'driver'
            ])->find($selectedTripId);

            if ($extraTrip) {
                $trips->prepend($extraTrip);
            }
        }

        $customers       = User::whereIn('role', ['individual_customer', 'company_customer'])
                                ->with('companyProfile')
                                ->orderBy('fname', 'asc')
                                ->get();
        $shipmentTypes   = ShipmentType::orderBy('id', 'asc')->get();
        $shipmentNatures = ShipmentNature::orderBy('id', 'asc')->get();
        $truckTypes      = TruckType::orderBy('id', 'asc')->get();
        $countries       = Country::where('is_active', 1)->orderBy('name_en', 'asc')->get();

        return view('admin.backend.scheduled_trip_order.add_order', compact(
            'trips',
            'selectedTripId',
            'customers',
            'shipmentTypes',
            'shipmentNatures',
            'truckTypes',
            'countries'
        ));
    }

    /**
     * AJAX endpoint to return complete details of a selected Scheduled Trip.
     */
    public function GetTripDataAjax($id)
    {
        $trip = ScheduledTrip::with([
            'route.originCountry',
            'route.originCity',
            'route.destinationCountry',
            'route.destinationCity',
            'truckType',
            'truckSubType',
            'shipmentType',
            'shipmentNature',
            'driver'
        ])->find($id);

        if (!$trip) {
            return response()->json(['status' => 'error', 'message' => 'Scheduled Trip not found'], 404);
        }

        return response()->json([
            'status' => 'success',
            'trip'   => [
                'id'                 => $trip->id,
                'trip_date'          => $trip->trip_date,
                'trip_time'          => $trip->trip_time,
                'price'              => (float) $trip->price,
                'total_capacity'     => (int) $trip->total_capacity,
                'available_capacity' => (int) $trip->available_capacity,
                'status'             => $trip->status,
                'number_of_trucks'   => $trip->number_of_trucks,
                'total_weight_ton'   => $trip->total_weight_ton,
                'customs_clearance'  => (bool) $trip->customs_clearance,
                'notes'              => $trip->notes,
                'driver'             => $trip->driver ? [
                    'id'    => $trip->driver->id,
                    'name'  => $trip->driver->fname . ' ' . $trip->driver->lname,
                    'phone' => $trip->driver->phone,
                ] : null,
                'required_documents' => $trip->required_documents ?: [],
                'truck_type'         => $trip->truckType ? [
                    'id'      => $trip->truckType->id,
                    'name_en' => $trip->truckType->name_en,
                    'name_ar' => $trip->truckType->name_ar,
                ] : null,
                'truck_sub_type'     => $trip->truckSubType ? [
                    'id'      => $trip->truckSubType->id,
                    'name_en' => $trip->truckSubType->name_en,
                    'name_ar' => $trip->truckSubType->name_ar,
                ] : null,
                'shipment_type_id'   => $trip->shipment_type_id,
                'shipment_nature_id' => $trip->shipment_nature_id,
                'shipment_type'      => $trip->shipmentType ? [
                    'id'      => $trip->shipmentType->id,
                    'name_en' => $trip->shipmentType->name_en,
                    'name_ar' => $trip->shipmentType->name_ar,
                ] : null,
                'shipment_nature'    => $trip->shipmentNature ? [
                    'id'      => $trip->shipmentNature->id,
                    'name_en' => $trip->shipmentNature->name_en,
                    'name_ar' => $trip->shipmentNature->name_ar,
                ] : null,
                'route'              => $trip->route ? [
                    'id'                 => $trip->route->id,
                    'quote_type'         => $trip->route->quote_type,
                    'distance_km'        => $trip->route->distance_km,
                    'estimated_duration' => $trip->route->estimated_duration_hours,
                    'origin_country_id'  => $trip->route->origin_country_id,
                    'origin_country'     => $trip->route->originCountry ? $trip->route->originCountry->name_en : null,
                    'origin_city_id'     => $trip->route->origin_city_id,
                    'origin_city'        => $trip->route->originCity ? $trip->route->originCity->name_en : null,
                    'origin_address'     => $trip->route->origin_address ?: ($trip->route->originCity ? $trip->route->originCity->name_en : ''),
                    'origin_lat'         => $trip->route->origin_lat,
                    'origin_lng'         => $trip->route->origin_lng,
                    'destination_country_id' => $trip->route->destination_country_id,
                    'destination_country'    => $trip->route->destinationCountry ? $trip->route->destinationCountry->name_en : null,
                    'destination_city_id'    => $trip->route->destination_city_id,
                    'destination_city'       => $trip->route->destinationCity ? $trip->route->destinationCity->name_en : null,
                    'destination_address'    => $trip->route->destination_address ?: ($trip->route->destinationCity ? $trip->route->destinationCity->name_en : ''),
                    'destination_lat'        => $trip->route->destination_lat,
                    'destination_lng'        => $trip->route->destination_lng,
                ] : null,
            ]
        ]);
    }

    /**
     * Store new scheduled trip order in database with 8-step specs.
     */
    public function StoreOrder(Request $request)
    {
        $request->validate([
            'scheduled_trip_id'     => 'required|exists:scheduled_trips,id',
            'customer_id'           => 'required|exists:users,id',
            'booked_capacity'       => 'required|integer|min:1',
            'shipment_name'         => 'nullable|string|max:255',
            'shipment_description'  => 'nullable|string',
            'shipment_type_id'      => 'nullable',
            'shipment_nature_id'    => 'nullable',
            'length'                => 'nullable|numeric|min:0',
            'width'                 => 'nullable|numeric|min:0',
            'height'                => 'nullable|numeric|min:0',
            'weight'                => 'nullable|numeric|min:0',
            'packages_count'        => 'nullable|integer|min:1',
            'goods_description'     => 'nullable|string',
            'hs_code'               => 'nullable|string|max:50',
            'hs_code_description'   => 'nullable|string',
            'truck_type_id'         => 'nullable',
            'truck_sub_type_id'     => 'nullable',
            'number_of_trucks'      => 'nullable|integer|min:1',
            'special_equipment'     => 'nullable',
            'truck_notes'           => 'nullable|string',
            'pickup_country_id'     => 'nullable',
            'pickup_city_id'        => 'nullable',
            'pickup_area'           => 'nullable|string|max:255',
            'pickup_address'        => 'nullable|string|max:255',
            'pickup_lat'            => 'nullable|numeric',
            'pickup_lng'            => 'nullable|numeric',
            'loading_date'          => 'nullable|date',
            'loading_time'          => 'nullable|string|max:50',
            'loading_time_slot'     => 'nullable|string|max:100',
            'pickup_instructions'   => 'nullable|string',
            'dropoff_country_id'    => 'nullable',
            'dropoff_city_id'       => 'nullable',
            'dropoff_area'          => 'nullable|string|max:255',
            'dropoff_address'       => 'nullable|string|max:255',
            'dropoff_lat'           => 'nullable|numeric',
            'dropoff_lng'           => 'nullable|numeric',
            'receiving_date'        => 'nullable|date',
            'receiving_time'        => 'nullable|string|max:50',
            'receiving_time_slot'   => 'nullable|string|max:100',
            'delivery_instructions' => 'nullable|string',
            'loading_contact_name'  => 'nullable|string|max:255',
            'loading_contact_phone' => 'nullable|string|max:255',
            'arrival_contact_name'  => 'nullable|string|max:255',
            'arrival_contact_phone' => 'nullable|string|max:255',
            'initial_price'         => 'nullable|numeric|min:0',
            'total_price'           => 'nullable|numeric|min:0',
        ], [
            'scheduled_trip_id.required' => 'Please select a Scheduled Trip to link this order.',
            'customer_id.required'       => 'Please select a customer in Step 1.',
            'booked_capacity.required'   => 'Please enter the number of booked capacity units.',
        ]);

        $trip = ScheduledTrip::with('route')->findOrFail($request->scheduled_trip_id);

        $order = new ScheduledTripOrder();

        // Unique order number
        $order->order_number      = 'STO-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -4));
        $order->scheduled_trip_id = $trip->id;
        $order->customer_id       = $request->customer_id;
        // New orders must start unassigned until a driver explicitly accepts the invitation.
        $order->driver_id         = null;

        // Step 2 — Shipment Cargo Details
        $order->shipment_name        = $request->shipment_name ?: ('Cargo for Trip #' . $trip->id);
        $order->shipment_description = $request->shipment_description;
        $order->shipment_type_id     = $request->shipment_type_id ?: null;
        $order->shipment_nature_id   = $request->shipment_nature_id ?: null;
        $order->length               = $request->length ?: null;
        $order->width                = $request->width ?: null;
        $order->height               = $request->height ?: null;
        $order->weight               = $request->weight ?: null;
        $order->packages_count       = $request->packages_count ?? 1;
        $order->goods_description    = $request->goods_description;
        $order->hs_code              = $request->hs_code ?: null;
        $order->hs_code_description  = $request->hs_code_description ?: null;
        $order->is_fragile           = $request->has('is_fragile') ? 1 : 0;

        // Step 3 — Truck Specs (from form or fallback to trip)
        $order->truck_type_id     = $request->truck_type_id ?: $trip->truck_type_id;
        $order->truck_sub_type_id = $request->truck_sub_type_id ?: $trip->truck_sub_type_id;
        $order->number_of_trucks  = $request->filled('number_of_trucks') ? max(1, (int) $request->number_of_trucks) : 1;

        if ($request->filled('special_equipment')) {
            $equip = $request->special_equipment;
            $order->special_equipment = is_array($equip) ? json_encode(array_values($equip)) : $equip;
        }

        if ($request->filled('truck_notes')) {
            $order->truck_notes = $request->truck_notes;
            if (empty($order->notes)) {
                $order->notes = $request->truck_notes;
            }
        }

        // Step 4 — Pickup Location & Schedule
        $order->pickup_country_id   = $request->pickup_country_id ?: ($trip->route ? $trip->route->origin_country_id : null);
        $order->pickup_city_id      = $request->pickup_city_id ?: ($trip->route ? $trip->route->origin_city_id : null);
        $order->pickup_area         = $request->pickup_area;
        $order->pickup_address      = $request->pickup_address ?: ($request->pickup_area ?: 'Pickup Location Pin');
        $order->pickup_lat          = $request->pickup_lat ?: ($trip->route ? $trip->route->origin_lat : null);
        $order->pickup_lng          = $request->pickup_lng ?: ($trip->route ? $trip->route->origin_lng : null);
        $order->loading_date        = $request->loading_date ?: ($trip->trip_date ?: null);
        $order->loading_time        = $request->loading_time ?: ($trip->trip_time ?: null);
        $order->loading_time_slot   = $request->loading_time_slot ?: 'Afternoon (12:00 - 16:00)';
        $order->pickup_instructions = $request->pickup_instructions;

        // Step 5 — Delivery Location & Schedule
        $order->dropoff_country_id    = $request->dropoff_country_id ?: ($trip->route ? $trip->route->destination_country_id : null);
        $order->dropoff_city_id       = $request->dropoff_city_id ?: ($trip->route ? $trip->route->destination_city_id : null);
        $order->dropoff_area          = $request->dropoff_area;
        $order->dropoff_address       = $request->dropoff_address ?: ($request->dropoff_area ?: 'Delivery Location Pin');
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

        // Step 7 — Pricing & Capacity (aligned with API ScheduledTripOrderController::store)
        $tripPrice   = (float) $trip->price;
        $bookedUnits = max(1, (int) ($request->number_of_trucks ?: $request->booked_capacity ?: 1));
        $order->number_of_trucks = $bookedUnits;
        $order->booked_capacity  = $bookedUnits;

        $effectiveDriverPrice = $request->filled('driver_price') && (float) $request->driver_price > 0
            ? (float) $request->driver_price
            : ((float) ($trip->driver_price ?? 0) > 0 ? (float) $trip->driver_price : $tripPrice);
        $order->driver_price = $effectiveDriverPrice;
        $order->driver_payment_type = in_array($request->driver_payment_type, ['full_after', 'split_50_50'], true)
            ? $request->driver_payment_type
            : (in_array($trip->driver_payment_type, ['full_after', 'split_50_50'], true) ? $trip->driver_payment_type : 'full_after');

        $additionsSum = 0.0;
        $rawAdditions = $trip->pricing_additions;
        if (is_string($rawAdditions)) {
            $rawAdditions = json_decode($rawAdditions, true);
        }
        if (is_array($rawAdditions)) {
            foreach ($rawAdditions as $addItem) {
                $additionsSum += (float) ($addItem['amount'] ?? $addItem['price'] ?? 0);
            }
        }
        $computedTotal     = ($tripPrice * $bookedUnits) + $additionsSum;
        $driverPayoutTotal = $effectiveDriverPrice * $bookedUnits;
        $fullOrderTotal    = round($computedTotal + $driverPayoutTotal, 3);

        $order->trip_price    = $tripPrice;
        $order->initial_price = $request->filled('initial_price') ? (float) $request->initial_price : $computedTotal;
        $order->total_price   = $request->filled('total_price') ? (float) $request->total_price : $fullOrderTotal;

        // Status Defaults
        $order->status            = 'new';
        $order->payment_method    = $request->payment_method ?: 'cash';
        $isCreditPayment          = in_array(strtolower($order->payment_method), ['credit', 'wallet']);
        $customer                 = $order->customer_id ? User::find($order->customer_id) : null;

        if ($isCreditPayment && $customer && (float) ($customer->credit ?? 0) < (float) $order->total_price) {
            return redirect()->back()->withInput()->with([
                'message'    => 'Insufficient customer Salasil Wallet balance (' . number_format((float) ($customer->credit ?? 0), 3) . ' KWD) for order total (' . number_format((float) $order->total_price, 3) . ' KWD).',
                'alert-type' => 'error',
            ]);
        }
        $order->payment_status = $isCreditPayment ? 'paid' : ($request->payment_status ?: 'unpaid');
        $order->customs_clearance = $request->has('customs_clearance') ? (bool) $request->customs_clearance : (bool) ($trip->customs_clearance ?? true);

        // Step 7 — Uploaded Documents Handling
        $savedDocuments = [];
        if ($request->hasFile('order_documents_files')) {
            $files   = $request->file('order_documents_files');
            $titles  = $request->input('order_documents_titles', []);
            $reqList = $request->input('order_documents_is_required', []);

            foreach ($files as $idx => $file) {
                if ($file && $file->isValid()) {
                    $originalName = $file->getClientOriginalName();
                    $ext          = strtolower($file->getClientOriginalExtension());
                    $fileSizeKb   = round($file->getSize() / 1024, 1);
                    $fileSizeStr  = $fileSizeKb > 1024 ? (round($fileSizeKb / 1024, 2) . ' MB') : ($fileSizeKb . ' KB');
                    $title        = isset($titles[$idx]) && !empty($titles[$idx]) ? $titles[$idx] : ('Document ' . ($idx + 1));
                    $isRequired   = isset($reqList[$idx]) && $reqList[$idx] == '1';

                    $safeName     = time() . '_' . uniqid() . '.' . $ext;
                    $uploadPath   = 'upload/order_documents/';

                    if (!file_exists(public_path($uploadPath))) {
                        mkdir(public_path($uploadPath), 0777, true);
                    }

                    $file->move(public_path($uploadPath), $safeName);

                    $savedDocuments[] = [
                        'title'         => $title,
                        'file_name'     => $safeName,
                        'file_path'     => $uploadPath . $safeName,
                        'original_name' => $originalName,
                        'file_size'     => $fileSizeStr,
                        'file_type'     => $ext,
                        'is_required'   => $isRequired,
                        'uploaded_at'   => now()->toDateTimeString(),
                    ];
                }
            }
        }
        $order->documents = count($savedDocuments) ? $savedDocuments : null;

        $customer = $order->customer_id ? User::find($order->customer_id) : null;
        DB::transaction(function () use ($order, $trip, $bookedUnits, $isCreditPayment, $customer) {
            $order->save();

            // Decrement available capacity on the scheduled trip
            if ($trip->available_capacity >= $bookedUnits) {
                $trip->decrement('available_capacity', $bookedUnits);
            } else {
                $trip->update(['available_capacity' => 0]);
            }

            // Deduct user credit and record wallet transaction if paid via credit
            if ($isCreditPayment && $customer) {
                $orderTotal = (float) $order->total_price;
                $customer->decrement('credit', $orderTotal);
                $newBalance = (float) $customer->fresh()->credit;

                WalletTransaction::create([
                    'user_id'                 => $customer->id,
                    'amount'                  => $orderTotal,
                    'type'                    => 'withdrawal',
                    'balance_after'           => $newBalance,
                    'description'             => 'Credit payment for Scheduled Trip Order #' . $order->order_number,
                    'scheduled_trip_id'       => $trip->id,
                    'scheduled_trip_order_id' => $order->id,
                ]);
            }

            // ── Auto Generate Invoice for Scheduled Trip Order (no hardcoded tax) ──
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

        try {
            \App\Services\AdminNotificationService::newOrderCreated($order);
        } catch (\Throwable $ignoreAdminNotif) {}

        $notification = [
            'message'    => 'Scheduled Trip Order ' . $order->order_number . ' Created Successfully!',
            'alert-type' => 'success'
        ];

        return redirect()->route('all.scheduled.trip.orders')->with($notification);
    }

    /**
     * AJAX endpoint to fetch full order specs for the modal preview.
     */
    public function GetOrderDetailsAjax($id)
    {
        $order = ScheduledTripOrder::with([
            'scheduledTrip.route.originCountry',
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCountry',
            'scheduledTrip.route.destinationCity',
            'scheduledTrip.driver',
            'customer.companyProfile',
            'driver',
            'driverInvitations.driver.driverProfile',
            'driverInvitations.driverTruck',
            'truckType',
            'truckSubType',
            'shipmentType',
            'shipmentNature',
            'pickupCountry',
            'pickupCity',
            'dropoffCountry',
            'dropoffCity',
            'invoice',
            'proofOfDelivery'
        ])->find($id);

        if (!$order) {
            return response()->json(['status' => 'error', 'message' => 'Order not found'], 404);
        }

        // Attach normalized metadata, read-receipts, and safe view/download URLs to each document item
        $normalizedDocs = \App\Services\DriverSharedDocumentService::normalizeOrderDocumentsList($order);
        foreach ($normalizedDocs as $idx => &$d) {
            $d['view_url']     = route('view.scheduled.trip.order.document', ['id' => $order->id, 'index' => $idx]);
            $d['download_url'] = route('download.scheduled.trip.order.document', ['id' => $order->id, 'index' => $idx]);
        }
        $order->documents = $normalizedDocs;

        // Attach accepted/assigned drivers list for targeted document sending
        $assignedDriversList = [];
        if ($order->relationLoaded('driverInvitations')) {
            foreach ($order->driverInvitations->whereIn('status', ['accepted', 'completed']) as $inv) {
                if ($inv->driver) {
                    $plate = optional($inv->driverTruck)->plate_number ?: optional($inv->driver->driverProfile)->plate_number;
                    $assignedDriversList[] = [
                        'driver_id'   => $inv->driver->id,
                        'driver_name' => trim(($inv->driver->fname ?? '') . ' ' . ($inv->driver->lname ?? '')) ?: ('Driver #' . $inv->driver->id),
                        'truck_plate' => $plate,
                    ];
                }
            }
        }
        if (empty($assignedDriversList) && $order->driver && !in_array(strtolower((string) $order->status), ['new', 'pending', 'canceled', 'cancelled'], true)) {
            $assignedDriversList[] = [
                'driver_id'   => $order->driver->id,
                'driver_name' => trim(($order->driver->fname ?? '') . ' ' . ($order->driver->lname ?? '')) ?: ('Driver #' . $order->driver->id),
                'truck_plate' => optional($order->driver->driverProfile)->plate_number,
            ];
        }
        $order->setAttribute('assigned_drivers_list', $assignedDriversList);

        $rawExt = $order->external_drivers;
        if (is_string($rawExt)) {
            $decodedExt = json_decode($rawExt, true);
            $rawExt = is_array($decodedExt) ? $decodedExt : [];
        }
        $order->setAttribute('external_drivers_list', is_array($rawExt) ? array_values(array_filter($rawExt, 'is_array')) : []);

        return response()->json(['status' => 'success', 'order' => $order]);
    }

    /**
     * AJAX endpoint to fetch full Proof of Delivery (POD) details for dedicated modal/certificate.
     */
    public function GetOrderPodAjax($id)
    {
        $order = ScheduledTripOrder::with([
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCity',
            'scheduledTrip.driver',
            'customer.companyProfile',
            'driver',
            'truckType',
            'truckSubType',
            'pickupCity',
            'dropoffCity',
            'proofOfDelivery'
        ])->find($id);

        if (!$order) {
            return response()->json(['status' => 'error', 'message' => 'Order not found'], 404);
        }

        $pod = $order->proofOfDelivery;
        if (!$pod && $order->scheduledTrip) {
            // Check if POD exists on the linked trip
            $pod = ProofOfDelivery::where('scheduled_trip_id', $order->scheduledTrip->id)->latest()->first();
        }

        return response()->json([
            'status' => 'success',
            'order'  => $order,
            'pod'    => $pod,
        ]);
    }

    /**
     * Safely preview an uploaded document inline (image, pdf, etc.)
     */
    public function ViewOrderDocument($id, $index)
    {
        try {
            $order = ScheduledTripOrder::find($id);
            if (!$order) {
                return $this->renderDocumentNotFoundResponse('Order #' . $id . ' not found.', 404);
            }

            $docs = $order->documents;
            if (!is_array($docs) || !isset($docs[$index])) {
                return $this->renderDocumentNotFoundResponse('Document record index [' . $index . '] not found for Order #' . $id . '.', 404);
            }

            $doc = $docs[$index];
            $filePath = $doc['file_path'] ?? '';

            // If it is a remote URL, redirect or resolve
            if (str_starts_with($filePath, 'http://') || str_starts_with($filePath, 'https://')) {
                $resolvedPath = $this->resolveDocumentDiskPath($filePath);
                if (!$resolvedPath || !@file_exists($resolvedPath)) {
                    return redirect()->away($filePath);
                }
            } else {
                $resolvedPath = $this->resolveDocumentDiskPath($filePath);
            }

            if (!$resolvedPath || !@file_exists($resolvedPath)) {
                return $this->renderDocumentNotFoundResponse(
                    'Document file not found on server storage.',
                    404,
                    $doc,
                    $order
                );
            }

            $rawFileName = $doc['original_name'] ?? $doc['file_name'] ?? basename($resolvedPath);
            $mime = $this->safeMimeType($resolvedPath);

            $headers = [
                'Content-Type' => $mime,
                'Content-Disposition' => $this->safeDispositionHeader('inline', $rawFileName, $index),
                'Cache-Control' => 'public, max-age=86400',
            ];

            return response()->file($resolvedPath, $headers);
        } catch (\Throwable $e) {
            Log::error('ViewOrderDocument error: ' . $e->getMessage(), [
                'order_id' => $id,
                'index'    => $index,
                'trace'    => $e->getTraceAsString(),
            ]);

            return $this->renderDocumentNotFoundResponse(
                'An error occurred while loading this document: ' . $e->getMessage(),
                500
            );
        }
    }

    /**
     * Download an uploaded order document
     */
    public function DownloadOrderDocument($id, $index)
    {
        try {
            $order = ScheduledTripOrder::find($id);
            if (!$order) {
                return abort(404, 'Order not found');
            }

            $docs = $order->documents;
            if (!is_array($docs) || !isset($docs[$index])) {
                return abort(404, 'Document record not found');
            }

            $doc = $docs[$index];
            $filePath = $doc['file_path'] ?? '';

            if (str_starts_with($filePath, 'http://') || str_starts_with($filePath, 'https://')) {
                $resolvedPath = $this->resolveDocumentDiskPath($filePath);
                if (!$resolvedPath || !@file_exists($resolvedPath)) {
                    return redirect()->away($filePath);
                }
            } else {
                $resolvedPath = $this->resolveDocumentDiskPath($filePath);
            }

            if (!$resolvedPath || !@file_exists($resolvedPath)) {
                return abort(404, 'Document file not found on server disk');
            }

            $rawFileName = $doc['original_name'] ?? $doc['file_name'] ?? basename($resolvedPath);
            $mime = $this->safeMimeType($resolvedPath);

            $headers = [
                'Content-Type' => $mime,
                'Content-Disposition' => $this->safeDispositionHeader('attachment', $rawFileName, $index),
            ];

            return response()->file($resolvedPath, $headers);
        } catch (\Throwable $e) {
            Log::error('DownloadOrderDocument error: ' . $e->getMessage(), [
                'order_id' => $id,
                'index'    => $index,
                'trace'    => $e->getTraceAsString(),
            ]);

            return abort(500, 'Unable to download document: ' . $e->getMessage());
        }
    }

    /**
     * Helper to resolve document disk path from public_path, upload/order_documents, or absolute path
     */
    private function resolveDocumentDiskPath(?string $filePath): ?string
    {
        if (empty($filePath)) return null;

        // If it is a URL, extract path component
        if (str_starts_with($filePath, 'http://') || str_starts_with($filePath, 'https://')) {
            $parsed = parse_url($filePath, PHP_URL_PATH);
            if ($parsed) {
                $filePath = $parsed;
            }
        }

        $clean = ltrim($filePath, '/');
        // If path starts with public/, strip it for relative path checks
        $cleanNoPublic = preg_replace('#^public/#', '', $clean);
        $base = basename($clean);

        $candidates = [
            // Standard public_path
            public_path($clean),
            public_path($cleanNoPublic),
            public_path('upload/order_documents/' . $base),
            
            // Base path public/
            base_path('public/' . $clean),
            base_path('public/' . $cleanNoPublic),
            base_path('public/upload/order_documents/' . $base),

            // cPanel public_html/
            base_path('../public_html/' . $clean),
            base_path('../public_html/' . $cleanNoPublic),
            base_path('../public_html/upload/order_documents/' . $base),
            base_path('../../public_html/' . $clean),
            base_path('../../public_html/' . $cleanNoPublic),
            base_path('../../public_html/upload/order_documents/' . $base),

            // Storage public
            storage_path('app/public/' . $clean),
            storage_path('app/public/' . $cleanNoPublic),
            storage_path('app/public/upload/order_documents/' . $base),
            storage_path('app/' . $clean),
        ];

        if (isset($_SERVER['DOCUMENT_ROOT']) && !empty($_SERVER['DOCUMENT_ROOT'])) {
            $docRoot = rtrim($_SERVER['DOCUMENT_ROOT'], '/');
            $candidates[] = $docRoot . '/' . $clean;
            $candidates[] = $docRoot . '/' . $cleanNoPublic;
            $candidates[] = $docRoot . '/upload/order_documents/' . $base;
        }

        // Direct absolute path
        $candidates[] = $filePath;

        foreach ($candidates as $cand) {
            if (!empty($cand) && @file_exists($cand) && !@is_dir($cand)) {
                return realpath($cand) ?: $cand;
            }
        }

        return null;
    }

    /**
     * Safely determine MIME type without triggering PHP warnings
     */
    private function safeMimeType(string $path, string $fallbackExt = ''): string
    {
        $mime = null;
        if (function_exists('mime_content_type')) {
            $mime = @mime_content_type($path);
        }
        if (!$mime && class_exists('\Illuminate\Support\Facades\File')) {
            try {
                $mime = File::mimeType($path);
            } catch (\Throwable $e) {}
        }
        if (!$mime) {
            $ext = strtolower($fallbackExt ?: pathinfo($path, PATHINFO_EXTENSION));
            $map = [
                'pdf'  => 'application/pdf',
                'jpg'  => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png'  => 'image/png',
                'webp' => 'image/webp',
                'gif'  => 'image/gif',
                'svg'  => 'image/svg+xml',
                'doc'  => 'application/msword',
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'xls'  => 'application/vnd.ms-excel',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ];
            $mime = $map[$ext] ?? 'application/octet-stream';
        }
        return $mime;
    }

    /**
     * Build RFC-compliant Content-Disposition header with safe ASCII fallback and UTF-8 encoding
     */
    private function safeDispositionHeader(string $type, string $rawFileName, $index = 0): string
    {
        $ext = pathinfo($rawFileName, PATHINFO_EXTENSION);
        $nameOnly = pathinfo($rawFileName, PATHINFO_FILENAME);

        // Sanitize ASCII fallback name
        $asciiName = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', $nameOnly);
        $asciiName = trim($asciiName, '_');
        if (empty($asciiName)) {
            $asciiName = 'document_' . ($index + 1);
        }
        $fallbackFilename = $ext ? ($asciiName . '.' . $ext) : $asciiName;

        try {
            return HeaderUtils::makeDisposition(
                $type === 'attachment' ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE,
                $rawFileName,
                $fallbackFilename
            );
        } catch (\Throwable $e) {
            return $type . '; filename="' . $fallbackFilename . '"';
        }
    }

    /**
     * Render a clean, user-friendly fallback response when a document is missing or error occurs.
     */
    private function renderDocumentNotFoundResponse(
        string $message,
        int $statusCode = 404,
        ?array $doc = null,
        ?ScheduledTripOrder $order = null
    ) {
        $request = request();

        // 1. If AJAX or API call, return JSON
        if ($request->wantsJson() || $request->isXmlHttpRequest() || $request->is('api/*')) {
            return response()->json([
                'status'   => 'error',
                'message'  => $message,
                'document' => $doc,
            ], $statusCode);
        }

        $fileType = strtolower($doc['file_type'] ?? pathinfo($doc['file_name'] ?? $doc['file_path'] ?? '', PATHINFO_EXTENSION));
        $isImage = in_array($fileType, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg']);

        // 2. If the request was for an image resource (e.g. <img> tag src), return a stylish SVG placeholder
        $accept = $request->header('Accept', '');
        if ($isImage && (str_contains($accept, 'image/') || !str_contains($accept, 'text/html'))) {
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="360" height="220" viewBox="0 0 360 220">'
                 . '<defs><linearGradient id="g" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#0F172A"/><stop offset="100%" stop-color="#1E293B"/></linearGradient></defs>'
                 . '<rect width="100%" height="100%" rx="16" fill="url(#g)"/>'
                 . '<rect x="2" y="2" width="356" height="216" rx="14" fill="none" stroke="#334155" stroke-width="1.5"/>'
                 . '<circle cx="180" cy="72" r="28" fill="#1E293B" stroke="#475569" stroke-width="1.5"/>'
                 . '<path d="M170 82 L190 82 M180 60 L180 76 M180 80 L180 82" stroke="#38BDF8" stroke-width="2.5" stroke-linecap="round"/>'
                 . '<text x="180" y="130" font-family="sans-serif" font-size="14" font-weight="700" fill="#F8FAFC" text-anchor="middle">Document File Missing</text>'
                 . '<text x="180" y="152" font-family="sans-serif" font-size="11" fill="#94A3B8" text-anchor="middle">Physical file not located on storage disk</text>'
                 . '<text x="180" y="174" font-family="sans-serif" font-size="10" fill="#64748B" text-anchor="middle">Salasil Logistics Management</text>'
                 . '</svg>';
            return response($svg, 200, ['Content-Type' => 'image/svg+xml']);
        }

        // 3. For direct tab views, render an elegant HTML status page
        $docTitle    = htmlspecialchars($doc['title'] ?? 'Order Document', ENT_QUOTES, 'UTF-8');
        $fileName    = htmlspecialchars($doc['file_name'] ?? '—', ENT_QUOTES, 'UTF-8');
        $origName    = htmlspecialchars($doc['original_name'] ?? '—', ENT_QUOTES, 'UTF-8');
        $filePath    = htmlspecialchars($doc['file_path'] ?? '—', ENT_QUOTES, 'UTF-8');
        $uploadedAt  = htmlspecialchars($doc['uploaded_at'] ?? '—', ENT_QUOTES, 'UTF-8');
        $orderIdStr  = $order ? ('#' . $order->id) : '—';
        $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
        $backUrl     = route('all.scheduled.trip.orders');

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Document Status - Salasil Logistics</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background: #090D16;
            color: #F8FAFC;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .card {
            background: #0F172A;
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 20px;
            max-width: 580px;
            width: 100%;
            padding: 32px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.6);
        }
        .badge-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            background: rgba(239, 68, 68, 0.12);
            color: #F87171;
            border: 1px solid rgba(239, 68, 68, 0.25);
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 700;
            margin-bottom: 16px;
        }
        h1 { font-size: 1.4rem; font-weight: 800; margin-bottom: 8px; color: #FFFFFF; }
        p.subtitle { color: #94A3B8; font-size: 0.92rem; margin-bottom: 24px; line-height: 1.5; }
        .info-box {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 24px;
        }
        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            font-size: 0.86rem;
        }
        .info-row:last-child { border-bottom: none; }
        .info-label { color: #64748B; font-weight: 500; }
        .info-val { color: #E2E8F0; font-weight: 600; text-align: right; max-width: 60%; word-break: break-all; }
        .actions { display: flex; gap: 12px; flex-wrap: wrap; }
        .btn {
            flex: 1;
            min-width: 140px;
            padding: 12px 20px;
            border-radius: 10px;
            font-size: 0.9rem;
            font-weight: 700;
            text-align: center;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.2s;
            border: none;
        }
        .btn-primary { background: #38BDF8; color: #0F172A; }
        .btn-primary:hover { background: #0EA5E9; }
        .btn-secondary { background: rgba(255, 255, 255, 0.08); color: #F8FAFC; border: 1px solid rgba(255, 255, 255, 0.12); }
        .btn-secondary:hover { background: rgba(255, 255, 255, 0.12); }
    </style>
</head>
<body>
    <div class="card">
        <div class="badge-pill">
            <span>●</span> Document File Unavailable
        </div>
        <h1>Document Preview Unavailable</h1>
        <p class="subtitle">{$safeMessage}</p>

        <div class="info-box">
            <div class="info-row">
                <span class="info-label">Order Number</span>
                <span class="info-val" style="color:#38BDF8;">{$orderIdStr}</span>
            </div>
            <div class="info-row">
                <span class="info-label">Document Title</span>
                <span class="info-val">{$docTitle}</span>
            </div>
            <div class="info-row">
                <span class="info-label">Original Filename</span>
                <span class="info-val">{$origName}</span>
            </div>
            <div class="info-row">
                <span class="info-label">Server Storage Path</span>
                <span class="info-val" style="font-family:monospace;font-size:0.78rem;">{$filePath}</span>
            </div>
            <div class="info-row">
                <span class="info-label">Uploaded At</span>
                <span class="info-val">{$uploadedAt}</span>
            </div>
        </div>

        <div class="actions">
            <a href="{$backUrl}" class="btn btn-primary">Back to Orders</a>
            <button onclick="window.close()" class="btn btn-secondary">Close Tab</button>
        </div>
    </div>
</body>
</html>
HTML;
        return response($html, $statusCode, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * AJAX status updater.
     */
    public function ChangeStatusAjax(Request $request)
    {
        $order = ScheduledTripOrder::with('scheduledTrip')->find($request->order_id);
        if (!$order) {
            return response()->json(['status' => 'error', 'message' => 'Order not found'], 404);
        }

        $previousStatus = strtolower((string) $order->status);
        $order->status = $request->status;
        $order->save();

        if (strtolower((string) $order->status) === 'canceled' && $previousStatus !== 'canceled') {
            \App\Services\OrderFinancialSettlementService::refundCanceledOrderIfPaid($order, $order->scheduledTrip, true);
        } else {
            \App\Services\OrderFinancialSettlementService::syncOrderStatusFinancials($order, (string) $order->status, $previousStatus);
        }

        if ($previousStatus !== strtolower((string) $order->status) && $order->customer_id) {
            try {
                $cust = User::find($order->customer_id);
                if ($cust) {
                    $ordCode = $order->order_number ?: ('STO-' . $order->id);
                    $statusLabel = ucfirst(str_replace('_', ' ', (string) $order->status));
                    $cust->notify(new \App\Notifications\CustomerActivityNotification([
                        'type'         => 'order',
                        'title'        => "Order Status Updated · #{$ordCode}",
                        'body'         => "Your order #{$ordCode} status has been updated to: {$statusLabel}.",
                        'reference_id' => $ordCode,
                        'action_route' => '/order_tracking_screen',
                        'metadata'     => [
                            'order_id'     => $order->id,
                            'order_number' => $ordCode,
                            'stage'        => strtolower((string) $order->status),
                            'status'       => strtolower((string) $order->status),
                        ],
                    ]));
                }
            } catch (\Throwable $ignoreCustStatusNotif) {}
        }

        return response()->json([
            'status'  => 'success',
            'message' => 'Scheduled Trip Order #' . ($order->order_number ?: $order->id) . ' status updated to ' . ucfirst($order->status)
        ]);
    }

    /**
     * Allow Admin to confirm delivery completion for an external driver directly from Admin Order Details modal.
     */
    public function ConfirmExternalDeliveryAjax(Request $request)
    {
        \App\Services\TransportCompanyService::ensureSchema();
        $order = ScheduledTripOrder::find($request->input('order_id'));
        if (!$order) {
            return response()->json(['status' => 'error', 'message' => 'Order not found'], 404);
        }

        $targetExtId = $request->filled('ext_id') ? trim((string) $request->input('ext_id')) : null;
        $rawExt = $order->external_drivers;
        if (is_string($rawExt)) {
            $decoded = json_decode($rawExt, true);
            $rawExt = is_array($decoded) ? $decoded : [];
        }
        $extList = is_array($rawExt) ? array_values(array_filter($rawExt, 'is_array')) : [];
        if (empty($extList)) {
            return response()->json(['status' => 'error', 'message' => 'No external drivers assigned on this order.'], 422);
        }

        $updatedCount = 0;
        foreach ($extList as $idx => $ext) {
            if ($targetExtId === null || ($ext['ext_id'] ?? '') === $targetExtId) {
                $extList[$idx]['status'] = 'completed';
                $extList[$idx]['stage'] = 'delivered';
                $extList[$idx]['completed_at'] = now()->toIso8601String();
                $extList[$idx]['completed_by'] = 'admin';
                $updatedCount++;
            }
        }

        $order->external_drivers = $extList;

        $required = max(1, (int) ($order->number_of_trucks ?: $order->booked_capacity ?: 1));
        $internalCompleted = \App\Models\ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
            ->where(function ($q) {
                $q->where('status', 'completed')->orWhere('driver_stage', 'delivered');
            })
            ->count();
        $externalCompleted = count(array_filter($extList, function ($item) {
            return strtolower((string) ($item['status'] ?? '')) === 'completed'
                || strtolower((string) ($item['stage'] ?? '')) === 'delivered';
        }));

        if (($internalCompleted + $externalCompleted) >= $required) {
            $order->status = 'delivered';
        }
        $order->save();

        try {
            if ($order->customer_id && ($cust = User::find($order->customer_id))) {
                $cust->notify(new \App\Notifications\CustomerActivityNotification([
                    'title'        => 'Delivery Completed & Signed · #' . $order->order_number,
                    'title_en'     => 'External Delivery Confirmed by Administration · #' . $order->order_number,
                    'title_ar'     => 'تم تأكيد إتمام التسليم من الإدارة · #' . $order->order_number,
                    'title_ur'     => 'انتظامیہ کی جانب سے ڈیلیوری مکمل होने کی تصدیق · #' . $order->order_number,
                    'body'         => 'Salasil Administration confirmed delivery completion for your order #' . $order->order_number . '.',
                    'body_en'      => 'Salasil Administration confirmed delivery completion for your order #' . $order->order_number . '.',
                    'body_ar'      => 'قامت إدارة سلاسل بتأكيد إتمام تسليم شحنتك للطلب #' . $order->order_number . '.',
                    'body_ur'      => 'سلاسل انتظامیہ نے آپ کے آرڈر #' . $order->order_number . ' کی ڈیلیوری مکمل ہونے کی تصدیق کر دی ہے۔',
                    'type'         => 'order',
                    'reference_id' => $order->order_number,
                    'action_route' => '/order_tracking_screen',
                    'metadata'     => [
                        'order_id'     => $order->id,
                        'order_number' => $order->order_number,
                        'status'       => $order->status,
                    ],
                ]));
            }
        } catch (\Throwable $ignore) {}

        return response()->json([
            'status'       => 'success',
            'order_status' => $order->status,
            'message'      => 'External driver delivery confirmed (' . $updatedCount . ' truck(s)) — Order status: ' . ucfirst($order->status),
        ]);
    }

    /**
     * Delete order and restore trip available capacity.
     */
    public function DeleteOrder($id)
    {
        $order = ScheduledTripOrder::with('scheduledTrip')->find($id);
        if ($order) {
            $statusLower = strtolower((string) $order->status);
            if (!in_array($statusLower, ['delivered', 'completed'], true)) {
                \App\Services\OrderFinancialSettlementService::refundCanceledOrderIfPaid($order, $order->scheduledTrip, true);
            } else {
                $trip = $order->scheduledTrip ?: ScheduledTrip::find($order->scheduled_trip_id);
                $units = max(1, (int) ($order->number_of_trucks ?: $order->booked_capacity ?: 1));
                if ($trip && (int) ($trip->number_of_trucks ?? 0) > 0 && (int) ($trip->total_capacity ?? 0) > 0 && (int) ($trip->total_capacity ?? 0) < 999) {
                    $newCap = min((int) $trip->total_capacity, (int) $trip->available_capacity + $units);
                    $trip->update(['available_capacity' => $newCap]);
                }
            }
            $order->delete();
        }

        $notification = [
            'message'    => 'Scheduled Trip Order Deleted Successfully!',
            'alert-type' => 'info'
        ];

        return redirect()->back()->with($notification);
    }

    /**
     * Allow Admin to send any PDF/Image document directly to an order's driver(s) from All Orders screen.
     */
    public function SendDocumentToDriverAjax(Request $request)
    {
        $request->validate([
            'order_id'         => 'required|exists:scheduled_trip_orders,id',
            'title'            => 'required|string|max:255',
            'note'             => 'nullable|string|max:1000',
            'target_driver_id' => 'nullable|integer|exists:users,id',
            'file'             => 'required|file|max:20480',
        ]);

        $order = ScheduledTripOrder::with([
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCity',
            'pickupCity',
            'dropoffCity',
            'customer',
        ])->findOrFail($request->order_id);

        $adminUser = $request->user();
        $adminName = $adminUser
            ? (trim(($adminUser->fname ?? '') . ' ' . ($adminUser->lname ?? '')) ?: 'Salasil Administration')
            : 'Salasil Administration';

        $result = \App\Services\DriverSharedDocumentService::appendDocumentToOrder(
            $order,
            $request->file('file'),
            [
                'title'            => trim($request->title),
                'note'             => $request->filled('note') ? trim($request->note) : null,
                'sender_role'      => 'admin',
                'sender_id'        => $adminUser ? $adminUser->id : null,
                'sender_name'      => $adminName,
                'target_driver_id' => $request->filled('target_driver_id') ? (int) $request->target_driver_id : null,
                'is_required'      => false,
            ]
        );

        $msg = 'Document sent to Order #' . $order->order_number
            . ($result['notified_drivers_count'] > 0
                ? ' and notified ' . $result['notified_drivers_count'] . ' driver(s) immediately.'
                : ' (saved and will alert driver upon acceptance).');

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'status'   => 'success',
                'message'  => $msg,
                'document' => $result['document'],
            ]);
        }

        return redirect()->back()->with([
            'message'    => $msg,
            'alert-type' => 'success',
        ]);
    }
}
