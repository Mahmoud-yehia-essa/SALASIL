<?php

namespace App\Services;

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
            if (Schema::hasTable('driver_shared_documents')) {
                return true;
            }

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
                $table->timestamp('seen_at')->nullable();
                $table->json('seen_by_json')->nullable();
                $table->timestamps();
            });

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

        $out = [];
        foreach (array_values($rawDocs) as $idx => $doc) {
            if (!is_array($doc)) {
                continue;
            }
            $normalized = self::normalizeOrderDocumentEntry($doc, $order, $idx, $viewerDriverId);

            // If filtering for a specific driver, skip documents explicitly targeted ONLY to another truck/driver
            if (
                $viewerDriverId !== null
                && $viewerDriverId > 0
                && !empty($normalized['target_driver_id'])
                && (int) $normalized['target_driver_id'] !== $viewerDriverId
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
                return;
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

            DB::table('notifications')->insert([
                'id'              => (string) Str::uuid(),
                'type'            => 'App\\Notifications\\DriverDocumentNotification',
                'notifiable_type' => 'App\\Models\\User',
                'notifiable_id'   => $driverId,
                'data'            => json_encode([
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
                ], JSON_UNESCAPED_UNICODE),
                'read_at'         => null,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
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

            DB::table('notifications')->insert([
                'id'              => (string) Str::uuid(),
                'type'            => 'App\\Notifications\\DriverDocumentNotification',
                'notifiable_type' => 'App\\Models\\User',
                'notifiable_id'   => $driverId,
                'data'            => json_encode([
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
                ], JSON_UNESCAPED_UNICODE),
                'read_at'         => null,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
        } catch (\Throwable $e) {
            // Fail gracefully without breaking API upload response
        }
    }

    /**
     * Aggregate all shared documents (from Customer orders + from Administration) for a driver.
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

        $documents = array_values($itemsByDocId);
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
     * Mark a shared document (or all unread documents if $docId === 'all') as seen by a driver,
     * persisting read-receipts back to both driver_shared_documents and $order->documents.
     */
    public static function markSeenByDriver(int $driverId, string $docId, ?int $orderId = null): bool
    {
        if ($driverId <= 0 || trim($docId) === '') {
            return false;
        }

        $driver = User::find($driverId);
        $driverName = $driver
            ? (trim(($driver->fname ?? '') . ' ' . ($driver->lname ?? '')) ?: ('Driver #' . $driverId))
            : ('Driver #' . $driverId);
        $seenIso = now()->toIso8601String();
        $updated = false;

        if (self::ensureTable()) {
            $rowQuery = DriverSharedDocument::where(function ($q) use ($driverId) {
                $q->where('driver_id', $driverId)->orWhereNull('driver_id');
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
