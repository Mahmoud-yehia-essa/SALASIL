<?php

namespace App\Services;

use App\Models\City;
use App\Models\Country;
use Illuminate\Support\Facades\Cache;

/**
 * Produces Arabic versions of the system-generated customer/driver notification
 * texts (which are authored in English) so the mobile apps can display them in
 * the active language. Free-text parts (names, notes, subjects) are kept as-is.
 */
class NotificationTranslator
{
    private const STATUS_MAP = [
        'new' => 'جديد',
        'pending' => 'قيد الانتظار',
        'confirmed' => 'مؤكد',
        'accepted' => 'مقبول',
        'assigned' => 'تم تعيين سائق',
        'boarding' => 'قيد التجهيز',
        'arrived pickup' => 'وصل لموقع التحميل',
        'arrived pick-up' => 'وصل لموقع التحميل',
        'loaded' => 'تم التحميل',
        'in transit' => 'قيد التوصيل',
        'arrived dropoff' => 'وصل لموقع التسليم',
        'arrived drop-off' => 'وصل لموقع التسليم',
        'delivered' => 'تم التسليم',
        'completed' => 'مكتمل',
        'cancelled' => 'ملغي',
        'canceled' => 'ملغي',
        'rejected' => 'مرفوض',
    ];

    private const STATUS_MAP_UR = [
        'new' => 'نیا',
        'pending' => 'زیر التواء',
        'confirmed' => 'تصدیق شدہ',
        'accepted' => 'قبول شدہ',
        'assigned' => 'ڈرائیور مقرر',
        'boarding' => 'تیاری جاری',
        'arrived pickup' => 'پک اپ پر پہنچ گیا',
        'arrived pick-up' => 'پک اپ پر پہنچ گیا',
        'loaded' => 'لوڈ ہو گیا',
        'in transit' => 'راستے میں',
        'arrived dropoff' => 'ڈراپ آف پر پہنچ گیا',
        'arrived drop-off' => 'ڈراپ آف پر پہنچ گیا',
        'delivered' => 'ڈیلیور ہو گیا',
        'completed' => 'مکمل',
        'cancelled' => 'منسوخ',
        'canceled' => 'منسوخ',
        'rejected' => 'مسترد',
    ];

    /** Returns [titleAr, bodyAr] (each falls back to the English text if no rule matches). */
    public static function translate(?string $title, ?string $body): array
    {
        return [
            self::localize(self::translateTitle((string) $title)),
            self::localize(self::translateBody((string) $body)),
        ];
    }

    /** Returns [titleUr, bodyUr] (each falls back to the English text if no rule matches). */
    public static function translateUrdu(?string $title, ?string $body): array
    {
        return [
            self::localizeUrdu(self::translateTitleUr((string) $title)),
            self::localizeUrdu(self::translateBodyUr((string) $body)),
        ];
    }

    private static function statusUr(string $s): string
    {
        $key = strtolower(trim($s));
        return self::STATUS_MAP_UR[$key] ?? $s;
    }

    private static function status(string $s): string
    {
        $key = strtolower(trim($s));
        return self::STATUS_MAP[$key] ?? $s;
    }

