<?php

namespace App\Services;

use App\Models\DriverProfile;
use App\Models\DriverSharedDocument;
use App\Models\ScheduledTripDriverInvitation;
use App\Models\ScheduledTripOrder;
use App\Models\User;
use App\Support\TripTranslationHelper;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DriverSharedDocumentService
{
    /**
     * Self-healing table check so cPanel deployments work immediately even before artisan migrate runs.
     */
    public static function ensureTable(): bool
    {
        try {
            if (!Schema::hasTable('driver_shared_documents')) {
                Schema::create('driver_shared_documents', function (Blueprint $table) {
                    $table->id();
                    $table->string('doc_uid', 64)->index();
                    $table->unsignedBigInteger('driver_id')->nullable()->index();
                    $table->unsignedBigInteger('scheduled_trip_order_id')->nullable()->index();
                    $table->unsignedBigInteger('scheduled_trip_id')->nullable()->index();
                    $table->string('sender_role', 24)->default('customer')->index();
                    $table->unsignedBigInteger('sender_id')->nullable();
                    $table->string('sender_name')->nullable();
                    $table->string('title');
                    $table->text('note')->nullable();
                    $table->string('file_name');
                    $table->string('original_name')->nullable();
                    $table->string('file_path');
                    $table->string('file_size', 64)->nullable();
                    $table->string('file_type', 32)->nullable();
                    $table->boolean('is_required')->default(false);
                    $table->boolean('is_company_copy')->default(false)->index();
                    $table->unsignedBigInteger('assigned_driver_id')->nullable();
                    $table->string('assigned_driver_name')->nullable();
                    $table->string('assigned_driver_code', 64)->nullable();
                    $table->timestamp('seen_at')->nullable();
                    $table->json('seen_by_json')->nullable();
                    $table->timestamps();
                });
                return true;
            }

            // Self-heal company monitoring columns if table already existed from earlier migration
            $needsCompanyCopy = !Schema::hasColumn('driver_shared_documents', 'is_company_copy');
            $needsAssignedId = !Schema::hasColumn('driver_shared_documents', 'assigned_driver_id');
            $needsAssignedName = !Schema::hasColumn('driver_shared_documents', 'assigned_driver_name');
            $needsAssignedCode = !Schema::hasColumn('driver_shared_documents', 'assigned_driver_code');

            if ($needsCompanyCopy || $needsAssignedId || $needsAssignedName || $needsAssignedCode) {
                Schema::table('driver_shared_documents', function (Blueprint $table) use (
                    $needsCompanyCopy,
                    $needsAssignedId,
                    $needsAssignedName,
                    $needsAssignedCode
                ) {
                    if ($needsCompanyCopy) {
                        $table->boolean('is_company_copy')->default(false)->index();
                    }
                    if ($needsAssignedId) {
                        $table->unsignedBigInteger('assigned_driver_id')->nullable();
                    }
                    if ($needsAssignedName) {
                        $table->string('assigned_driver_name')->nullable();
                    }
                    if ($needsAssignedCode) {
                        $table->string('assigned_driver_code', 64)->nullable();
                    }
                });
            }

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Store an uploaded document/image in public/upload/order_documents and sync to ../public_html if present.
     */
    public static function storeUploadedFile(UploadedFile $file): array
    {
        $targetDir = public_path('upload/order_documents');
        if (!file_exists($targetDir)) {
            @mkdir($targetDir, 0777, true);
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $originalName = $file->getClientOriginalName() ?: ('document.' . $ext);
        $uniqueName = time() . '_' . uniqid() . '.' . $ext;

        $file->move($targetDir, $uniqueName);

        $cpanelUpload = base_path('../public_html/upload/order_documents');
        if (is_dir(base_path('../public_html')) && realpath($targetDir) !== realpath($cpanelUpload)) {
            if (!file_exists($cpanelUpload)) {
                @mkdir($cpanelUpload, 0777, true);
            }
            @copy($targetDir . '/' . $uniqueName, $cpanelUpload . '/' . $uniqueName);
        }

        $sizeBytes = @filesize($targetDir . '/' . $uniqueName) ?: 0;
        $sizeFormatted = $sizeBytes > 1048576
            ? round($sizeBytes / 1048576, 2) . ' MB'
            : max(1, round($sizeBytes / 1024, 1)) . ' KB';

        $relPath = 'upload/order_documents/' . $uniqueName;

        return [
            'file_name'     => $uniqueName,
            'original_name' => $originalName,
            'file_path'     => $relPath,
            'file_url'      => url($relPath),
            'file_size'     => $sizeFormatted,
            'file_type'     => $ext,
        ];
    }

    /**
     * Ensure every document item inside $order->documents has a deterministic doc_id, full file_url,
     * trilingual title/note, sender metadata, and seen_by_drivers read-receipt summary.
     */
    public static function normalizeOrderDocumentEntry(
        array $doc,
        ?ScheduledTripOrder $order = null,
        int $idx = 0,
        ?int $viewerDriverId = null
    ): array {
        $orderId = $order ? (int) $order->id : (int) ($doc['order_id'] ?? 0);
        $filePath = trim((string) ($doc['file_path'] ?? ''));
        $fileName = trim((string) ($doc['file_name'] ?? basename($filePath)));

        $docId = trim((string) ($doc['doc_id'] ?? ''));
        if ($docId === '') {
            $seed = $orderId . '_' . ($filePath !== '' ? $filePath : ($fileName !== '' ? $fileName : ('idx_' . $idx)));
            $docId = 'doc_' . substr(md5($seed), 0, 14);
        }

        $fileUrl = trim((string) ($doc['file_url'] ?? ''));
        if ($fileUrl === '' && $filePath !== '') {
            $fileUrl = (str_starts_with($filePath, 'http://') || str_starts_with($filePath, 'https://'))
                ? $filePath
                : url(ltrim($filePath, '/'));
        } elseif ($fileUrl !== '' && !str_starts_with($fileUrl, 'http://') && !str_starts_with($fileUrl, 'https://')) {
            $fileUrl = url(ltrim($fileUrl, '/'));
        }

        $rawTitle = trim((string) ($doc['title'] ?? 'Document'));
        if ($rawTitle === '') {
            $rawTitle = 'Document';
        }
        $titleTr = TripTranslationHelper::trilingual($rawTitle);

        $rawNote = trim((string) ($doc['note'] ?? ''));
        $noteTr = $rawNote !== ''
            ? TripTranslationHelper::trilingual($rawNote)
            : ['en' => '', 'ar' => '', 'ur' => ''];

        $senderRole = strtolower(trim((string) ($doc['sender_role'] ?? 'customer')));
        if (!in_array($senderRole, ['customer', 'admin'], true)) {
            $senderRole = 'customer';
        }

        $seenByDrivers = [];
        if (isset($doc['seen_by_drivers']) && is_array($doc['seen_by_drivers'])) {
            foreach ($doc['seen_by_drivers'] as $entry) {
                if (is_array($entry) && isset($entry['driver_id'])) {
                    $seenByDrivers[] = [
                        'driver_id'   => (int) $entry['driver_id'],
                        'driver_name' => (string) ($entry['driver_name'] ?? ('Driver #' . $entry['driver_id'])),
                        'seen_at'     => (string) ($entry['seen_at'] ?? ''),
                    ];
                }
            }
        }

        $viewerSeenEntry = null;
        if ($viewerDriverId !== null && $viewerDriverId > 0) {
            foreach ($seenByDrivers as $sEntry) {
                if ((int) $sEntry['driver_id'] === $viewerDriverId) {
                    $viewerSeenEntry = $sEntry;
                    break;
                }
            }
        }

        $latestSeenAt = count($seenByDrivers) > 0
            ? (string) ($seenByDrivers[count($seenByDrivers) - 1]['seen_at'] ?? '')
            : null;
        if ($latestSeenAt === '') {
            $latestSeenAt = null;
        }

        $targetDriverId = isset($doc['target_driver_id']) && is_numeric($doc['target_driver_id']) && (int) $doc['target_driver_id'] > 0
            ? (int) $doc['target_driver_id']
            : null;

        $fileType = strtolower(trim((string) ($doc['file_type'] ?? pathinfo($fileName ?: $filePath, PATHINFO_EXTENSION) ?: 'pdf')));

        return array_merge($doc, [
            'doc_id'            => $docId,
            'title'             => $rawTitle,
            'title_en'          => $doc['title_en'] ?? $titleTr['en'],
            'title_ar'          => $doc['title_ar'] ?? $titleTr['ar'],
            'title_ur'          => $doc['title_ur'] ?? $titleTr['ur'],
            'note'              => $rawNote !== '' ? $rawNote : null,
            'note_en'           => $rawNote !== '' ? ($doc['note_en'] ?? $noteTr['en']) : null,
            'note_ar'           => $rawNote !== '' ? ($doc['note_ar'] ?? $noteTr['ar']) : null,
            'note_ur'           => $rawNote !== '' ? ($doc['note_ur'] ?? $noteTr['ur']) : null,
            'sender_role'       => $senderRole,
            'sender_name'       => $doc['sender_name'] ?? ($senderRole === 'admin' ? 'Salasil Administration' : null),
            'target_driver_id'  => $targetDriverId,
            'target_driver_name'=> $doc['target_driver_name'] ?? null,
            'file_name'         => $fileName,
            'original_name'     => $doc['original_name'] ?? $fileName,
            'file_path'         => $filePath,
            'file_url'          => $fileUrl,
            'file_size'         => (string) ($doc['file_size'] ?? ''),
            'file_type'         => $fileType,
            'is_required'       => (bool) ($doc['is_required'] ?? false),
            'uploaded_at'       => (string) ($doc['uploaded_at'] ?? ($order && $order->created_at ? $order->created_at->format('Y-m-d H:i:s') : now()->format('Y-m-d H:i:s'))),
            'seen_by_drivers'   => $seenByDrivers,
            'is_seen_by_driver' => count($seenByDrivers) > 0,
            'seen_at'           => $viewerDriverId ? ($viewerSeenEntry['seen_at'] ?? null) : $latestSeenAt,
            'is_seen'           => $viewerDriverId ? ($viewerSeenEntry !== null) : (count($seenByDrivers) > 0),
        ]);
    }

    /**
     * Normalize all documents on an order for API responses.
     */
    public static function normalizeOrderDocumentsList(ScheduledTripOrder $order, ?int $viewerDriverId = null): array
    {
        $rawDocs = $order->documents;
        if (is_string($rawDocs)) {
            $decoded = json_decode($rawDocs, true);
            $rawDocs = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($rawDocs)) {
            return [];
        }

        $allowedViewerIds = null;
        if ($viewerDriverId !== null && $viewerDriverId > 0) {
            $allowedViewerIds = [$viewerDriverId];
            $companySubIds = TransportCompanyService::getCompanyDriverIds($viewerDriverId);
            if (!empty($companySubIds)) {
                $allowedViewerIds = array_values(array_unique(array_merge($allowedViewerIds, $companySubIds)));
            }
        }

        $out = [];
        foreach (array_values($rawDocs) as $idx => $doc) {
            if (!is_array($doc)) {
                continue;
            }
            $normalized = self::normalizeOrderDocumentEntry($doc, $order, $idx, $viewerDriverId);

            // If filtering for a specific driver/company, skip documents explicitly targeted ONLY to an unrelated driver
            if (
                $allowedViewerIds !== null
                && !empty($normalized['target_driver_id'])
                && !in_array((int) $normalized['target_driver_id'], $allowedViewerIds, true)
            ) {
                continue;
            }

            $out[] = $normalized;
        }

        return $out;
    }

    /**
     * Resolve all active/assigned driver IDs for an order (or filter to a specific target_driver_id).
     */
    public static function resolveOrderRecipientDriverIds(ScheduledTripOrder $order, ?int $targetDriverId = null): array
    {
        if ($targetDriverId !== null && $targetDriverId > 0) {
            return [$targetDriverId];
        }

        $driverIds = [];

        $invIds = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
            ->whereIn('status', ['accepted', 'completed'])
            ->pluck('driver_id')
            ->filter()
            ->map(fn($v) => (int) $v)
            ->all();

        foreach ($invIds as $dId) {
            if ($dId > 0) {
                $driverIds[] = $dId;
            }
        }

        if (empty($driverIds) && $order->scheduled_trip_id) {
            $tripInvIds = ScheduledTripDriverInvitation::where('scheduled_trip_id', $order->scheduled_trip_id)
                ->whereNull('scheduled_trip_order_id')
                ->whereIn('status', ['accepted', 'completed'])
                ->pluck('driver_id')
                ->filter()
                ->map(fn($v) => (int) $v)
                ->all();
            foreach ($tripInvIds as $dId) {
                if ($dId > 0) {
                    $driverIds[] = $dId;
                }
            }
        }

        $orderStatus = strtolower(trim((string) ($order->status ?? '')));
        if (empty($driverIds) && $order->driver_id && !in_array($orderStatus, ['new', 'pending', 'canceled', 'cancelled'], true)) {
            $driverIds[] = (int) $order->driver_id;
        }

        if (empty($driverIds) && $order->scheduledTrip && $order->scheduledTrip->driver_id) {
            $driverIds[] = (int) $order->scheduledTrip->driver_id;
        }

        return array_values(array_unique(array_filter($driverIds, fn($id) => $id > 0)));
    }

    /**
     * Append a newly uploaded document (from Customer or Admin) to an order, mirror in driver_shared_documents,
     * and push trilingual notifications to assigned/target driver(s).
     */
    public static function appendDocumentToOrder(
        ScheduledTripOrder $order,
        UploadedFile $file,
        array $meta = []
    ): array {
        $stored = self::storeUploadedFile($file);

        $senderRole = strtolower(trim((string) ($meta['sender_role'] ?? 'customer')));
        if (!in_array($senderRole, ['customer', 'admin'], true)) {
            $senderRole = 'customer';
        }

        $senderId = isset($meta['sender_id']) && is_numeric($meta['sender_id']) ? (int) $meta['sender_id'] : null;
        $senderName = trim((string) ($meta['sender_name'] ?? ''));
        if ($senderName === '') {
            if ($senderRole === 'admin') {
                $senderName = 'Salasil Administration';
            } elseif ($order->customer) {
                $senderName = trim(($order->customer->fname ?? '') . ' ' . ($order->customer->lname ?? ''));
            }
        }

        $targetDriverId = isset($meta['target_driver_id']) && is_numeric($meta['target_driver_id']) && (int) $meta['target_driver_id'] > 0
            ? (int) $meta['target_driver_id']
            : null;
        $targetDriverName = null;
        if ($targetDriverId) {
            $drv = User::find($targetDriverId);
            if ($drv) {
                $targetDriverName = trim(($drv->fname ?? '') . ' ' . ($drv->lname ?? '')) ?: ('Driver #' . $drv->id);
            }
        }

        $docUid = 'doc_' . date('YmdHis') . '_' . strtolower(Str::random(8));
        $rawTitle = trim((string) ($meta['title'] ?? ''));
        if ($rawTitle === '') {
            $rawTitle = 'Document';
        }
        $rawNote = trim((string) ($meta['note'] ?? ''));

        $existingDocs = $order->documents;
        if (is_string($existingDocs)) {
            $decoded = json_decode($existingDocs, true);
            $existingDocs = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($existingDocs)) {
            $existingDocs = [];
        }

        // Backfill doc_id on older items if missing so all entries remain addressable
        foreach ($existingDocs as $i => $oldDoc) {
            if (is_array($oldDoc) && empty($oldDoc['doc_id'])) {
                $seed = $order->id . '_' . ($oldDoc['file_path'] ?? $oldDoc['file_name'] ?? ('idx_' . $i));
                $existingDocs[$i]['doc_id'] = 'doc_' . substr(md5($seed), 0, 14);
            }
        }

        $newEntry = [
            'doc_id'             => $docUid,
            'title'              => $rawTitle,
            'note'               => $rawNote !== '' ? $rawNote : null,
            'sender_role'        => $senderRole,
            'sender_id'          => $senderId,
            'sender_name'        => $senderName !== '' ? $senderName : null,
            'target_driver_id'   => $targetDriverId,
            'target_driver_name' => $targetDriverName,
            'file_name'          => $stored['file_name'],
            'original_name'      => $stored['original_name'],
            'file_path'          => $stored['file_path'],
            'file_url'           => $stored['file_url'],
            'file_size'          => $stored['file_size'],
            'file_type'          => $stored['file_type'],
            'is_required'        => (bool) ($meta['is_required'] ?? false),
            'uploaded_at'        => now()->format('Y-m-d H:i:s'),
            'seen_by_drivers'    => [],
        ];

        $existingDocs[] = $newEntry;
        $order->documents = $existingDocs;
        $order->save();

        $normalized = self::normalizeOrderDocumentEntry($newEntry, $order, count($existingDocs) - 1);
        $recipientIds = self::resolveOrderRecipientDriverIds($order, $targetDriverId);

        if (self::ensureTable()) {
            if (!empty($recipientIds)) {
                foreach ($recipientIds as $rDriverId) {
                    DriverSharedDocument::create([
                        'doc_uid'                 => $docUid,
                        'driver_id'               => $rDriverId,
                        'scheduled_trip_order_id' => $order->id,
                        'scheduled_trip_id'       => $order->scheduled_trip_id,
                        'sender_role'             => $senderRole,
                        'sender_id'               => $senderId,
                        'sender_name'             => $senderName !== '' ? $senderName : null,
                        'title'                   => $rawTitle,
                        'note'                    => $rawNote !== '' ? $rawNote : null,
                        'file_name'               => $stored['file_name'],
                        'original_name'           => $stored['original_name'],
                        'file_path'               => $stored['file_path'],
                        'file_size'               => $stored['file_size'],
                        'file_type'               => $stored['file_type'],
                        'is_required'             => (bool) ($meta['is_required'] ?? false),
                    ]);
                }
            } else {
                DriverSharedDocument::create([
                    'doc_uid'                 => $docUid,
                    'driver_id'               => $targetDriverId,
                    'scheduled_trip_order_id' => $order->id,
                    'scheduled_trip_id'       => $order->scheduled_trip_id,
                    'sender_role'             => $senderRole,
                    'sender_id'               => $senderId,
                    'sender_name'             => $senderName !== '' ? $senderName : null,
                    'title'                   => $rawTitle,
                    'note'                    => $rawNote !== '' ? $rawNote : null,
                    'file_name'               => $stored['file_name'],
                    'original_name'           => $stored['original_name'],
                    'file_path'               => $stored['file_path'],
                    'file_size'               => $stored['file_size'],
                    'file_type'               => $stored['file_type'],
                    'is_required'             => (bool) ($meta['is_required'] ?? false),
                ]);
            }
        }

        foreach ($recipientIds as $rDriverId) {
            self::notifyDriverOfDocument($rDriverId, $normalized, $order);
        }

        // Mirror monitoring copy & send dedicated notification to any parent Transport Company of the recipient driver(s)
        self::mirrorAndNotifyParentCompaniesForDrivers($recipientIds, $normalized, $order);

        return [
            'document'              => $normalized,
            'notified_driver_ids'   => $recipientIds,
            'notified_drivers_count'=> count($recipientIds),
        ];
    }

    /**
     * Direct Admin-to-Driver document dispatch (standalone or linked to an order).
     */
    public static function sendDirectAdminDocument(
        int $driverId,
        UploadedFile $file,
        array $meta = [],
        ?ScheduledTripOrder $order = null
    ): array {
        $meta['sender_role'] = 'admin';
        $meta['target_driver_id'] = $driverId;

        if ($order !== null) {
            return self::appendDocumentToOrder($order, $file, $meta);
        }

        $stored = self::storeUploadedFile($file);
        $docUid = 'doc_' . date('YmdHis') . '_' . strtolower(Str::random(8));
        $rawTitle = trim((string) ($meta['title'] ?? '')) ?: 'Administrative Document';
        $rawNote = trim((string) ($meta['note'] ?? ''));
        $senderId = isset($meta['sender_id']) && is_numeric($meta['sender_id']) ? (int) $meta['sender_id'] : null;
        $senderName = trim((string) ($meta['sender_name'] ?? '')) ?: 'Salasil Administration';

        $record = null;
        if (self::ensureTable()) {
            $record = DriverSharedDocument::create([
                'doc_uid'                 => $docUid,
                'driver_id'               => $driverId,
                'scheduled_trip_order_id' => null,
                'scheduled_trip_id'       => null,
                'sender_role'             => 'admin',
                'sender_id'               => $senderId,
                'sender_name'             => $senderName,
                'title'                   => $rawTitle,
                'note'                    => $rawNote !== '' ? $rawNote : null,
                'file_name'               => $stored['file_name'],
                'original_name'           => $stored['original_name'],
                'file_path'               => $stored['file_path'],
                'file_size'               => $stored['file_size'],
                'file_type'               => $stored['file_type'],
                'is_required'             => false,
            ]);
        }

        $normalized = self::normalizeOrderDocumentEntry([
            'doc_id'          => $docUid,
            'title'           => $rawTitle,
            'note'            => $rawNote !== '' ? $rawNote : null,
            'sender_role'     => 'admin',
            'sender_id'       => $senderId,
            'sender_name'     => $senderName,
            'target_driver_id'=> $driverId,
            'file_name'       => $stored['file_name'],
            'original_name'   => $stored['original_name'],
            'file_path'       => $stored['file_path'],
            'file_url'        => $stored['file_url'],
            'file_size'       => $stored['file_size'],
            'file_type'       => $stored['file_type'],
            'uploaded_at'     => now()->format('Y-m-d H:i:s'),
            'seen_by_drivers' => [],
        ], null, 0, $driverId);

        self::notifyDriverOfDocument($driverId, $normalized, null);
        self::mirrorAndNotifyParentCompaniesForDrivers([$driverId], $normalized, null);

        return [
            'document'               => $normalized,
            'record'                 => $record,
            'notified_driver_ids'    => [$driverId],
            'notified_drivers_count' => 1,
        ];
    }

    /**
     * Notify a driver when they newly accept an order that already had booking-time documents attached.
     */
    public static function notifyDriverOfExistingOrderDocuments(int $driverId, ScheduledTripOrder $order): void
    {
        try {
            $docs = self::normalizeOrderDocumentsList($order, $driverId);
            if (empty($docs)) {
                return;
            }

            if (self::ensureTable()) {
                foreach ($docs as $d) {
                    $exists = DriverSharedDocument::where('doc_uid', $d['doc_id'])
                        ->where('driver_id', $driverId)
                        ->exists();
                    if (!$exists) {
                        DriverSharedDocument::create([
                            'doc_uid'                 => $d['doc_id'],
                            'driver_id'               => $driverId,
                            'scheduled_trip_order_id' => $order->id,
                            'scheduled_trip_id'       => $order->scheduled_trip_id,
                            'sender_role'             => $d['sender_role'] ?? 'customer',
                            'sender_name'             => $d['sender_name'] ?? null,
                            'title'                   => $d['title'],
                            'note'                    => $d['note'] ?? null,
                            'file_name'               => $d['file_name'] ?? '',
                            'original_name'           => $d['original_name'] ?? ($d['file_name'] ?? ''),
                            'file_path'               => $d['file_path'] ?? '',
                            'file_size'               => $d['file_size'] ?? '',
                            'file_type'               => $d['file_type'] ?? 'pdf',
                            'is_required'             => (bool) ($d['is_required'] ?? false),
                        ]);
                    }
                }
            }

            $count = count($docs);
            if ($count === 1) {
                self::notifyDriverOfDocument($driverId, $docs[0], $order);
                self::mirrorAndNotifyParentCompaniesForDrivers([$driverId], $docs[0], $order);
                return;
            }

            foreach ($docs as $singleDoc) {
                self::mirrorAndNotifyParentCompaniesForDrivers([$driverId], $singleDoc, $order, true);
            }
            $parentCompIdForBatch = self::resolveParentTransportCompanyId($driverId, $order);
            if ($parentCompIdForBatch) {
                self::notifyTransportCompanyOfBatchOrderDocuments($parentCompIdForBatch, $driverId, $count, $order);
            }

            $orderCode = $order->order_number ?: ('STO-' . $order->id);
            $routeLabels = self::resolveOrderRouteLabels($order);

            $titleEn = "Customer Attached {$count} Documents · #{$orderCode}";
            $titleAr = "أرفق العميل {$count} مستندات للرحلة · #{$orderCode}";
            $titleUr = "کسٹمر نے ٹرپ کے لیے {$count} دستاویزات منسلک کی ہیں · #{$orderCode}";

            $bodyEn = "There are {$count} trip documents waiting for your review"
                . ($routeLabels['en'] ? " ({$routeLabels['en']})" : '')
                . ". Tap to view.";
            $bodyAr = "يوجد {$count} مستندات مرفقة من العميل بانتظار اطلاعك عليها"
                . ($routeLabels['ar'] ? " ({$routeLabels['ar']})" : '')
                . ". اضغط لعرض المستندات.";
            $bodyUr = "آپ کے جائزے کے لیے {$count} ٹرپ دستاویزات موجود ہیں"
                . ($routeLabels['ur'] ? " ({$routeLabels['ur']})" : '')
                . "۔ دیکھنے کے لیے ٹیپ کریں۔";

            $notifData = [
                'type'         => 'document',
                'sender_role'  => 'customer',
                'title'        => $titleEn,
                'body'         => $bodyEn,
                'title_en'     => $titleEn,
                'body_en'      => $bodyEn,
                'title_ar'     => $titleAr,
                'body_ar'      => $bodyAr,
                'title_ur'     => $titleUr,
                'body_ur'      => $bodyUr,
                'reference_id' => $orderCode,
                'action_route' => '/driver_received_documents_screen',
                'metadata'     => [
                    'order_id'        => $order->id,
                    'order_number'    => $orderCode,
                    'sender_role'     => 'customer',
                    'documents_count' => $count,
                ],
            ];
            $notifId = (string) Str::uuid();
            DB::table('notifications')->insert([
                'id'              => $notifId,
                'type'            => 'App\\Notifications\\DriverDocumentNotification',
                'notifiable_type' => 'App\\Models\\User',
                'notifiable_id'   => $driverId,
                'data'            => json_encode($notifData, JSON_UNESCAPED_UNICODE),
                'read_at'         => null,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
            FcmPushService::sendToUserId($driverId, array_merge($notifData, ['notification_id' => $notifId]));
        } catch (\Throwable $e) {
            // Do not interrupt trip acceptance if notification insertion fails
        }
    }

    /**
     * Insert a trilingual (EN / AR / UR) driver notification clearly identifying Customer vs Administration.
     */
    public static function notifyDriverOfDocument(
        int $driverId,
        array $docEntry,
        ?ScheduledTripOrder $order = null
    ): void {
        if ($driverId <= 0) {
            return;
        }

        try {
            $senderRole = strtolower((string) ($docEntry['sender_role'] ?? 'customer'));
            $isAdmin = $senderRole === 'admin';

            $docTitleEn = (string) ($docEntry['title_en'] ?? $docEntry['title'] ?? 'Document');
            $docTitleAr = (string) ($docEntry['title_ar'] ?? $docEntry['title'] ?? 'مستند');
            $docTitleUr = (string) ($docEntry['title_ur'] ?? $docEntry['title'] ?? 'دستاویز');

            $orderCode = $order ? ($order->order_number ?: ('STO-' . $order->id)) : null;
            $routeLabels = $order ? self::resolveOrderRouteLabels($order) : ['en' => '', 'ar' => '', 'ur' => ''];

            if ($isAdmin) {
                $titleEn = 'New Document from Administration' . ($orderCode ? " · #{$orderCode}" : '');
                $titleAr = 'مستند جديد من الإدارة' . ($orderCode ? " · #{$orderCode}" : '');
                $titleUr = 'انتظامیہ کی طرف سے نئی دستاویز' . ($orderCode ? " · #{$orderCode}" : '');

                $bodyEn = "Administration sent you \"{$docTitleEn}\""
                    . ($routeLabels['en'] ? " ({$routeLabels['en']})" : '')
                    . '. Tap to open and review.';
                $bodyAr = "تم إرسال مستند «{$docTitleAr}» إليك من قِبل الإدارة"
                    . ($routeLabels['ar'] ? " ({$routeLabels['ar']})" : '')
                    . '. اضغط للاطلاع عليه.';
                $bodyUr = "انتظامیہ کی جانب سے آپ کو دستاویز \"{$docTitleUr}\" بھیجی گئی ہے"
                    . ($routeLabels['ur'] ? " ({$routeLabels['ur']})" : '')
                    . '۔ دیکھنے کے لیے ٹیپ کریں۔';
            } else {
                $titleEn = 'New Document from Customer' . ($orderCode ? " · #{$orderCode}" : '');
                $titleAr = 'مستند جديد من العميل' . ($orderCode ? " · #{$orderCode}" : '');
                $titleUr = 'کسٹمر کی طرف سے نئی دستاویز' . ($orderCode ? " · #{$orderCode}" : '');

                $bodyEn = "Customer sent \"{$docTitleEn}\""
                    . ($orderCode ? " for trip #{$orderCode}" : '')
                    . ($routeLabels['en'] ? " ({$routeLabels['en']})" : '')
                    . '. Tap to view.';
                $bodyAr = "أرسل العميل مستند «{$docTitleAr}»"
                    . ($orderCode ? " للرحلة #{$orderCode}" : '')
                    . ($routeLabels['ar'] ? " ({$routeLabels['ar']})" : '')
                    . '. اضغط للاطلاع عليه.';
                $bodyUr = "کسٹمر نے دستاویز \"{$docTitleUr}\""
                    . ($orderCode ? " ٹرپ #{$orderCode} کے لیے" : '')
                    . ($routeLabels['ur'] ? " ({$routeLabels['ur']})" : '')
                    . ' بھیجی ہے۔ دیکھنے کے لیے ٹیپ کریں۔';
            }

            $notifData = [
                'type'         => 'document',
                'sender_role'  => $isAdmin ? 'admin' : 'customer',
                'title'        => $titleEn,
                'body'         => $bodyEn,
                'title_en'     => $titleEn,
                'body_en'      => $bodyEn,
                'title_ar'     => $titleAr,
                'body_ar'      => $bodyAr,
                'title_ur'     => $titleUr,
                'body_ur'      => $bodyUr,
                'reference_id' => $orderCode ?: ($docEntry['doc_id'] ?? null),
                'action_route' => '/driver_received_documents_screen',
                'metadata'     => [
                    'doc_id'       => $docEntry['doc_id'] ?? null,
                    'order_id'     => $order ? $order->id : null,
                    'order_number' => $orderCode,
                    'trip_id'      => $order ? $order->scheduled_trip_id : null,
                    'sender_role'  => $isAdmin ? 'admin' : 'customer',
                    'file_url'     => $docEntry['file_url'] ?? null,
                    'file_type'    => $docEntry['file_type'] ?? null,
                ],
            ];
            $notifId = (string) Str::uuid();
            DB::table('notifications')->insert([
                'id'              => $notifId,
                'type'            => 'App\\Notifications\\DriverDocumentNotification',
                'notifiable_type' => 'App\\Models\\User',
                'notifiable_id'   => $driverId,
                'data'            => json_encode($notifData, JSON_UNESCAPED_UNICODE),
                'read_at'         => null,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
            FcmPushService::sendToUserId($driverId, array_merge($notifData, ['notification_id' => $notifId]));
        } catch (\Throwable $e) {
            // Fail gracefully without breaking API upload response
        }
    }

    /**
     * Resolve the parent Transport Company user_id if $driverId is a company-employed driver.
     */
    public static function resolveParentTransportCompanyId(
        int $driverId,
        ?ScheduledTripOrder $order = null
    ): ?int {
        if ($driverId <= 0) {
            return null;
        }

        try {
            TransportCompanyService::ensureSchema();

            $profile = DriverProfile::where('user_id', $driverId)->first();
            if ($profile && !empty($profile->parent_company_id)) {
                $parentId = (int) $profile->parent_company_id;
                if ($parentId > 0 && $parentId !== $driverId) {
                    return $parentId;
                }
            }

            if ($order && Schema::hasColumn('scheduled_trip_driver_invitations', 'transport_company_id')) {
                $tcId = ScheduledTripDriverInvitation::where('scheduled_trip_order_id', $order->id)
                    ->where('driver_id', $driverId)
                    ->whereNotNull('transport_company_id')
                    ->value('transport_company_id');
                if ($tcId && (int) $tcId > 0 && (int) $tcId !== $driverId) {
                    return (int) $tcId;
                }
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    /**
     * Return compact driver display metadata (id, name, login code) for company notifications & cards.
     */
    private static function resolveDriverBriefInfo(int $driverId): array
    {
        $u = User::find($driverId);
        if (!$u) {
            return [
                'id'   => $driverId,
                'name' => 'Driver #' . $driverId,
                'code' => null,
            ];
        }

        $name = trim(($u->fname ?? '') . ' ' . ($u->lname ?? ''));
        if ($name === '') {
            $name = $u->client_code ?: ('Driver #' . $driverId);
        }

        return [
            'id'   => (int) $u->id,
            'name' => $name,
            'code' => !empty($u->client_code) ? trim((string) $u->client_code) : null,
        ];
    }

    /**
     * When a document is sent to one or more drivers, mirror a monitoring copy into each driver's
     * parent Transport Company account and send a dedicated trilingual notification to that company.
     */
    public static function mirrorAndNotifyParentCompaniesForDrivers(
        array $driverIds,
        array $docEntry,
        ?ScheduledTripOrder $order = null,
        bool $silentNotification = false
    ): void {
        if (empty($driverIds)) {
            return;
        }

        try {
            $groupedByCompany = [];
            foreach (array_unique(array_map('intval', $driverIds)) as $dId) {
                if ($dId <= 0) {
                    continue;
                }
                $compId = self::resolveParentTransportCompanyId($dId, $order);
                if ($compId !== null && $compId > 0 && $compId !== $dId) {
                    $groupedByCompany[$compId][$dId] = self::resolveDriverBriefInfo($dId);
                }
            }

            if (empty($groupedByCompany)) {
                return;
            }

            $docUid = trim((string) ($docEntry['doc_id'] ?? ''));
            if ($docUid === '') {
                return;
            }

            foreach ($groupedByCompany as $companyId => $driversMap) {
                $driversList = array_values($driversMap);
                $firstDriverId = (int) ($driversList[0]['id'] ?? 0);
                $combinedNames = implode('، ', array_filter(array_map(fn($x) => $x['name'] ?? '', $driversList)));
                $combinedCodes = implode(', ', array_filter(array_map(fn($x) => $x['code'] ?? '', $driversList)));

                $isNewCompanyCopy = true;
                if (self::ensureTable()) {
                    $existingCopy = DriverSharedDocument::where('doc_uid', $docUid)
                        ->where('driver_id', $companyId)
                        ->first();

                    if (!$existingCopy) {
                        DriverSharedDocument::create([
                            'doc_uid'                 => $docUid,
                            'driver_id'               => $companyId,
                            'scheduled_trip_order_id' => $order ? $order->id : null,
                            'scheduled_trip_id'       => $order ? $order->scheduled_trip_id : null,
                            'sender_role'             => $docEntry['sender_role'] ?? 'customer',
                            'sender_id'               => $docEntry['sender_id'] ?? null,
                            'sender_name'             => $docEntry['sender_name'] ?? null,
                            'title'                   => $docEntry['title'] ?? 'Document',
                            'note'                    => $docEntry['note'] ?? null,
                            'file_name'               => $docEntry['file_name'] ?? '',
                            'original_name'           => $docEntry['original_name'] ?? ($docEntry['file_name'] ?? ''),
                            'file_path'               => $docEntry['file_path'] ?? '',
                            'file_size'               => $docEntry['file_size'] ?? '',
                            'file_type'               => $docEntry['file_type'] ?? 'pdf',
                            'is_required'             => (bool) ($docEntry['is_required'] ?? false),
                            'is_company_copy'         => true,
                            'assigned_driver_id'      => $firstDriverId > 0 ? $firstDriverId : null,
                            'assigned_driver_name'    => $combinedNames !== '' ? Str::limit($combinedNames, 240, '') : null,
                            'assigned_driver_code'    => $combinedCodes !== '' ? Str::limit($combinedCodes, 60, '') : null,
                            'seen_at'                 => null,
                        ]);
                    } else {
                        $isNewCompanyCopy = false;
                        $needsSave = false;
                        $curNames = trim((string) ($existingCopy->assigned_driver_name ?? ''));
                        foreach ($driversList as $dInfo) {
                            $singleNm = trim((string) ($dInfo['name'] ?? ''));
                            if ($singleNm !== '' && !str_contains($curNames, $singleNm)) {
                                $curNames = $curNames !== '' ? ($curNames . '، ' . $singleNm) : $singleNm;
                                $needsSave = true;
                            }
                        }
                        if ($needsSave) {
                            $existingCopy->assigned_driver_name = Str::limit($curNames, 240, '');
                        }
                        if (empty($existingCopy->assigned_driver_code) && $combinedCodes !== '') {
                            $existingCopy->assigned_driver_code = Str::limit($combinedCodes, 60, '');
                            $needsSave = true;
                        }
                        if ($needsSave) {
                            $existingCopy->save();
                        }
                    }
                }

                if (!$silentNotification && $isNewCompanyCopy) {
                    self::notifyTransportCompanyOfDriverDocument(
                        (int) $companyId,
                        $driversList,
                        $docEntry,
                        $order
                    );
                }
            }
        } catch (\Throwable $e) {
            // Do not break document upload flow if company mirror fails
        }
    }

    /**
     * Send a dedicated trilingual notification to the parent Transport Company naming the exact driver,
     * document title, and trip number.
     */
    public static function notifyTransportCompanyOfDriverDocument(
        int $companyId,
        array $driversList,
        array $docEntry,
        ?ScheduledTripOrder $order = null
    ): void {
        if ($companyId <= 0 || empty($driversList)) {
            return;
        }

        try {
            $senderRole = strtolower((string) ($docEntry['sender_role'] ?? 'customer'));
            $isAdmin = $senderRole === 'admin';

            $docTitleEn = (string) ($docEntry['title_en'] ?? $docEntry['title'] ?? 'Document');
            $docTitleAr = (string) ($docEntry['title_ar'] ?? $docEntry['title'] ?? 'مستند');
            $docTitleUr = (string) ($docEntry['title_ur'] ?? $docEntry['title'] ?? 'دستاویز');

            $driverNamesAr = implode('، ', array_map(fn($d) => (string) ($d['name'] ?? ''), $driversList));
            $driverNamesEn = implode(', ', array_map(fn($d) => (string) ($d['name'] ?? ''), $driversList));

            $driverWithCodePartsAr = [];
            $driverWithCodePartsEn = [];
            foreach ($driversList as $d) {
                $nm = (string) ($d['name'] ?? '');
                $cd = !empty($d['code']) ? ('#' . ltrim((string) $d['code'], '#')) : '';
                $driverWithCodePartsAr[] = $cd !== '' ? "{$nm} ({$cd})" : $nm;
                $driverWithCodePartsEn[] = $cd !== '' ? "{$nm} ({$cd})" : $nm;
            }
            $driverFullLabelAr = implode('، ', $driverWithCodePartsAr);
            $driverFullLabelEn = implode(', ', $driverWithCodePartsEn);

            $orderCode = $order ? ($order->order_number ?: ('STO-' . $order->id)) : null;
            $routeLabels = $order ? self::resolveOrderRouteLabels($order) : ['en' => '', 'ar' => '', 'ur' => ''];

            if ($isAdmin) {
                $titleEn = "Admin Document for Driver {$driverNamesEn}" . ($orderCode ? " · #{$orderCode}" : '');
                $titleAr = "مستند إداري مرسل للسائق {$driverNamesAr}" . ($orderCode ? " · #{$orderCode}" : '');
                $titleUr = "ڈرائیور {$driverNamesEn} کے لیے انتظامی دستاویز" . ($orderCode ? " · #{$orderCode}" : '');

                $bodyEn = "Administration sent \"{$docTitleEn}\" to your driver {$driverFullLabelEn}"
                    . ($orderCode ? " for trip #{$orderCode}" : '')
                    . ($routeLabels['en'] ? " ({$routeLabels['en']})" : '')
                    . '. A copy is attached to your company documents.';
                $bodyAr = "أرسلت الإدارة مستند «{$docTitleAr}» للسائق «{$driverFullLabelAr}»"
                    . ($orderCode ? " للرحلة #{$orderCode}" : '')
                    . ($routeLabels['ar'] ? " ({$routeLabels['ar']})" : '')
                    . '، وتم إرفاق نسخة في مستندات شركتك للمتابعة.';
                $bodyUr = "انتظامیہ نے دستاویز \"{$docTitleUr}\" آپ کے ڈرائیور {$driverFullLabelEn} کو"
                    . ($orderCode ? " ٹرپ #{$orderCode} کے لیے" : '')
                    . ' بھیجی ہے، اور ایک کاپی آپ کی کمپنی کی دستاویزات میں منسلک کر دی گئی ہے۔';
            } else {
                $titleEn = "Customer Document for Driver {$driverNamesEn}" . ($orderCode ? " · #{$orderCode}" : '');
                $titleAr = "مستند جديد للسائق {$driverNamesAr}" . ($orderCode ? " · #{$orderCode}" : '');
                $titleUr = "ڈرائیور {$driverNamesEn} کے لیے کسٹمر کی نئی دستاویز" . ($orderCode ? " · #{$orderCode}" : '');

                $bodyEn = "Customer sent \"{$docTitleEn}\" to your driver {$driverFullLabelEn}"
                    . ($orderCode ? " for trip #{$orderCode}" : '')
                    . ($routeLabels['en'] ? " ({$routeLabels['en']})" : '')
                    . '. Attached to your company documents for monitoring.';
                $bodyAr = "تم إرسال مستند «{$docTitleAr}» من العميل للسائق «{$driverFullLabelAr}»"
                    . ($orderCode ? " للرحلة #{$orderCode}" : '')
                    . ($routeLabels['ar'] ? " ({$routeLabels['ar']})" : '')
                    . '، وتم إرفاق المستند في حساب شركتك للمتابعة.';
                $bodyUr = "کسٹمر نے دستاویز \"{$docTitleUr}\" آپ کے ڈرائیور {$driverFullLabelEn} کو"
                    . ($orderCode ? " ٹرپ #{$orderCode} کے لیے" : '')
                    . ' بھیجی ہے، اور کمپنی اکاؤنٹ میں منسلک کر دی گئی ہے۔';
            }

            $notifData = [
                'type'         => 'document',
                'sender_role'  => $isAdmin ? 'admin' : 'customer',
                'title'        => $titleEn,
                'body'         => $bodyEn,
                'title_en'     => $titleEn,
                'body_en'      => $bodyEn,
                'title_ar'     => $titleAr,
                'body_ar'      => $bodyAr,
                'title_ur'     => $titleUr,
                'body_ur'      => $bodyUr,
                'reference_id' => $orderCode ?: ($docEntry['doc_id'] ?? null),
                'action_route' => '/driver_received_documents_screen',
                'metadata'     => [
                    'doc_id'               => $docEntry['doc_id'] ?? null,
                    'order_id'             => $order ? $order->id : null,
                    'order_number'         => $orderCode,
                    'trip_id'              => $order ? $order->scheduled_trip_id : null,
                    'sender_role'          => $isAdmin ? 'admin' : 'customer',
                    'file_url'             => $docEntry['file_url'] ?? null,
                    'file_type'            => $docEntry['file_type'] ?? null,
                    'is_company_copy'      => true,
                    'assigned_driver_id'   => $driversList[0]['id'] ?? null,
                    'assigned_driver_name' => $driverNamesAr,
                    'assigned_driver_code' => $driversList[0]['code'] ?? null,
                ],
            ];
            $notifId = (string) Str::uuid();
            DB::table('notifications')->insert([
                'id'              => $notifId,
                'type'            => 'App\\Notifications\\DriverDocumentNotification',
                'notifiable_type' => 'App\\Models\\User',
                'notifiable_id'   => $companyId,
                'data'            => json_encode($notifData, JSON_UNESCAPED_UNICODE),
                'read_at'         => null,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
            FcmPushService::sendToUserId($companyId, array_merge($notifData, ['notification_id' => $notifId]));
        } catch (\Throwable $e) {
            // Fail gracefully
        }
    }

    /**
     * Batch notification for Transport Company when one of its drivers is assigned to an order
     * that already has multiple booking-time documents attached.
     */
    public static function notifyTransportCompanyOfBatchOrderDocuments(
        int $companyId,
        int $driverId,
        int $count,
        ScheduledTripOrder $order
    ): void {
        if ($companyId <= 0 || $driverId <= 0 || $count <= 0) {
            return;
        }

        try {
            $orderCode = $order->order_number ?: ('STO-' . $order->id);

            // Prevent duplicate batch notifications when multiple fleet drivers accept trucks on the same order
            $alreadyNotified = DB::table('notifications')
                ->where('notifiable_id', $companyId)
                ->where('type', 'App\\Notifications\\DriverDocumentNotification')
                ->where('created_at', '>=', now()->subMinutes(2))
                ->where('data', 'like', '%"order_number":"' . $orderCode . '"%')
                ->where('data', 'like', '%"documents_count":%')
                ->exists();
            if ($alreadyNotified) {
                return;
            }

            $drv = self::resolveDriverBriefInfo($driverId);
            $drvName = $drv['name'];
            $drvFull = !empty($drv['code'])
                ? ($drvName . ' (#' . ltrim((string) $drv['code'], '#') . ')')
                : $drvName;

            $routeLabels = self::resolveOrderRouteLabels($order);

            $titleEn = "{$count} Trip Documents for Driver {$drvName} · #{$orderCode}";
            $titleAr = "{$count} مستندات مرفقة للسائق {$drvName} · #{$orderCode}";
            $titleUr = "ڈرائیور {$drvName} کے ٹرپ کے لیے {$count} دستاویزات · #{$orderCode}";

            $bodyEn = "Customer attached {$count} documents for driver {$drvFull} on trip #{$orderCode}"
                . ($routeLabels['en'] ? " ({$routeLabels['en']})" : '')
                . '. Copies are available in your company documents.';
            $bodyAr = "أرفق العميل {$count} مستندات للسائق «{$drvFull}» للرحلة #{$orderCode}"
                . ($routeLabels['ar'] ? " ({$routeLabels['ar']})" : '')
                . '، وتم إرفاقها في مستندات شركتك للمتابعة.';
            $bodyUr = "کسٹمر نے ٹرپ #{$orderCode} پر ڈرائیور {$drvFull} کے لیے {$count} دستاویزات منسلک کی ہیں، جو کمپنی اکاؤنٹ میں دستیاب ہیں۔";

            $notifData = [
                'type'         => 'document',
                'sender_role'  => 'customer',
                'title'        => $titleEn,
                'body'         => $bodyEn,
                'title_en'     => $titleEn,
                'body_en'      => $bodyEn,
                'title_ar'     => $titleAr,
                'body_ar'      => $bodyAr,
                'title_ur'     => $titleUr,
                'body_ur'      => $bodyUr,
                'reference_id' => $orderCode,
                'action_route' => '/driver_received_documents_screen',
                'metadata'     => [
                    'order_id'             => $order->id,
                    'order_number'         => $orderCode,
                    'sender_role'          => 'customer',
                    'documents_count'      => $count,
                    'is_company_copy'      => true,
                    'assigned_driver_id'   => $drv['id'],
                    'assigned_driver_name' => $drvName,
                    'assigned_driver_code' => $drv['code'],
                ],
            ];
            $notifId = (string) Str::uuid();
            DB::table('notifications')->insert([
                'id'              => $notifId,
                'type'            => 'App\\Notifications\\DriverDocumentNotification',
                'notifiable_type' => 'App\\Models\\User',
                'notifiable_id'   => $companyId,
                'data'            => json_encode($notifData, JSON_UNESCAPED_UNICODE),
                'read_at'         => null,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
            FcmPushService::sendToUserId($companyId, array_merge($notifData, ['notification_id' => $notifId]));
        } catch (\Throwable $e) {
            // Fail gracefully
        }
    }

    /**
     * Aggregate all shared documents (from Customer orders + from Administration) for a driver
     * or for a Transport Company (including monitoring copies of all fleet drivers' documents
     * with isolated company vs actual-driver read status).
     */
    public static function listForDriver(int $driverId): array
    {
        if ($driverId <= 0) {
            return [
                'unread_count'          => 0,
                'unread_customer_count' => 0,
                'unread_admin_count'    => 0,
                'documents'             => [],
            ];
        }

        $viewer = User::find($driverId);
        $accountMeta = TransportCompanyService::resolveDriverAccountMeta($viewer);
        $isTransportCompany = !empty($accountMeta['is_transport_company']);

        if ($isTransportCompany) {
            return self::listForTransportCompany($driverId);
        }

        $itemsByDocId = [];

        // 1. Direct & mirrored rows from driver_shared_documents
        if (self::ensureTable()) {
            $directRows = DriverSharedDocument::with([
                'order.scheduledTrip.route.originCity',
                'order.scheduledTrip.route.destinationCity',
                'order.pickupCity',
                'order.dropoffCity',
                'order.customer.companyProfile',
            ])
                ->where('driver_id', $driverId)
                ->where(function ($q) {
                    $q->whereNull('is_company_copy')->orWhere('is_company_copy', 0);
                })
                ->orderByDesc('id')
                ->take(150)
                ->get();

            foreach ($directRows as $row) {
                $ord = $row->order;
                $seenBy = is_array($row->seen_by_json) ? $row->seen_by_json : [];
                if ($row->seen_at && empty($seenBy)) {
                    $seenBy[] = [
                        'driver_id'   => $driverId,
                        'driver_name' => 'Driver #' . $driverId,
                        'seen_at'     => $row->seen_at->toIso8601String(),
                    ];
                }

                $normalized = self::normalizeOrderDocumentEntry([
                    'doc_id'          => $row->doc_uid,
                    'title'           => $row->title,
                    'note'            => $row->note,
                    'sender_role'     => $row->sender_role ?: 'customer',
                    'sender_id'       => $row->sender_id,
                    'sender_name'     => $row->sender_name,
                    'target_driver_id'=> $row->driver_id,
                    'file_name'       => $row->file_name,
                    'original_name'   => $row->original_name ?: $row->file_name,
                    'file_path'       => $row->file_path,
                    'file_size'       => $row->file_size,
                    'file_type'       => $row->file_type,
                    'is_required'     => (bool) $row->is_required,
                    'uploaded_at'     => $row->created_at ? $row->created_at->format('Y-m-d H:i:s') : now()->format('Y-m-d H:i:s'),
                    'seen_by_drivers' => $seenBy,
                ], $ord, 0, $driverId);

                if ($row->seen_at) {
                    $normalized['is_seen'] = true;
                    $normalized['seen_at'] = $row->seen_at->toIso8601String();
                }

                $itemsByDocId[$normalized['doc_id']] = self::enrichWithOrderContext($normalized, $ord);
            }
        }

        // 2. Documents stored on ScheduledTripOrders assigned to this driver (covers booking-time & legacy docs)
        $acceptedOrderIds = ScheduledTripDriverInvitation::where('driver_id', $driverId)
            ->whereIn('status', ['accepted', 'completed'])
            ->whereNotNull('scheduled_trip_order_id')
            ->pluck('scheduled_trip_order_id')
            ->map(fn($v) => (int) $v)
            ->all();

        $acceptedTripIds = ScheduledTripDriverInvitation::where('driver_id', $driverId)
            ->whereIn('status', ['accepted', 'completed'])
            ->whereNull('scheduled_trip_order_id')
            ->whereNotNull('scheduled_trip_id')
            ->pluck('scheduled_trip_id')
            ->map(fn($v) => (int) $v)
            ->all();

        $ordersQuery = ScheduledTripOrder::with([
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCity',
            'pickupCity',
            'dropoffCity',
            'customer.companyProfile',
        ])->whereNotNull('documents');

        $ordersQuery->where(function ($q) use ($driverId, $acceptedOrderIds, $acceptedTripIds) {
            $q->where(function ($dq) use ($driverId) {
                $dq->where('driver_id', $driverId)
                   ->whereNotIn('status', ['new', 'pending', 'canceled', 'cancelled']);
            });
            if (!empty($acceptedOrderIds)) {
                $q->orWhereIn('id', $acceptedOrderIds);
            }
            if (!empty($acceptedTripIds)) {
                $q->orWhereIn('scheduled_trip_id', $acceptedTripIds);
            }
        });

        $driverOrders = $ordersQuery->orderByDesc('id')->take(80)->get();

        foreach ($driverOrders as $ord) {
            $normDocs = self::normalizeOrderDocumentsList($ord, $driverId);
            foreach ($normDocs as $d) {
                $docKey = $d['doc_id'];
                if (isset($itemsByDocId[$docKey])) {
                    // Merge seen status if seen in either storage
                    if (!empty($d['is_seen']) && empty($itemsByDocId[$docKey]['is_seen'])) {
                        $itemsByDocId[$docKey]['is_seen'] = true;
                        $itemsByDocId[$docKey]['seen_at'] = $d['seen_at'];
                    }
                    continue;
                }
                $itemsByDocId[$docKey] = self::enrichWithOrderContext($d, $ord);
            }
        }

        return self::buildSortedSummaryResponse(array_values($itemsByDocId));
    }

    /**
     * Specialized aggregator for Transport Company accounts:
     * - Includes direct company documents + all documents sent to any of the company's fleet drivers
     *   (including retroactive discovery of existing trip documents).
     * - Keeps `is_seen` strictly tracking whether the Transport Company account opened the copy.
     * - Tracks `is_seen_by_assigned_driver` separately so the company knows whether the driver himself opened it.
     */
    private static function listForTransportCompany(int $companyUserId): array
    {
        $subDriverIds = TransportCompanyService::getCompanyDriverIds($companyUserId);
        $subDriversMap = [];
        if (!empty($subDriverIds)) {
            $subUsers = User::whereIn('id', $subDriverIds)->get(['id', 'fname', 'lname', 'client_code']);
            foreach ($subUsers as $su) {
                $nm = trim(($su->fname ?? '') . ' ' . ($su->lname ?? ''));
                if ($nm === '') {
                    $nm = $su->client_code ?: ('Driver #' . $su->id);
                }
                $subDriversMap[(int) $su->id] = [
                    'id'   => (int) $su->id,
                    'name' => $nm,
                    'code' => !empty($su->client_code) ? trim((string) $su->client_code) : null,
                ];
            }
        }

        $allFleetUserIds = array_values(array_unique(array_merge([$companyUserId], $subDriverIds)));

        $companyRowByDocUid = [];
        $subDriverRowsByDocUid = [];

        if (self::ensureTable()) {
            $companyRows = DriverSharedDocument::with([
                'order.scheduledTrip.route.originCity',
                'order.scheduledTrip.route.destinationCity',
                'order.pickupCity',
                'order.dropoffCity',
                'order.customer.companyProfile',
            ])
                ->where('driver_id', $companyUserId)
                ->orderByDesc('id')
                ->take(200)
                ->get();

            foreach ($companyRows as $cRow) {
                if (!isset($companyRowByDocUid[$cRow->doc_uid])) {
                    $companyRowByDocUid[$cRow->doc_uid] = $cRow;
                }
            }

            if (!empty($subDriverIds)) {
                $subRows = DriverSharedDocument::with([
                    'order.scheduledTrip.route.originCity',
                    'order.scheduledTrip.route.destinationCity',
                    'order.pickupCity',
                    'order.dropoffCity',
                    'order.customer.companyProfile',
                ])
                    ->whereIn('driver_id', $subDriverIds)
                    ->where(function ($q) {
                        $q->whereNull('is_company_copy')->orWhere('is_company_copy', 0);
                    })
                    ->orderByDesc('id')
                    ->take(250)
                    ->get();

                foreach ($subRows as $sRow) {
                    $subDriverRowsByDocUid[$sRow->doc_uid][] = $sRow;
                }
            }
        }

        // Gather accepted/completed invitations across the company & all its fleet drivers
        $invQuery = ScheduledTripDriverInvitation::whereIn('status', ['accepted', 'completed'])
            ->where(function ($q) use ($allFleetUserIds, $companyUserId) {
                $q->whereIn('driver_id', $allFleetUserIds);
                if (Schema::hasColumn('scheduled_trip_driver_invitations', 'transport_company_id')) {
                    $q->orWhere('transport_company_id', $companyUserId);
                }
            });

        $invRows = $invQuery->get([
            'scheduled_trip_order_id',
            'scheduled_trip_id',
            'driver_id',
        ]);

        $acceptedOrderIds = [];
        $acceptedTripIds = [];
        $orderAssignedSubDriverIds = [];
        $tripAssignedSubDriverIds = [];

        foreach ($invRows as $inv) {
            $dId = (int) ($inv->driver_id ?? 0);
            if (!empty($inv->scheduled_trip_order_id)) {
                $oId = (int) $inv->scheduled_trip_order_id;
                $acceptedOrderIds[] = $oId;
                if ($dId > 0 && isset($subDriversMap[$dId])) {
                    $orderAssignedSubDriverIds[$oId][$dId] = $dId;
                }
            } elseif (!empty($inv->scheduled_trip_id)) {
                $tId = (int) $inv->scheduled_trip_id;
                $acceptedTripIds[] = $tId;
                if ($dId > 0 && isset($subDriversMap[$dId])) {
                    $tripAssignedSubDriverIds[$tId][$dId] = $dId;
                }
            }
        }

        $acceptedOrderIds = array_values(array_unique($acceptedOrderIds));
        $acceptedTripIds = array_values(array_unique($acceptedTripIds));

        $itemsByDocId = [];

        // Helper closure to compute assigned driver display + actual driver read-receipt status
        $resolveSubDriverMeta = function (
            string $docUid,
            ?ScheduledTripOrder $ord,
            ?DriverSharedDocument $compRow,
            array $orderDocSeenByDrivers = [],
            ?int $targetDriverId = null
        ) use (
            $subDriversMap,
            $subDriverRowsByDocUid,
            $orderAssignedSubDriverIds,
            $tripAssignedSubDriverIds
        ): array {
            $matchedDrivers = [];

            if ($targetDriverId && isset($subDriversMap[$targetDriverId])) {
                $matchedDrivers[$targetDriverId] = $subDriversMap[$targetDriverId];
            }

            if (empty($matchedDrivers) && !empty($subDriverRowsByDocUid[$docUid])) {
                foreach ($subDriverRowsByDocUid[$docUid] as $sr) {
                    $sdId = (int) $sr->driver_id;
                    if (isset($subDriversMap[$sdId])) {
                        $matchedDrivers[$sdId] = $subDriversMap[$sdId];
                    }
                }
            }

            if (empty($matchedDrivers) && $ord) {
                if (!empty($orderAssignedSubDriverIds[$ord->id])) {
                    foreach ($orderAssignedSubDriverIds[$ord->id] as $sdId) {
                        if (isset($subDriversMap[$sdId])) {
                            $matchedDrivers[$sdId] = $subDriversMap[$sdId];
                        }
                    }
                } elseif ($ord->scheduled_trip_id && !empty($tripAssignedSubDriverIds[$ord->scheduled_trip_id])) {
                    foreach ($tripAssignedSubDriverIds[$ord->scheduled_trip_id] as $sdId) {
                        if (isset($subDriversMap[$sdId])) {
                            $matchedDrivers[$sdId] = $subDriversMap[$sdId];
                        }
                    }
                } elseif ($ord->driver_id && isset($subDriversMap[(int) $ord->driver_id])) {
                    $sdId = (int) $ord->driver_id;
                    $matchedDrivers[$sdId] = $subDriversMap[$sdId];
                }
            }

            $assignedId = null;
            $assignedName = null;
            $assignedCode = null;

            if (!empty($matchedDrivers)) {
                $list = array_values($matchedDrivers);
                $assignedId = (int) $list[0]['id'];
                $assignedName = implode('، ', array_filter(array_map(fn($x) => $x['name'], $list)));
                $codes = implode(', ', array_filter(array_map(fn($x) => $x['code'], $list)));
                $assignedCode = $codes !== '' ? $codes : null;
            } elseif ($compRow && (!empty($compRow->assigned_driver_name) || !empty($compRow->assigned_driver_id))) {
                $assignedId = $compRow->assigned_driver_id ? (int) $compRow->assigned_driver_id : null;
                $assignedName = $compRow->assigned_driver_name;
                $assignedCode = $compRow->assigned_driver_code;
                if (empty($assignedName) && $assignedId && isset($subDriversMap[$assignedId])) {
                    $assignedName = $subDriversMap[$assignedId]['name'];
                    $assignedCode = $subDriversMap[$assignedId]['code'];
                }
            }

            // Check whether the ACTUAL assigned sub-driver opened the document
            $isSeenByDriver = false;
            $driverSeenAt = null;

            if (!empty($subDriverRowsByDocUid[$docUid])) {
                foreach ($subDriverRowsByDocUid[$docUid] as $sr) {
                    $srDrvId = (int) ($sr->driver_id ?? 0);
                    if ($sr->seen_at !== null && (empty($matchedDrivers) || isset($matchedDrivers[$srDrvId]))) {
                        $isSeenByDriver = true;
                        $driverSeenAt = $sr->seen_at->toIso8601String();
                        break;
                    }
                }
            }

            if (!$isSeenByDriver && !empty($orderDocSeenByDrivers)) {
                foreach ($orderDocSeenByDrivers as $entry) {
                    $sDrvId = (int) ($entry['driver_id'] ?? 0);
                    if ($sDrvId > 0 && isset($subDriversMap[$sDrvId]) && (empty($matchedDrivers) || isset($matchedDrivers[$sDrvId]))) {
                        $isSeenByDriver = true;
                        $driverSeenAt = !empty($entry['seen_at']) ? (string) $entry['seen_at'] : null;
                        break;
                    }
                }
            }

            return [
                'is_company_monitoring_copy' => !empty($assignedName) || ($compRow && $compRow->is_company_copy),
                'assigned_driver_id'         => $assignedId,
                'assigned_driver_name'       => $assignedName,
                'assigned_driver_code'       => $assignedCode,
                'is_seen_by_assigned_driver' => $isSeenByDriver,
                'assigned_driver_seen_at'    => $driverSeenAt,
            ];
        };

        // 1. Process Company's own DriverSharedDocument rows (direct admin docs + mirrored company copies)
        foreach ($companyRowByDocUid as $docUid => $cRow) {
            $ord = $cRow->order;
            $normalized = self::normalizeOrderDocumentEntry([
                'doc_id'           => $cRow->doc_uid,
                'title'            => $cRow->title,
                'note'             => $cRow->note,
                'sender_role'      => $cRow->sender_role ?: 'customer',
                'sender_id'        => $cRow->sender_id,
                'sender_name'      => $cRow->sender_name,
                'target_driver_id' => $cRow->assigned_driver_id ?: $cRow->driver_id,
                'file_name'        => $cRow->file_name,
                'original_name'    => $cRow->original_name ?: $cRow->file_name,
                'file_path'        => $cRow->file_path,
                'file_size'        => $cRow->file_size,
                'file_type'        => $cRow->file_type,
                'is_required'      => (bool) $cRow->is_required,
                'uploaded_at'      => $cRow->created_at ? $cRow->created_at->format('Y-m-d H:i:s') : now()->format('Y-m-d H:i:s'),
                'seen_by_drivers'  => [],
            ], $ord, 0, $companyUserId);

            $normalized['is_seen'] = $cRow->seen_at !== null;
            $normalized['seen_at'] = $cRow->seen_at ? $cRow->seen_at->toIso8601String() : null;

            $subMeta = $resolveSubDriverMeta(
                $docUid,
                $ord,
                $cRow,
                [],
                $cRow->assigned_driver_id ? (int) $cRow->assigned_driver_id : null
            );

            $enriched = self::enrichWithOrderContext(array_merge($normalized, $subMeta), $ord);
            $itemsByDocId[$docUid] = $enriched;
        }

        // 2. Retroactively include sub-drivers' DriverSharedDocument rows that don't yet have a company row
        foreach ($subDriverRowsByDocUid as $docUid => $sRows) {
            if (isset($itemsByDocId[$docUid])) {
                continue;
            }
            $firstRow = $sRows[0];
            $ord = $firstRow->order;
            $compRow = $companyRowByDocUid[$docUid] ?? null;

            $normalized = self::normalizeOrderDocumentEntry([
                'doc_id'           => $firstRow->doc_uid,
                'title'            => $firstRow->title,
                'note'             => $firstRow->note,
                'sender_role'      => $firstRow->sender_role ?: 'customer',
                'sender_id'        => $firstRow->sender_id,
                'sender_name'      => $firstRow->sender_name,
                'target_driver_id' => $firstRow->driver_id,
                'file_name'        => $firstRow->file_name,
                'original_name'    => $firstRow->original_name ?: $firstRow->file_name,
                'file_path'        => $firstRow->file_path,
                'file_size'        => $firstRow->file_size,
                'file_type'        => $firstRow->file_type,
                'is_required'      => (bool) $firstRow->is_required,
                'uploaded_at'      => $firstRow->created_at ? $firstRow->created_at->format('Y-m-d H:i:s') : now()->format('Y-m-d H:i:s'),
                'seen_by_drivers'  => [],
            ], $ord, 0, $companyUserId);

            $normalized['is_seen'] = $compRow && $compRow->seen_at !== null;
            $normalized['seen_at'] = ($compRow && $compRow->seen_at) ? $compRow->seen_at->toIso8601String() : null;

            $subMeta = $resolveSubDriverMeta($docUid, $ord, $compRow, [], (int) $firstRow->driver_id);
            $itemsByDocId[$docUid] = self::enrichWithOrderContext(array_merge($normalized, $subMeta), $ord);
        }

        // 3. Include all order documents across the company & its sub-drivers (covers booking-time & earlier docs)
        $ordersQuery = ScheduledTripOrder::with([
            'scheduledTrip.route.originCity',
            'scheduledTrip.route.destinationCity',
            'pickupCity',
            'dropoffCity',
            'customer.companyProfile',
        ])->whereNotNull('documents');

        $ordersQuery->where(function ($q) use ($allFleetUserIds, $acceptedOrderIds, $acceptedTripIds) {
            $q->where(function ($dq) use ($allFleetUserIds) {
                $dq->whereIn('driver_id', $allFleetUserIds)
                   ->whereNotIn('status', ['new', 'pending', 'canceled', 'cancelled']);
            });
            if (!empty($acceptedOrderIds)) {
                $q->orWhereIn('id', $acceptedOrderIds);
            }
            if (!empty($acceptedTripIds)) {
                $q->orWhereIn('scheduled_trip_id', $acceptedTripIds);
            }
        });

        $fleetOrders = $ordersQuery->orderByDesc('id')->take(100)->get();

        foreach ($fleetOrders as $ord) {
            $normDocs = self::normalizeOrderDocumentsList($ord, null);
            foreach ($normDocs as $d) {
                $targetDrvId = !empty($d['target_driver_id']) ? (int) $d['target_driver_id'] : null;
                // Skip documents explicitly targeted ONLY to an unrelated driver outside this company's fleet
                if ($targetDrvId !== null && $targetDrvId > 0 && !in_array($targetDrvId, $allFleetUserIds, true)) {
                    continue;
                }
                $docKey = $d['doc_id'];
                $compRow = $companyRowByDocUid[$docKey] ?? null;
                $seenByDriversArr = isset($d['seen_by_drivers']) && is_array($d['seen_by_drivers'])
                    ? $d['seen_by_drivers']
                    : [];

                $subMeta = $resolveSubDriverMeta($docKey, $ord, $compRow, $seenByDriversArr, $targetDrvId);

                if (isset($itemsByDocId[$docKey])) {
                    // Enrich driver read-receipt status if $ord->documents recorded seen_by_drivers
                    if (!empty($subMeta['is_seen_by_assigned_driver']) && empty($itemsByDocId[$docKey]['is_seen_by_assigned_driver'])) {
                        $itemsByDocId[$docKey]['is_seen_by_assigned_driver'] = true;
                        $itemsByDocId[$docKey]['assigned_driver_seen_at'] = $subMeta['assigned_driver_seen_at'];
                    }
                    if (empty($itemsByDocId[$docKey]['assigned_driver_name']) && !empty($subMeta['assigned_driver_name'])) {
                        $itemsByDocId[$docKey]['is_company_monitoring_copy'] = true;
                        $itemsByDocId[$docKey]['assigned_driver_id'] = $subMeta['assigned_driver_id'];
                        $itemsByDocId[$docKey]['assigned_driver_name'] = $subMeta['assigned_driver_name'];
                        $itemsByDocId[$docKey]['assigned_driver_code'] = $subMeta['assigned_driver_code'];
                    }
                    continue;
                }

                $d['is_seen'] = $compRow && $compRow->seen_at !== null;
                $d['seen_at'] = ($compRow && $compRow->seen_at) ? $compRow->seen_at->toIso8601String() : null;

                $itemsByDocId[$docKey] = self::enrichWithOrderContext(array_merge($d, $subMeta), $ord);
            }
        }

        return self::buildSortedSummaryResponse(array_values($itemsByDocId));
    }

    /**
     * Sort unread documents first (newest on top) and compute unread counters by sender role.
     */
    private static function buildSortedSummaryResponse(array $documents): array
    {
        usort($documents, function (array $a, array $b) {
            $aSeen = !empty($a['is_seen']) ? 1 : 0;
            $bSeen = !empty($b['is_seen']) ? 1 : 0;
            if ($aSeen !== $bSeen) {
                return $aSeen <=> $bSeen; // Unread first
            }
            return strcmp((string) ($b['uploaded_at'] ?? ''), (string) ($a['uploaded_at'] ?? ''));
        });

        $unreadCount = 0;
        $unreadCustomerCount = 0;
        $unreadAdminCount = 0;
        foreach ($documents as $doc) {
            if (empty($doc['is_seen'])) {
                $unreadCount++;
                if (($doc['sender_role'] ?? 'customer') === 'admin') {
                    $unreadAdminCount++;
                } else {
                    $unreadCustomerCount++;
                }
            }
        }

        return [
            'unread_count'          => $unreadCount,
            'unread_customer_count' => $unreadCustomerCount,
            'unread_admin_count'    => $unreadAdminCount,
            'documents'             => $documents,
        ];
    }

    /**
     * Mark a shared document (or all unread documents if $docId === 'all') as seen by a driver.
     *
     * IMPORTANT ISOLATION FOR TRANSPORT COMPANIES:
     * When $driverId is a Transport Company (`is_transport_company === true`), opening/marking a document
     * updates ONLY the company's internal monitoring record (`driver_id = $companyId`, `is_company_copy = 1`)
     * and company notifications. It NEVER marks `$order->documents[*]['seen_by_drivers']` or any sub-driver's
     * record, so the Customer App will NOT see "Viewed by driver" until the actual assigned driver opens it!
     */
    public static function markSeenByDriver(int $driverId, string $docId, ?int $orderId = null): bool
    {
        if ($driverId <= 0 || trim($docId) === '') {
            return false;
        }

        $driver = User::find($driverId);
        $accountMeta = TransportCompanyService::resolveDriverAccountMeta($driver);
        if (!empty($accountMeta['is_transport_company'])) {
            return self::markSeenByTransportCompanyOnly($driverId, $docId, $orderId);
        }

        $driverName = $driver
            ? (trim(($driver->fname ?? '') . ' ' . ($driver->lname ?? '')) ?: ('Driver #' . $driverId))
            : ('Driver #' . $driverId);
        $seenIso = now()->toIso8601String();
        $updated = false;

        if (self::ensureTable()) {
            $rowQuery = DriverSharedDocument::where(function ($q) use ($driverId) {
                $q->where('driver_id', $driverId)->orWhereNull('driver_id');
            })->where(function ($q) {
                $q->whereNull('is_company_copy')->orWhere('is_company_copy', 0);
            });
            if ($docId !== 'all') {
                $rowQuery->where('doc_uid', $docId);
            }
            if ($orderId !== null && $orderId > 0) {
                $rowQuery->where('scheduled_trip_order_id', $orderId);
            }

            $rows = $rowQuery->get();
            foreach ($rows as $row) {
                $seenList = is_array($row->seen_by_json) ? $row->seen_by_json : [];
                $already = false;
                foreach ($seenList as $entry) {
                    if (is_array($entry) && (int) ($entry['driver_id'] ?? 0) === $driverId) {
                        $already = true;
                        break;
                    }
                }
                if (!$already) {
                    $seenList[] = [
                        'driver_id'   => $driverId,
                        'driver_name' => $driverName,
                        'seen_at'     => $seenIso,
                    ];
                }
                if ((int) $row->driver_id === $driverId && !$row->seen_at) {
                    $row->seen_at = now();
                }
                $row->seen_by_json = $seenList;
                $row->save();
                $updated = true;
            }
        }

        // Sync seen_by_drivers inside ScheduledTripOrder->documents JSON so Customer & Admin see read-receipts
        $ordersToCheck = collect();
        if ($orderId !== null && $orderId > 0) {
            $ord = ScheduledTripOrder::find($orderId);
            if ($ord) {
                $ordersToCheck->push($ord);
            }
        } else {
            $invOrderIds = ScheduledTripDriverInvitation::where('driver_id', $driverId)
                ->whereIn('status', ['accepted', 'completed'])
                ->whereNotNull('scheduled_trip_order_id')
                ->pluck('scheduled_trip_order_id')
                ->all();
            $ordersToCheck = ScheduledTripOrder::whereNotNull('documents')
                ->where(function ($q) use ($driverId, $invOrderIds) {
                    $q->where('driver_id', $driverId);
                    if (!empty($invOrderIds)) {
                        $q->orWhereIn('id', $invOrderIds);
                    }
                })
                ->take(80)
                ->get();
        }

        foreach ($ordersToCheck as $ord) {
            $rawDocs = $ord->documents;
            if (is_string($rawDocs)) {
                $decoded = json_decode($rawDocs, true);
                $rawDocs = is_array($decoded) ? $decoded : [];
            }
            if (!is_array($rawDocs) || empty($rawDocs)) {
                continue;
            }

            $orderChanged = false;
            foreach ($rawDocs as $idx => $d) {
                if (!is_array($d)) {
                    continue;
                }
                $norm = self::normalizeOrderDocumentEntry($d, $ord, $idx);
                if ($docId !== 'all' && $norm['doc_id'] !== $docId) {
                    continue;
                }

                $seenArr = isset($d['seen_by_drivers']) && is_array($d['seen_by_drivers'])
                    ? $d['seen_by_drivers']
                    : [];
                $already = false;
                foreach ($seenArr as $s) {
                    if (is_array($s) && (int) ($s['driver_id'] ?? 0) === $driverId) {
                        $already = true;
                        break;
                    }
                }
                if (!$already) {
                    $seenArr[] = [
                        'driver_id'   => $driverId,
                        'driver_name' => $driverName,
                        'seen_at'     => $seenIso,
                    ];
                    $rawDocs[$idx]['doc_id'] = $norm['doc_id'];
                    $rawDocs[$idx]['seen_by_drivers'] = $seenArr;
                    $orderChanged = true;
                    $updated = true;
                }
            }

            if ($orderChanged) {
                $ord->documents = $rawDocs;
                $ord->save();
            }
        }

        // Also mark matching bell notifications as read so badge stays in sync
        try {
            if ($docId === 'all') {
                DB::table('notifications')
                    ->where('notifiable_id', $driverId)
                    ->where('type', 'App\\Notifications\\DriverDocumentNotification')
                    ->whereNull('read_at')
                    ->update(['read_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('notifications')
                    ->where('notifiable_id', $driverId)
                    ->where('type', 'App\\Notifications\\DriverDocumentNotification')
                    ->whereNull('read_at')
                    ->where('data', 'like', '%' . $docId . '%')
                    ->update(['read_at' => now(), 'updated_at' => now()]);
            }
        } catch (\Throwable $ignore) {
        }

        return $updated;
    }

    /**
     * Mark document(s) as viewed ONLY for the Transport Company's own account without altering
     * `$order->documents[*]['seen_by_drivers']` or any company driver's read receipt.
     */
    private static function markSeenByTransportCompanyOnly(
        int $companyUserId,
        string $docId,
        ?int $orderId = null
    ): bool {
        $updated = false;
        $now = now();

        if (self::ensureTable()) {
            $summaryDocs = self::listForTransportCompany($companyUserId)['documents'] ?? [];
            foreach ($summaryDocs as $item) {
                $itemDocId = (string) ($item['doc_id'] ?? '');
                if ($itemDocId === '') {
                    continue;
                }
                if ($docId !== 'all' && $itemDocId !== $docId) {
                    continue;
                }
                if ($orderId !== null && $orderId > 0 && (int) ($item['order_id'] ?? 0) !== $orderId && $docId === 'all') {
                    continue;
                }

                $existing = DriverSharedDocument::where('driver_id', $companyUserId)
                    ->where('doc_uid', $itemDocId)
                    ->first();

                if ($existing) {
                    if (!$existing->seen_at) {
                        $existing->seen_at = $now;
                        $existing->save();
                        $updated = true;
                    }
                } else {
                    // Create company-only seen record for retroactively discovered trip documents
                    DriverSharedDocument::create([
                        'doc_uid'                 => $itemDocId,
                        'driver_id'               => $companyUserId,
                        'scheduled_trip_order_id' => !empty($item['order_id']) ? (int) $item['order_id'] : $orderId,
                        'scheduled_trip_id'       => !empty($item['trip_id']) ? (int) $item['trip_id'] : null,
                        'sender_role'             => $item['sender_role'] ?? 'customer',
                        'sender_name'             => $item['sender_name'] ?? null,
                        'title'                   => $item['title'] ?? 'Document',
                        'note'                    => $item['note'] ?? null,
                        'file_name'               => $item['file_name'] ?? '',
                        'original_name'           => $item['original_name'] ?? ($item['file_name'] ?? ''),
                        'file_path'               => $item['file_path'] ?? '',
                        'file_size'               => $item['file_size'] ?? '',
                        'file_type'               => $item['file_type'] ?? 'pdf',
                        'is_required'             => !empty($item['is_required']),
                        'is_company_copy'         => true,
                        'assigned_driver_id'      => !empty($item['assigned_driver_id']) ? (int) $item['assigned_driver_id'] : null,
                        'assigned_driver_name'    => $item['assigned_driver_name'] ?? null,
                        'assigned_driver_code'    => $item['assigned_driver_code'] ?? null,
                        'seen_at'                 => $now,
                    ]);
                    $updated = true;
                }
            }
        }

        try {
            if ($docId === 'all') {
                DB::table('notifications')
                    ->where('notifiable_id', $companyUserId)
                    ->where('type', 'App\\Notifications\\DriverDocumentNotification')
                    ->whereNull('read_at')
                    ->update(['read_at' => $now, 'updated_at' => $now]);
            } else {
                DB::table('notifications')
                    ->where('notifiable_id', $companyUserId)
                    ->where('type', 'App\\Notifications\\DriverDocumentNotification')
                    ->whereNull('read_at')
                    ->where('data', 'like', '%' . $docId . '%')
                    ->update(['read_at' => $now, 'updated_at' => $now]);
            }
        } catch (\Throwable $ignore) {
        }

        return $updated;
    }

    private static function resolveOrderRouteLabels(?ScheduledTripOrder $order): array
    {
        if (!$order) {
            return ['en' => '', 'ar' => '', 'ur' => ''];
        }

        $trip = $order->scheduledTrip;
        $route = $trip ? $trip->route : null;

        $origCity = ($route && $route->originCity) ? $route->originCity : $order->pickupCity;
        $destCity = ($route && $route->destinationCity) ? $route->destinationCity : $order->dropoffCity;

        $fromEn = $origCity ? ($origCity->name_en ?: $origCity->name_ar ?: '') : '';
        $fromAr = $origCity ? ($origCity->name_ar ?: $origCity->name_en ?: '') : '';
        $fromUr = $origCity ? ($origCity->name_ur ?: $fromAr ?: $fromEn) : '';

        $toEn = $destCity ? ($destCity->name_en ?: $destCity->name_ar ?: '') : '';
        $toAr = $destCity ? ($destCity->name_ar ?: $destCity->name_en ?: '') : '';
        $toUr = $destCity ? ($destCity->name_ur ?: $toAr ?: $toEn) : '';

        return [
            'en'      => ($fromEn !== '' && $toEn !== '') ? "{$fromEn} → {$toEn}" : '',
            'ar'      => ($fromAr !== '' && $toAr !== '') ? "{$fromAr} ← {$toAr}" : '', // Note: will also send from/to cities explicitly
            'ur'      => ($fromUr !== '' && $toUr !== '') ? "{$fromUr} ← {$toUr}" : '',
            'from_en' => $fromEn,
            'from_ar' => $fromAr,
            'from_ur' => $fromUr,
            'to_en'   => $toEn,
            'to_ar'   => $toAr,
            'to_ur'   => $toUr,
        ];
    }

    private static function enrichWithOrderContext(array $doc, ?ScheduledTripOrder $order): array
    {
        $route = self::resolveOrderRouteLabels($order);
        $customerName = $doc['sender_name'] ?? null;
        if (empty($customerName) && ($doc['sender_role'] ?? 'customer') === 'customer' && $order && $order->customer) {
            $cust = $order->customer;
            if ($cust->companyProfile && !empty($cust->companyProfile->company_name)) {
                $customerName = trim((string) $cust->companyProfile->company_name);
            } else {
                $customerName = trim(($cust->fname ?? '') . ' ' . ($cust->lname ?? ''));
            }
        }
        if (empty($customerName)) {
            $customerName = ($doc['sender_role'] ?? 'customer') === 'admin'
                ? 'Salasil Administration'
                : 'Customer';
        }

        // resolve active invitation ID if driver opens trip directly
        return array_merge($doc, [
            'order_id'       => $order ? (int) $order->id : null,
            'order_number'   => $order ? ($order->order_number ?: ('STO-' . $order->id)) : null,
            'trip_id'        => $order && $order->scheduled_trip_id ? (int) $order->scheduled_trip_id : null,
            'order_status'   => $order ? (string) $order->status : null,
            'sender_name'    => $customerName,
            'from_city_en'   => $route['from_en'] ?? '',
            'from_city_ar'   => $route['from_ar'] ?? '',
            'from_city_ur'   => $route['from_ur'] ?? '',
            'to_city_en'     => $route['to_en'] ?? '',
            'to_city_ar'     => $route['to_ar'] ?? '',
            'to_city_ur'     => $route['to_ur'] ?? '',
        ]);
    }
}
