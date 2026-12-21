<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\DriverProfile;
use App\Models\DriverTruck;
use App\Models\ScheduledTripDriverInvitation;
use App\Models\User;
use App\Services\TransportCompanyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class TransportCompanyController extends Controller
{
    private function resolveCompanyUser(Request $request): ?User
    {
        $user = $request->user('sanctum') ?? $request->user();
        if (!$user && $request->filled('driver_id')) {
            $user = User::find((int) $request->input('driver_id'));
        }
        return $user;
    }

    /**
     * GET /api/driver/company/overview
     * Returns full fleet overview: company metadata, company drivers (with login code DRV-XXXXX, PIN, assigned truck, live busy state),
     * and all fleet trucks so the company can manage drivers and assign multiple trucks to orders.
     */
    public function overview(Request $request)
    {
        TransportCompanyService::ensureSchema();
        $company = $this->resolveCompanyUser($request);
        if (!$company) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated'], 401);
        }

        $meta = TransportCompanyService::resolveDriverAccountMeta($company);
        $subDriverIds = TransportCompanyService::getCompanyDriverIds($company->id);
        $allOwnerIds = array_merge([$company->id], $subDriverIds);

        $fleetTrucks = DriverTruck::with(['truckType', 'truckSubType', 'truckBrand', 'truckModel'])
            ->whereIn('driver_id', $allOwnerIds)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get()
            ->map(function ($t) {
                return [
                    'id'                 => (int) $t->id,
                    'owner_driver_id'    => (int) $t->driver_id,
                    'truck_type_id'      => $t->truck_type_id ? (int) $t->truck_type_id : null,
                    'truck_sub_type_id'  => $t->truck_sub_type_id ? (int) $t->truck_sub_type_id : null,
                    'truck_type_en'      => optional($t->truckType)->name_en ?? 'Truck',
                    'truck_type_ar'      => optional($t->truckType)->name_ar ?? optional($t->truckType)->name_en ?? 'شاحنة',
                    'truck_type_ur'      => optional($t->truckType)->name_ur ?? optional($t->truckType)->name_ar ?? 'ٹرک',
                    'truck_sub_type_en'  => optional($t->truckSubType)->name_en,
                    'truck_sub_type_ar'  => optional($t->truckSubType)->name_ar,
                    'plate_number'       => (string) ($t->plate_number ?? ''),
                    'plate_country_code' => (string) ($t->plate_country_code ?? 'KW'),
                    'manufacturing_year' => $t->manufacturing_year ? (int) $t->manufacturing_year : null,
                    'is_default'         => (bool) $t->is_default,
                ];
            })
            ->values();

        $subDriversUsers = !empty($subDriverIds)
            ? User::with('driverProfile.truckType')->whereIn('id', $subDriverIds)->orderByDesc('id')->get()
            : collect();

        $driversList = $subDriversUsers->map(function (User $drv) use ($fleetTrucks) {
            $prof = $drv->driverProfile;
            $assignedTruckId = ($prof && !empty($prof->assigned_truck_id)) ? (int) $prof->assigned_truck_id : null;
            $matchedTruck = $assignedTruckId
                ? $fleetTrucks->firstWhere('id', $assignedTruckId)
                : $fleetTrucks->firstWhere('owner_driver_id', $drv->id);

            $activeInv = ScheduledTripDriverInvitation::with(['scheduledTripOrder', 'scheduledTrip.route.originCity', 'scheduledTrip.route.destinationCity'])
                ->where('driver_id', $drv->id)
                ->where('status', 'accepted')
                ->where(function ($q) {
                    $q->whereNull('driver_stage')->orWhere('driver_stage', '!=', 'delivered');
                })
                ->whereHas('scheduledTrip', function ($tq) {
                    $tq->whereNotIn('status', ['completed', 'cancelled', 'canceled']);
                })
                ->latest()
                ->first();

            $isBusy = $activeInv !== null;
            $activeOrderNo = $activeInv && $activeInv->scheduledTripOrder
                ? $activeInv->scheduledTripOrder->order_number
                : ($activeInv && $activeInv->scheduled_trip_id ? ('TRP-' . $activeInv->scheduled_trip_id) : null);

            return [
                'id'                 => (int) $drv->id,
                'name'               => trim(($drv->fname ?? '') . ' ' . ($drv->lname ?? '')) ?: ('Driver #' . $drv->id),
                'driver_code'        => (string) ($drv->client_code ?? ''),
                'phone'              => (string) ($drv->phone ?? ''),
                'country_code'       => (string) ($drv->country_code ?? '+965'),
                'license_number'     => (string) ($prof->license_number ?? ''),
                'access_pin'         => (string) ($prof->company_access_pin ?? ''),
                'status'             => (string) ($drv->status ?? 'active'),
                'is_busy'            => $isBusy,
                'active_trip_ref'    => $activeOrderNo,
                'active_stage'       => $activeInv ? ($activeInv->driver_stage ?: 'confirmed') : null,
                'assigned_truck_id'  => $matchedTruck ? (int) $matchedTruck['id'] : null,
                'assigned_truck'     => $matchedTruck,
            ];
        })->values();

        $busyCount = $driversList->where('is_busy', true)->count();
        $availCount = $driversList->where('is_busy', false)->count();

        return response()->json([
            'status'  => true,
            'message' => 'Transport company fleet overview retrieved successfully',
            'data'    => [
                'company' => $meta,
                'summary' => [
                    'total_drivers'     => $driversList->count(),
                    'available_drivers' => $availCount,
                    'busy_drivers'      => $busyCount,
                    'total_trucks'      => $fleetTrucks->count(),
                ],
                'drivers' => $driversList,
                'trucks'  => $fleetTrucks,
            ],
        ], 200);
    }

    /**
     * POST /api/driver/company/drivers
     * Add a new driver under this Transport Company and generate a dedicated login code (DRV-XXXXX) + PIN/password.
     */
    public function storeDriver(Request $request)
    {
        TransportCompanyService::ensureSchema();
        $company = $this->resolveCompanyUser($request);
        if (!$company) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated'], 401);
        }

        $validator = Validator::make($request->all(), [
            'name'              => 'required|string|max:255',
            'phone'             => 'nullable|string|max:50',
            'country_code'      => 'nullable|string|max:10',
            'license_number'    => 'nullable|string|max:100',
            'password'          => 'nullable|string|min:6|max:50',
            'assigned_truck_id' => 'nullable|integer',
            'truck_type_id'     => 'nullable|integer|exists:truck_types,id',
            'plate_number'      => 'nullable|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => 'Validation error',
                'errors'  => $validator->errors(),
            ], 422);
        }

        // Upgrade caller account_type to transport_company automatically if not already marked
        $compProfile = DriverProfile::firstOrCreate(['user_id' => $company->id]);
        if ($compProfile->account_type !== 'transport_company') {
            $compProfile->account_type = 'transport_company';
            if (empty($compProfile->transport_company_name)) {
                $compProfile->transport_company_name = trim(($company->fname ?? '') . ' ' . ($company->lname ?? ''));
            }
            $compProfile->save();
        }

        $driverCode = TransportCompanyService::generateAccountCode('company_driver');
        $plainPin = $request->filled('password')
            ? trim((string) $request->input('password'))
            : (string) rand(100000, 999999);

        $rawPhone = trim((string) $request->input('phone', ''));
        $cleanDigits = preg_replace('/[^0-9]/', '', $rawPhone);
        if ($rawPhone !== '' && User::where('phone', $rawPhone)->orWhere('phone', $cleanDigits)->exists()) {
            // Allow unique company-scoped phone fallback or return clear message
            return response()->json([
                'status'  => false,
                'message' => 'رقم الهاتف هذا مسجل مسبقاً لحساب آخر. يرجى استخدام رقم هاتف السائق الشخصي أو تركه فارغاً للدخول بالكود.',
            ], 422);
        }

        $fullName = trim($request->input('name'));
        $parts = explode(' ', $fullName, 2);
        $fname = $parts[0];
        $lname = $parts[1] ?? '';

        $assignedTruck = null;
        if ($request->filled('assigned_truck_id')) {
            $assignedTruck = DriverTruck::find((int) $request->input('assigned_truck_id'));
        }

        $subDriver = DB::transaction(function () use (
            $company,
            $compProfile,
            $driverCode,
            $plainPin,
            $fname,
            $lname,
            $rawPhone,
            $cleanDigits,
            $request,
            &$assignedTruck
        ) {
            $user = new User();
            $user->client_code  = $driverCode;
            $user->fname        = $fname;
            $user->lname        = $lname !== '' ? $lname : null;
            $user->email        = strtolower($driverCode) . '@company.salasil.local';
            $user->phone        = $cleanDigits !== '' ? $cleanDigits : $driverCode;
            $user->country_code = $request->input('country_code', $company->country_code ?: '+965');
            $user->password     = Hash::make($plainPin);
            $user->role         = 'driver';
            $user->status       = 'active';
            $user->is_verified  = 1;
            $user->locale       = $company->locale ?: 'ar';
            $user->save();

            // Optionally create a new truck right while adding the driver if plate_number was supplied
            if (!$assignedTruck && $request->filled('plate_number')) {
                $tData = [
                    'driver_id'     => $company->id,
                    'truck_type_id' => $request->input('truck_type_id') ?: ($compProfile->truck_type_id ?: 1),
                    'plate_number'  => trim((string) $request->input('plate_number')),
                    'is_default'    => 0,
                    'is_verified'   => 1,
                ];
                if (Schema::hasColumn('driver_trucks', 'plate_country_code')) {
                    $tData['plate_country_code'] = $request->input('plate_country_code', 'KW');
                }
                $assignedTruck = DriverTruck::create($tData);
            }

            $prof = new DriverProfile();
            $prof->user_id                = $user->id;
            $prof->account_type           = 'company_driver';
            $prof->parent_company_id      = $company->id;
            $prof->transport_company_name = $compProfile->transport_company_name;
            $prof->truck_type_id          = $assignedTruck ? $assignedTruck->truck_type_id : ($request->input('truck_type_id') ?: $compProfile->truck_type_id);
            $prof->assigned_truck_id      = $assignedTruck ? $assignedTruck->id : null;
            $prof->plate_number           = $assignedTruck ? $assignedTruck->plate_number : $request->input('plate_number');
            $prof->license_number         = $request->input('license_number') ?: ('LIC-' . $driverCode);
            $prof->availability_status    = 'available';
            $prof->verification_status    = 'verified';
            $prof->company_access_pin     = $plainPin;
            $prof->save();

            return $user;
        });

        return response()->json([
            'status'  => true,
            'message' => 'Company driver added successfully',
            'data'    => [
                'id'           => $subDriver->id,
                'name'         => $fullName,
                'driver_code'  => $driverCode,
                'access_pin'   => $plainPin,
                'phone'        => $subDriver->phone,
                'country_code' => $subDriver->country_code,
                'company_name' => $compProfile->transport_company_name ?: trim(($company->fname ?? '') . ' ' . ($company->lname ?? '')),
            ],
        ], 201);
    }

    /**
     * POST /api/driver/company/drivers/{id}/update
     * Update a company driver's name, phone, assigned truck, or reset login PIN.
     */
    public function updateDriver(Request $request, $id)
    {
        TransportCompanyService::ensureSchema();
        $company = $this->resolveCompanyUser($request);
        if (!$company) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated'], 401);
        }

        $prof = DriverProfile::where('user_id', (int) $id)
            ->where('parent_company_id', $company->id)
            ->first();

        if (!$prof) {
            return response()->json(['status' => false, 'message' => 'Company driver not found'], 404);
        }

        $drv = User::findOrFail((int) $id);

        if ($request->filled('name')) {
            $parts = explode(' ', trim((string) $request->input('name')), 2);
            $drv->fname = $parts[0];
            $drv->lname = $parts[1] ?? null;
        }
        if ($request->filled('phone')) {
            $drv->phone = preg_replace('/[^0-9]/', '', (string) $request->input('phone')) ?: $drv->phone;
        }
        if ($request->filled('country_code')) {
            $drv->country_code = trim((string) $request->input('country_code'));
        }
        if ($request->filled('password') && strlen(trim((string) $request->input('password'))) >= 6) {
            $pin = trim((string) $request->input('password'));
            $drv->password = Hash::make($pin);
            $prof->company_access_pin = $pin;
        }
        $drv->save();

        if ($request->has('assigned_truck_id')) {
            $tId = $request->input('assigned_truck_id');
            $truck = $tId ? DriverTruck::find((int) $tId) : null;
            $prof->assigned_truck_id = $truck ? $truck->id : null;
            if ($truck) {
                $prof->truck_type_id = $truck->truck_type_id;
                $prof->plate_number = $truck->plate_number;
            }
        }
        if ($request->filled('license_number')) {
            $prof->license_number = trim((string) $request->input('license_number'));
        }
        $prof->save();

        return response()->json([
            'status'  => true,
            'message' => 'Company driver updated successfully',
            'data'    => [
                'id'          => $drv->id,
                'driver_code' => $drv->client_code,
                'access_pin'  => $prof->company_access_pin,
            ],
        ], 200);
    }

    /**
     * DELETE /api/driver/company/drivers/{id}
     */
    public function deleteDriver(Request $request, $id)
    {
        TransportCompanyService::ensureSchema();
        $company = $this->resolveCompanyUser($request);
        if (!$company) {
            return response()->json(['status' => false, 'message' => 'Unauthenticated'], 401);
        }

        $prof = DriverProfile::where('user_id', (int) $id)
            ->where('parent_company_id', $company->id)
            ->first();

        if (!$prof) {
            return response()->json(['status' => false, 'message' => 'Company driver not found'], 404);
        }

        if (TransportCompanyService::isDriverCurrentlyBusy((int) $id)) {
            return response()->json([
                'status'  => false,
                'message' => 'لا يمكن حذف السائق أثناء تنفيذه رحلة جارية حالياً.',
            ], 422);
        }

        $drv = User::find((int) $id);
        if ($drv) {
            $drv->tokens()->delete();
            $prof->delete();
            $drv->delete();
        }

        return response()->json([
            'status'  => true,
            'message' => 'Company driver removed successfully',
        ], 200);
    }

    /**
     * GET /api/driver/gcc-locations
     * Returns all active GCC countries with their cities (trilingual EN / AR / UR)
     * so drivers & transport companies can browse requests across all regions in Kuwait & GCC.
     */
    public function gccLocations()
    {
        $gccCodes = ['KW', 'SA', 'AE', 'QA', 'BH', 'OM'];
        $countries = Country::with(['cities' => function ($q) {
            $q->where('is_active', 1)->orderBy('name_en', 'asc');
        }])
            ->where('is_active', 1)
            ->get()
            ->sortBy(function ($c) use ($gccCodes) {
                $idx = array_search(strtoupper((string) $c->code), $gccCodes, true);
                return $idx === false ? 99 : $idx;
            })
            ->values()
            ->map(function ($c) {
                return [
                    'id'      => (int) $c->id,
                    'code'    => strtoupper((string) $c->code),
                    'name_en' => (string) $c->name_en,
                    'name_ar' => (string) ($c->name_ar ?: $c->name_en),
                    'name_ur' => (string) ($c->name_ur ?: $c->name_ar ?: $c->name_en),
                    'cities'  => $c->cities->map(function ($city) {
                        return [
                            'id'      => (int) $city->id,
                            'name_en' => (string) $city->name_en,
                            'name_ar' => (string) ($city->name_ar ?: $city->name_en),
                            'name_ur' => (string) ($city->name_ur ?: $city->name_ar ?: $city->name_en),
                        ];
                    })->values(),
                ];
            });

        return response()->json([
            'status' => true,
            'data'   => $countries,
        ], 200);
    }
}