    private static function translateTitle(string $t): string
    {
        $rules = [
            '/^Welcome to Salasil Logistics$/u' => 'مرحباً بك في سلاسل للخدمات اللوجستية',
            '/^Scheduled Trip Order Placed #(.+)$/u' => 'تم تقديم طلب رحلة مجدولة #$1',
            '/^Invoice Generated #(.+)$/u' => 'تم إصدار فاتورة #$1',
            '/^Order Status Updated #(.+)$/u' => 'تم تحديث حالة الطلب #$1',
            '/^Support Ticket Submitted #(.+)$/u' => 'تم إرسال تذكرة الدعم #$1',
            '/^Support Ticket Replied #(.+)$/u' => 'تم الرد على تذكرة الدعم #$1',
            '/^Account Verified$/u' => 'تم توثيق الحساب',
            '/^Wallet Credited$/u' => 'تم إضافة رصيد للمحفظة',
            '/^Wallet Balance Credited$/u' => 'تم إضافة رصيد للمحفظة',
            '/^Wallet Deduction$/u' => 'تم خصم من المحفظة',
            '/^Company Documents Upload Requested$/u' => 'مطلوب رفع مستندات الشركة',
            '/^Additional Document Requested$/u' => 'مطلوب مستند إضافي',
            '/^Payment Received · \+(.+) KWD$/u' => 'تم استلام دفعة · +$1 د.ك',
            '/^Truck (\d+) of (\d+) Assigned · #(.+)$/u' => 'تم تعيين الشاحنة $1 من $2 · #$3',
            '/^Full Fleet Confirmed \((\d+)\/(\d+)\) · #(.+)$/u' => 'تم تأكيد الأسطول بالكامل ($1/$2) · #$3',
            '/^Trip Accepted by Driver · #(.+)$/u' => 'قبل السائق الرحلة · #$1',
            '/^Driver Arrived at Pick-Up · #(.+)$/u' => 'وصل السائق إلى موقع التحميل · #$1',
            '/^Loading Confirmed · #(.+)$/u' => 'تم تأكيد التحميل · #$1',
            '/^Shipment In Transit · #(.+)$/u' => 'الشحنة قيد التوصيل · #$1',
            '/^Driver Arrived at Drop-Off · #(.+)$/u' => 'وصل السائق إلى موقع التسليم · #$1',
            '/^Delivery Completed & Signed · #(.+)$/u' => 'تم التسليم والتوقيع · #$1',
            '/^New Trip Request Available$/u' => 'طلب رحلة جديد متاح',
            '/^New Shipment Request Available$/u' => 'طلب شحنة جديد متاح',
        ];
        foreach ($rules as $pattern => $repl) {
            if (preg_match($pattern, $t)) {
                return preg_replace($pattern, $repl, $t);
            }
        }
        if (preg_match('/^Trip Update: (.+) · #(.+)$/u', $t, $m)) {
            return 'تحديث الرحلة: ' . self::status($m[1]) . ' · #' . $m[2];
        }
        return $t;
    }

