<?php

namespace App\Services;

use App\Models\DriverProfile;
use App\Models\DriverTruck;
use App\Models\ScheduledTripDriverInvitation;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class TransportCompanyService
{
    private static bool $schemaChecked = false;

    /**
     * Self-healing schema check so cPanel works immediately even before artisan migrate is run.
     */
    public static function ensureSchema(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;

        try {
            if (Schema::hasTable('driver_profiles')) {
                $missingAccountType = !Schema::hasColumn('driver_profiles', 'account_type');
                $missingParentId    = !Schema::hasColumn('driver_profiles', 'parent_company_id');
                $missingCompName    = !Schema::hasColumn('driver_profiles', 'transport_company_name');
                $missingCr          = !Schema::hasColumn('driver_profiles', 'commercial_register');
                $missingTruckId     = !Schema::hasColumn('driver_profiles', 'assigned_truck_id');
                $missingAccessPin   = !Schema::hasColumn('driver_profiles', 'company_access_pin');

                if ($missingAccountType || $missingParentId || $missingCompName || $missingCr || $missingTruckId || $missingAccessPin) {
                    Schema::table('driver_profiles', function (Blueprint $table) use (
                        $missingAccountType,
                        $missingParentId,
                        $missingCompName,
                        $missingCr,
                        $missingTruckId,
                        $missingAccessPin
                    ) {
                        if ($missingAccountType) {
                            $table->string('account_type', 32)->default('individual')->index();
                        }
                        if ($missingParentId) {
                            $table->unsignedBigInteger('parent_company_id')->nullable()->index();
                        }
                        if ($missingCompName) {
                            $table->string('transport_company_name')->nullable();
                        }
                        if ($missingCr) {
                            $table->string('commercial_register', 100)->nullable();
                        }
                        if ($missingTruckId) {
                            $table->unsignedBigInteger('assigned_truck_id')->nullable();
                        }
                        if ($missingAccessPin) {
                            $table->string('company_access_pin', 64)->nullable();
                        }
                    });
                }
            }

            if (Schema::hasTable('scheduled_trip_driver_invitations')) {
                $missingTcCol = !Schema::hasColumn('scheduled_trip_driver_invitations', 'transport_company_id');
                $missingInvitedBy = !Schema::hasColumn('scheduled_trip_driver_invitations', 'invited_by');
                if ($missingTcCol || $missingInvitedBy) {
                    Schema::table('scheduled_trip_driver_invitations', function (Blueprint $table) use ($missingTcCol, $missingInvitedBy) {
                        if ($missingTcCol) {
                            $table->unsignedBigInteger('transport_company_id')->nullable()->index();
                        }
                        if ($missingInvitedBy) {
                            $table->string('invited_by', 32)->nullable();
                        }
                    });
                }
            }

            if (Schema::hasTable('scheduled_trip_orders')) {
                $missingDur = !Schema::hasColumn('scheduled_trip_orders', 'offer_duration_hours');
                $missingExp = !Schema::hasColumn('scheduled_trip_orders', 'offer_expires_at');
                $missingExtDrivers = !Schema::hasColumn('scheduled_trip_orders', 'external_drivers');
                if ($missingDur || $missingExp || $missingExtDrivers) {
                    Schema::table('scheduled_trip_orders', function (Blueprint $table) use ($missingDur, $missingExp, $missingExtDrivers) {
                        if ($missingDur) {
                            $table->integer('offer_duration_hours')->default(24);
                        }
                        if ($missingExp) {
                            $table->timestamp('offer_expires_at')->nullable();
                        }
                        if ($missingExtDrivers) {
                            $table->json('external_drivers')->nullable();
                        }
                    });
                }
            }
        } catch (\Throwable $e) {
            // Fail gracefully if DB user lacks DDL privileges
        }
    }

    /**
     * Generate unique driver/company login code:
     * - transport_company => TC-XXXXX
     * - company_driver    => DRV-XXXXX
     * - individual        => DR-XXXXX
     */
    public static function generateAccountCode(string $accountType): string
    {
        $prefix = match ($accountType) {
            'transport_company' => 'TC',
            'company_driver'    => 'DRV',
            default             => 'DR',
        };

        do {
            $code = $prefix . '-' . rand(10000, 99999);
        } while (User::where('client_code', $code)->exists());

        return $code;
    }

    /**
     * Return structured account-type & company affiliation metadata for any driver-app User.
     */
    public static function resolveDriverAccountMeta(?User $user): array
    {
        self::ensureSchema();

        if (!$user) {
            return [
                'driver_account_type'    => 'individual',
                'is_transport_company'   => false,
                'is_company_driver'      => false,
                'parent_company_id'      => null,
                'parent_company_name'    => null,
                'parent_company_code'    => null,
                'parent_company_phone'   => null,
                'transport_company_name' => null,
                'commercial_register'    => null,
                'can_withdraw_earnings'  => true,
                'fleet_drivers_count'    => 0,
                'fleet_trucks_count'     => 0,
            ];
        }

        $profile = $user->relationLoaded('driverProfile')
            ? $user->driverProfile
            : DriverProfile::where('user_id', $user->id)->first();

        $accountType = 'individual';
        if ($profile && !empty($profile->account_type)) {
            $rawType = strtolower(trim((string) $profile->account_type));
            if (in_array($rawType, ['individual', 'transport_company', 'company_driver'], true)) {
                $accountType = $rawType;
            }
        } elseif ($user->client_code && str_starts_with(strtoupper($user->client_code), 'TC-')) {
            $accountType = 'transport_company';
        } elseif ($user->client_code && str_starts_with(strtoupper($user->client_code), 'DRV-') && $profile && !empty($profile->parent_company_id)) {
            $accountType = 'company_driver';
        }

        $isCompany = $accountType === 'transport_company';
        $isCompanyDriver = $accountType === 'company_driver';

        $parentCompanyId = ($profile && !empty($profile->parent_company_id))
            ? (int) $profile->parent_company_id
            : null;
        $parentCompanyName = null;
        $parentCompanyCode = null;
        $parentCompanyPhone = null;

        if ($isCompanyDriver && $parentCompanyId) {
            $parentUser = User::with('driverProfile')->find($parentCompanyId);
            if ($parentUser) {
                $parentProf = $parentUser->driverProfile;
                $parentCompanyName = ($parentProf && !empty($parentProf->transport_company_name))
                    ? trim((string) $parentProf->transport_company_name)
                    : (trim(($parentUser->fname ?? '') . ' ' . ($parentUser->lname ?? '')) ?: ('Company #' . $parentUser->id));
                $parentCompanyCode = $parentUser->client_code;
                $parentCompanyPhone = $parentUser->phone;
            }
        }

        $companyName = null;
        if ($isCompany) {
            $companyName = ($profile && !empty($profile->transport_company_name))
                ? trim((string) $profile->transport_company_name)
                : (trim(($user->fname ?? '') . ' ' . ($user->lname ?? '')) ?: 'Transport Company');
        } elseif ($isCompanyDriver) {
            $companyName = $parentCompanyName;
        }

        $fleetDriversCount = 0;
        $fleetTrucksCount = 0;
        if ($isCompany) {
            $subDriverIds = self::getCompanyDriverIds($user->id);
            $fleetDriversCount = count($subDriverIds);
            $allOwnerIds = array_merge([$user->id], $subDriverIds);
            $fleetTrucksCount = DriverTruck::whereIn('driver_id', $allOwnerIds)->count();
        }

        return [
            'driver_account_type'    => $accountType,
            'is_transport_company'   => $isCompany,
            'is_company_driver'      => $isCompanyDriver,
            'parent_company_id'      => $parentCompanyId,
            'parent_company_name'    => $parentCompanyName,
            'parent_company_code'    => $parentCompanyCode,
            'parent_company_phone'   => $parentCompanyPhone,
            'transport_company_name' => $companyName,
            'commercial_register'    => $profile->commercial_register ?? null,
            'can_withdraw_earnings'  => !$isCompanyDriver,
            'fleet_drivers_count'    => $fleetDriversCount,
            'fleet_trucks_count'     => $fleetTrucksCount,
        ];
    }

    /**
     * Get all User IDs of company_driver accounts belonging to a transport company.
     */
    public static function getCompanyDriverIds(int $companyUserId): array
    {
        self::ensureSchema();
        if ($companyUserId <= 0 || !Schema::hasColumn('driver_profiles', 'parent_company_id')) {
            return [];
        }

        return DriverProfile::where('parent_company_id', $companyUserId)
            ->pluck('user_id')
            ->filter()
            ->map(fn($v) => (int) $v)
            ->values()
            ->all();
    }

    /**
     * Resolve the User ID whose wallet should receive trip earnings for a given driver/invitation.
     * For company_driver accounts (or invitations dispatched by a transport_company_id), returns the company's user_id!
     */
    public static function resolvePayoutBeneficiaryUserId(int $driverId, ?ScheduledTripDriverInvitation $inv = null): int
    {
        self::ensureSchema();

        if ($inv && Schema::hasColumn('scheduled_trip_driver_invitations', 'transport_company_id') && !empty($inv->transport_company_id)) {
            $compId = (int) $inv->transport_company_id;
            if ($compId > 0 && User::where('id', $compId)->exists()) {
                return $compId;
            }
        }

        $profile = DriverProfile::where('user_id', $driverId)->first();
        if ($profile && strtolower((string) $profile->account_type) === 'company_driver' && !empty($profile->parent_company_id)) {
            $compId = (int) $profile->parent_company_id;
            if ($compId > 0 && User::where('id', $compId)->exists()) {
                return $compId;
            }
        }

        return $driverId;
    }

    /**
     * Check if a specific driver currently has an active (accepted & undelivered) trip.
     */
    public static function isDriverCurrentlyBusy(int $driverId, ?int $excludeOrderId = null): bool
    {
        $q = ScheduledTripDriverInvitation::where('driver_id', $driverId)
            ->where('status', 'accepted')
            ->where(function ($sq) {
                $sq->whereNull('driver_stage')
                   ->orWhere('driver_stage', '!=', 'delivered');
            })
            ->whereHas('scheduledTrip', function ($tq) {
                $tq->whereNotIn('status', ['completed', 'cancelled', 'canceled']);
            })
            ->where(function ($oq) {
                $oq->whereNull('scheduled_trip_order_id')
                   ->orWhereHas('scheduledTripOrder', function ($ordQ) {
                       $ordQ->whereNotIn('status', ['delivered', 'completed', 'canceled', 'cancelled']);
                   });
            });

        return $q->exists();
    }

    /**
     * Resolve all distinct truck_type_ids across a transport company's entire fleet (company + sub-drivers).
     */
    public static function getCompanyFleetTruckTypeIds(int $companyUserId): array
    {
        self::ensureSchema();
        $ownerIds = array_merge([$companyUserId], self::getCompanyDriverIds($companyUserId));

        $typeIds = DriverTruck::whereIn('driver_id', $ownerIds)
            ->whereNotNull('truck_type_id')
            ->pluck('truck_type_id')
            ->map(fn($v) => (int) $v)
            ->all();

        $profTypeIds = DriverProfile::whereIn('user_id', $ownerIds)
            ->whereNotNull('truck_type_id')
            ->pluck('truck_type_id')
            ->map(fn($v) => (int) $v)
            ->all();

        return array_values(array_unique(array_filter(array_merge($typeIds, $profTypeIds), fn($id) => $id > 0)));
    }

    /**
     * Send an instant trilingual in-app notification to a company driver when their company assigns a trip to them.
     */
    public static function notifyCompanyDriverOfAssignment(
        int $subDriverId,
        string $companyName,
        string $orderCode,
        string $routeEn,
        string $routeAr,
        string $routeUr,
        ?int $orderId = null,
        ?int $invitationId = null
    ): void {
        try {
            $titleEn = "New Trip Assigned by {$companyName} · #{$orderCode}";
            $titleAr = "تم إسناد رحلة جديدة إليك من {$companyName} · #{$orderCode}";
            $titleUr = "{$companyName} کی جانب سے نیا ٹرپ تفویض کیا گیا · #{$orderCode}";

            $bodyEn = "Your company ({$companyName}) assigned trip #{$orderCode}"
                . ($routeEn !== '' ? " ({$routeEn})" : '')
                . " to you. Tap to start and track stages.";
            $bodyAr = "أسندت إليك شركتك ({$companyName}) تنفيذ الرحلة #{$orderCode}"
                . ($routeAr !== '' ? " ({$routeAr})" : '')
                . ". اضغط لعرض التفاصيل وبدء التحميل.";
            $bodyUr = "آپ کی کمپنی ({$companyName}) نے ٹرپ #{$orderCode}"
                . ($routeUr !== '' ? " ({$routeUr})" : '')
                . " آپ کو تفویض کیا ہے۔ تفصیلات دیکھنے کے لیے ٹیپ کریں۔";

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
                'reference_id' => $orderCode,
                'action_route' => '/driver_active_trips_screen',
                'metadata'     => [
                    'order_id'      => $orderId,
                    'order_number'  => $orderCode,
                    'invitation_id' => $invitationId,
                    'company_name'  => $companyName,
                ],
            ];
            $notifId = (string) Str::uuid();
            DB::table('notifications')->insert([
                'id'              => $notifId,
                'type'            => 'App\\Notifications\\CompanyTripAssignedNotification',
                'notifiable_type' => 'App\\Models\\User',
                'notifiable_id'   => $subDriverId,
                'data'            => json_encode($notifData, JSON_UNESCAPED_UNICODE),
                'read_at'         => null,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
            FcmPushService::sendToUserId($subDriverId, array_merge($notifData, ['notification_id' => $notifId]));
        } catch (\Throwable $e) {
            // Non-blocking notification
        }
    }
}