    private static function translateBody(string $b): string
    {
        if (preg_match('/^Welcome (.+?)! Your account has been registered successfully\. Start booking scheduled trips and tracking shipments with ease\.$/us', $b, $m)) {
            return "مرحباً {$m[1]}! تم تسجيل حسابك بنجاح. ابدأ بحجز الرحلات المجدولة وتتبع شحناتك بكل سهولة.";
        }
        if (preg_match('/^Your order #(\S+) has been booked successfully for trip "(.*)"\. Status: (.+)$/us', $b, $m)) {
            $tripName = trim($m[2]) === 'Scheduled Trip' ? 'رحلة مجدولة' : $m[2];
            return "تم حجز طلبك #{$m[1]} بنجاح للرحلة \"{$tripName}\". الحالة: " . self::status($m[3]);
        }
        if (preg_match('/^A new invoice has been generated for your order #(\S+) with total amount ([\d,\.]+) KWD \((.+)\)\.$/us', $b, $m)) {
            $pay = $m[3] === 'Paid via Credit' ? 'مدفوعة من الرصيد' : ($m[3] === 'Unpaid' ? 'غير مدفوعة' : $m[3]);
            return "تم إصدار فاتورة جديدة لطلبك #{$m[1]} بمبلغ إجمالي {$m[2]} د.ك ({$pay}).";
        }
        if (preg_match('/^Your order #(\S+) status has been updated to: (.+)\.$/us', $b, $m)) {
            return "تم تحديث حالة طلبك #{$m[1]} إلى: " . self::status($m[2]) . '.';
        }
        if (preg_match('/^Your ticket regarding "(.*)" has been received\. Our support team will assist you shortly\.$/us', $b, $m)) {
            return "تم استلام تذكرتك بخصوص \"{$m[1]}\". سيقوم فريق الدعم بمساعدتك قريباً.";
        }
        if (preg_match('/^Support replied: "(.*)"$/us', $b, $m)) {
            return "رد الدعم: \"{$m[1]}\"";
        }
        if ($b === 'Congratulations! Your profile has been officially verified by Salasil Logistics.') {
            return 'تهانينا! تم توثيق ملفك الشخصي رسمياً من قبل سلاسل للخدمات اللوجستية.';
        }
        if (preg_match('/^An amount of ([\d,\.]+) KWD has been added to your (?:credit )?balance by Salasil administration\.$/u', $b, $m)) {
            return "تمت إضافة مبلغ {$m[1]} د.ك إلى رصيدك بواسطة إدارة سلاسل.";
        }
        if (preg_match('/^Administration requests you to upload required documents: (.+)\. Please upload them in your Company Documents section to complete account verification\.$/us', $b, $m)) {
            return "تطلب الإدارة منك رفع المستندات المطلوبة: {$m[1]}. يرجى رفعها من قسم مستندات الشركة لإكمال توثيق الحساب.";
        }
        if (preg_match("/^Administration requests you to upload an additional document: '(.+)'\. Please upload it in your Company Documents section to complete account verification\.$/us", $b, $m)) {
            return "تطلب الإدارة منك رفع مستند إضافي: '{$m[1]}'. يرجى رفعه من قسم مستندات الشركة لإكمال توثيق الحساب.";
        }
        if (preg_match('/^You received ([\d,\.]+) KWD from (.+?)(?: · Note: (.*?))?(?:\. Updated wallet balance: ([\d,\.]+) KWD)?\.$/us', $b, $m)) {
            $out = "استلمت {$m[1]} د.ك من {$m[2]}";
            if (!empty($m[3])) {
                $out .= " · ملاحظة: {$m[3]}";
            }
            $out .= !empty($m[4]) ? ". رصيد المحفظة الحالي: {$m[4]} د.ك." : '.';
            return $out;
        }
        if (preg_match('/^(.*) — Amount: ([\d,\.]+) KWD \(Balance: ([\d,\.]+) KWD\)$/us', $b, $m)) {
            return "{$m[1]} — المبلغ: {$m[2]} د.ك (الرصيد: {$m[3]} د.ك)";
        }

        // Driver-trip stage notifications sent to customers
        $rules = [
            '/^(.+?) accepted truck (\d+) of (\d+) for (.+)\. Waiting for (\d+) remaining truck\(s\) to confirm\.$/us'
                => '$1 قبل الشاحنة $2 من $3 على مسار $4. بانتظار تأكيد $5 شاحنة متبقية.',
            '/^(.+?) confirmed the final truck for (.+)\. All (\d+) trucks are assigned and ready for departure\.$/us'
                => 'أكّد $1 الشاحنة الأخيرة على مسار $2. تم تعيين جميع الشاحنات ($3) وهي جاهزة للانطلاق.',
            '/^(.+?) accepted your shipment on (.+) and is heading to pick-up \((.+)\)\.$/us'
                => 'قبل $1 شحنتك على مسار $2 وهو متجه إلى موقع التحميل ($3).',
            '/^(.+?) arrived at the pick-up location(.*?) on (.+) to begin loading\.$/us'
                => 'وصل $1 إلى موقع التحميل$2 على مسار $3 لبدء التحميل.',
            '/^(.+?) confirmed cargo loading on (.+)\. Your shipment is secured and ready to depart\.$/us'
                => 'أكّد $1 تحميل الشحنة على مسار $2. شحنتك مؤمّنة وجاهزة للانطلاق.',
            '/^(.+?) is now on the road to (.+?) \((.+)\)\. Tap to track live progress\.$/us'
                => '$1 الآن في الطريق إلى $2 ($3). اضغط لتتبع التقدم مباشرة.',
            '/^(.+?) reached the drop-off destination(.*?) on (.+) for delivery handover\.$/us'
                => 'وصل $1 إلى وجهة التسليم$2 على مسار $3 لتسليم الشحنة.',
            '/^(.+?) successfully completed delivery on (.+?)\.(.*?) Tap to view trip summary\.$/us'
                => 'أتمّ $1 التسليم بنجاح على مسار $2.$3 اضغط لعرض ملخص الرحلة.',
            '/^(.+?) completed delivery for shipment #(\S+)\. Proof of Delivery has been recorded\.$/us'
                => 'أتمّ $1 تسليم الشحنة #$2. تم تسجيل إثبات التسليم.',
            '/^New trip request #(\S+) from (.+?) to (.+?) \(Offered: ([\d,\.]+) KWD\)\. Tap to view and accept\.$/us'
                => 'طلب رحلة جديد #$1 من $2 إلى $3 (الأجر المعروض: $4 د.ك). اضغط للعرض والقبول.',
            '/^New shipment request #(\S+) from (.+?) to (.+?) \(Offered: ([\d,\.]+) KWD\)\. Tap to view and accept\.$/us'
                => 'طلب شحنة جديد #$1 من $2 إلى $3 (الأجر المعروض: $4 د.ك). اضغط للعرض والقبول.',
        ];
        foreach ($rules as $pattern => $repl) {
            if (preg_match($pattern, $b)) {
                $out = preg_replace($pattern, $repl, $b);
                return str_replace('(Fleet', '(الأسطول', $out);
            }
        }
        if (preg_match('/^(.+?) updated your shipment \((.+)\) to (.+)\.$/us', $b, $m)) {
            return "قام {$m[1]} بتحديث شحنتك ({$m[2]}) إلى " . self::status($m[3]) . '.';
        }
        return $b;
    }

    /** Replaces known English city/country names with their Arabic names. */
    private static function localize(string $text): string
    {
        $map = Cache::remember('notif_translator_geo_map', 600, function () {
            $out = [];
            try {
                foreach (City::select('name_en', 'name_ar')->get() as $c) {
                    if ($c->name_en && $c->name_ar) {
                        $out[$c->name_en] = $c->name_ar;
                    }
                }
                foreach (Country::select('name_en', 'name_ar')->get() as $c) {
                    if ($c->name_en && $c->name_ar) {
                        $out[$c->name_en] = $c->name_ar;
                    }
                }
            } catch (\Throwable $e) {
            }
            uksort($out, fn ($a, $b) => strlen($b) <=> strlen($a));
            return $out;
        });
        foreach ($map as $en => $ar) {
            if (mb_strlen($en) < 3) {
                continue;
            }
            $text = preg_replace('/(?<![\p{L}\p{N}])' . preg_quote($en, '/') . '(?![\p{L}\p{N}])/u', $ar, $text);
        }
        return $text;
    }

    /** Replaces known English city/country names with their Urdu names. */
    private static function localizeUrdu(string $text): string
    {
        $map = Cache::remember('notif_translator_geo_map_ur', 600, function () {
            $out = [];
            try {
                foreach (City::select('name_en', 'name_ur')->get() as $c) {
                    if ($c->name_en && $c->name_ur) {
                        $out[$c->name_en] = $c->name_ur;
                    }
                }
                foreach (Country::select('name_en', 'name_ur')->get() as $c) {
                    if ($c->name_en && $c->name_ur) {
                        $out[$c->name_en] = $c->name_ur;
                    }
                }
            } catch (\Throwable $e) {
            }
            uksort($out, fn ($a, $b) => strlen($b) <=> strlen($a));
            return $out;
        });
        foreach ($map as $en => $ur) {
            if (mb_strlen($en) < 3) {
                continue;
            }
            $text = preg_replace('/(?<![\p{L}\p{N}])' . preg_quote($en, '/') . '(?![\p{L}\p{N}])/u', $ur, $text);
        }
        return $text;
    }

    private static function translateTitleUr(string $t): string
    {
        $rules = [
            '/^Welcome to Salasil Logistics$/u' => 'سلاسل لاجسٹکس میں خوش آمدید',
            '/^Scheduled Trip Order Placed #(.+)$/u' => 'شیڈولڈ ٹرپ آرڈر جمع ہو گیا #$1',
            '/^Invoice Generated #(.+)$/u' => 'انوائس جاری ہو گئی #$1',
            '/^Order Status Updated #(.+)$/u' => 'آرڈر کی حیثیت اپ ڈیٹ ہو گئی #$1',
            '/^Support Ticket Submitted #(.+)$/u' => 'سپورٹ ٹکٹ جمع ہو گیا #$1',
            '/^Support Ticket Replied #(.+)$/u' => 'سپورٹ ٹکٹ کا جواب موصول ہوا #$1',
            '/^Account Verified$/u' => 'اکاؤنٹ کی تصدیق ہو گئی',
            '/^Wallet Credited$/u' => 'والٹ میں رقم شامل ہو گئی',
            '/^Wallet Balance Credited$/u' => 'والٹ بیلنس میں رقم شامل ہو گئی',
            '/^Wallet Deduction$/u' => 'والٹ سے کٹوتی',
            '/^Company Documents Upload Requested$/u' => 'کمپنی کی دستاویزات اپ لوڈ کرنا درکار ہیں',
            '/^Additional Document Requested$/u' => 'اضافی دستاویز درکار ہے',
            '/^Payment Received · \+(.+) KWD$/u' => 'ادائیگی موصول ہوئی · +$1 د.ك',
            '/^Truck (\d+) of (\d+) Assigned · #(.+)$/u' => '$2 میں سے ٹرک $1 مقرر · #$3',
            '/^Full Fleet Confirmed \((\d+)\/(\d+)\) · #(.+)$/u' => 'مکمل فلیٹ کی تصدیق ہو گئی ($1/$2) · #$3',
            '/^Trip Accepted by Driver · #(.+)$/u' => 'ڈرائیور نے ٹرپ قبول کر لیا · #$1',
            '/^Driver Arrived at Pick-Up · #(.+)$/u' => 'ڈرائیور پک اپ مقام پر پہنچ گیا · #$1',
            '/^Loading Confirmed · #(.+)$/u' => 'لوڈنگ کی تصدیق ہو گئی · #$1',
            '/^Shipment In Transit · #(.+)$/u' => 'شپمنٹ راستے میں ہے · #$1',
            '/^Driver Arrived at Drop-Off · #(.+)$/u' => 'ڈرائیور ڈراپ آف مقام پر پہنچ گیا · #$1',
            '/^Delivery Completed & Signed · #(.+)$/u' => 'ڈیلیوری مکمل اور دستخط شدہ · #$1',
            '/^New Trip Request Available$/u' => 'نیا ٹرپ ریکوئسٹ دستیاب ہے',
            '/^New Shipment Request Available$/u' => 'نیا شپمنٹ ریکوئسٹ دستیاب ہے',
        ];
        foreach ($rules as $pattern => $repl) {
            if (preg_match($pattern, $t)) {
                return preg_replace($pattern, $repl, $t);
            }
        }
        if (preg_match('/^Trip Update: (.+) · #(.+)$/u', $t, $m)) {
            return 'ٹرپ اپ ڈیٹ: ' . self::statusUr($m[1]) . ' · #' . $m[2];
        }
        return $t;
    }

    private static function translateBodyUr(string $b): string
    {
        if (preg_match('/^Welcome (.+?)! Your account has been registered successfully\. Start booking scheduled trips and tracking shipments with ease\.$/us', $b, $m)) {
            return "خوش آمدید {$m[1]}! آپ کا اکاؤنٹ کامیابی سے رجسٹر ہو گیا ہے۔ آسانی سے شیڈولڈ ٹرپس بُک کرنا اور شپمنٹس ٹریک کرنا شروع کریں۔";
        }
        if (preg_match('/^Your order #(\S+) has been booked successfully for trip "(.*)"\. Status: (.+)$/us', $b, $m)) {
            $tripName = trim($m[2]) === 'Scheduled Trip' ? 'شیڈولڈ ٹرپ' : $m[2];
            return "آپ کا آرڈر #{$m[1]} ٹرپ \"{$tripName}\" کے لیے کامیابی سے بُک ہو گیا ہے۔ حیثیت: " . self::statusUr($m[3]);
        }
        if (preg_match('/^A new invoice has been generated for your order #(\S+) with total amount ([\d,\.]+) KWD \((.+)\)\.$/us', $b, $m)) {
            $pay = $m[3] === 'Paid via Credit' ? 'کریڈٹ سے ادا شدہ' : ($m[3] === 'Unpaid' ? 'غیر ادا شدہ' : $m[3]);
            return "آپ کے آرڈر #{$m[1]} کے لیے کل رقم {$m[2]} د.ك ({$pay}) کی نئی انوائس جاری کر دی گئی ہے۔";
        }
        if (preg_match('/^Your order #(\S+) status has been updated to: (.+)\.$/us', $b, $m)) {
            return "آپ کے آرڈر #{$m[1]} کی حیثیت اپ ڈیٹ ہو کر: " . self::statusUr($m[2]) . ' ہو گئی ہے۔';
        }
        if (preg_match('/^Your ticket regarding "(.*)" has been received\. Our support team will assist you shortly\.$/us', $b, $m)) {
            return "\"{$m[1]}\" کے بارے میں آپ کا ٹکٹ موصول ہو گیا ہے۔ ہماری سپورٹ ٹیم جلد آپ کی مدد کرے گی۔";
        }
        if (preg_match('/^Support replied: "(.*)"$/us', $b, $m)) {
            return "سپورٹ کا جواب: \"{$m[1]}\"";
        }
        if ($b === 'Congratulations! Your profile has been officially verified by Salasil Logistics.') {
            return 'مبارک ہو! سلاسل لاجسٹکس کی جانب سے آپ کی پروفائل کی باضابطہ تصدیق ہو گئی ہے۔';
        }
        if (preg_match('/^An amount of ([\d,\.]+) KWD has been added to your (?:credit )?balance by Salasil administration\.$/u', $b, $m)) {
            return "سلاسل انتظامیہ کی جانب سے آپ کے بیلنس میں {$m[1]} د.ك شامل کر دیے گئے ہیں۔";
        }
        if (preg_match('/^Administration requests you to upload required documents: (.+)\. Please upload them in your Company Documents section to complete account verification\.$/us', $b, $m)) {
            return "انتظامیہ کی جانب سے مطلوبہ دستاویزات اپ لوڈ کرنے کی درخواست کی گئی ہے: {$m[1]}۔ اکاؤنٹ کی تصدیق مکمل کرنے کے لیے براہ کرم انہیں کمپنی دستاویزات سیکشن میں اپ لوڈ کریں۔";
        }
        if (preg_match("/^Administration requests you to upload an additional document: '(.+)'\. Please upload it in your Company Documents section to complete account verification\.$/us", $b, $m)) {
            return "انتظامیہ نے اضافی دستاویز اپ لوڈ کرنے کی درخواست کی ہے: '{$m[1]}'۔ براہ کرم اسے کمپنی دستاویزات سیکشن میں اپ لوڈ کریں۔";
        }
        if (preg_match('/^You received ([\d,\.]+) KWD from (.+?)(?: · Note: (.*?))?(?:\. Updated wallet balance: ([\d,\.]+) KWD)?\.$/us', $b, $m)) {
            $out = "آپ کو {$m[2]} سے {$m[1]} د.ك موصول ہوئے";
            if (!empty($m[3])) {
                $out .= " · نوٹ: {$m[3]}";
            }
            $out .= !empty($m[4]) ? "۔ موجودہ والٹ بیلنس: {$m[4]} د.ك۔" : '۔';
            return $out;
        }
        if (preg_match('/^(.*) — Amount: ([\d,\.]+) KWD \(Balance: ([\d,\.]+) KWD\)$/us', $b, $m)) {
            return "{$m[1]} — رقم: {$m[2]} د.ك (بیلنس: {$m[3]} د.ك)";
        }

        $rules = [
            '/^(.+?) accepted truck (\d+) of (\d+) for (.+)\. Waiting for (\d+) remaining truck\(s\) to confirm\.$/us'
                => '$1 نے $4 کے لیے $3 میں سے ٹرک $2 قبول کر لیا ہے۔ باقی $5 ٹرک کی تصدیق کا انتظار ہے۔',
            '/^(.+?) confirmed the final truck for (.+)\. All (\d+) trucks are assigned and ready for departure\.$/us'
                => '$1 نے $2 کے لیے آخری ٹرک کی تصدیق کر دی ہے۔ تمام $3 ٹرک مقرر ہیں اور روانگی کے لیے تیار ہیں۔',
            '/^(.+?) accepted your shipment on (.+) and is heading to pick-up \((.+)\)\.$/us'
                => '$1 نے $2 پر آپ کی شپمنٹ قبول کر لی ہے اور پک اپ ($3) کی طرف روانہ ہے۔',
            '/^(.+?) arrived at the pick-up location(.*?) on (.+) to begin loading\.$/us'
                => '$1 لوڈنگ شروع کرنے کے لیے $3 پر پک اپ مقام$2 پر پہنچ گیا ہے۔',
            '/^(.+?) confirmed cargo loading on (.+)\. Your shipment is secured and ready to depart\.$/us'
                => '$1 نے $2 پر کارگو لوڈنگ کی تصدیق کر دی ہے۔ آپ کی شپمنٹ محفوظ ہے اور روانگی کے لیے تیار ہے۔',
            '/^(.+?) is now on the road to (.+?) \((.+)\)\. Tap to track live progress\.$/us'
                => '$1 اب $2 ($3) کے راستے پر ہے۔ لائیو ٹریکنگ دیکھنے کے لیے ٹیپ کریں۔',
            '/^(.+?) reached the drop-off destination(.*?) on (.+) for delivery handover\.$/us'
                => '$1 ڈیلیوری حوالے کرنے کے لیے $3 پر ڈراپ آف مقام$2 پر پہنچ گیا ہے۔',
            '/^(.+?) successfully completed delivery on (.+?)\.(.*?) Tap to view trip summary\.$/us'
                => '$1 نے $2 پر ڈیلیوری کامیابی سے مکمل کر لی۔$3 ٹرپ کا خلاصہ دیکھنے کے لیے ٹیپ کریں۔',
            '/^(.+?) completed delivery for shipment #(\S+)\. Proof of Delivery has been recorded\.$/us'
                => '$1 نے شپمنٹ #$2 کی ڈیلیوری مکمل کر لی۔ ڈیلیوری کا ثبوت ریکارڈ کر لیا گیا ہے۔',
            '/^New trip request #(\S+) from (.+?) to (.+?) \(Offered: ([\d,\.]+) KWD\)\. Tap to view and accept\.$/us'
                => 'نیا ٹرپ ریکوئسٹ #$1، $2 سے $3 تک (پیشکش: $4 د.ك)۔ دیکھنے اور قبول کرنے کے لیے ٹیپ کریں۔',
            '/^New shipment request #(\S+) from (.+?) to (.+?) \(Offered: ([\d,\.]+) KWD\)\. Tap to view and accept\.$/us'
                => 'نیا شپمنٹ ریکوئسٹ #$1، $2 سے $3 تک (پیشکش: $4 د.ك)۔ دیکھنے اور قبول کرنے کے لیے ٹیپ کریں۔',
        ];
        foreach ($rules as $pattern => $repl) {
            if (preg_match($pattern, $b)) {
                $out = preg_replace($pattern, $repl, $b);
                return str_replace('(Fleet', '(فلیٹ', $out);
            }
        }
        if (preg_match('/^(.+?) updated your shipment \((.+)\) to (.+)\.$/us', $b, $m)) {
            return "{$m[1]} نے آپ کی شپمنٹ ({$m[2]}) کو " . self::statusUr($m[3]) . ' میں اپ ڈیٹ کر دیا ہے۔';
        }
        return $b;
    }
}
