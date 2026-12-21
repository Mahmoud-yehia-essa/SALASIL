<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Server-side trilingual (EN / AR / UR) translator with permanent Cache storage
 * for free-text trip instructions, cargo descriptions, document titles, decline
 * reasons, and POD notes — while preserving original user text and never
 * altering names, phone numbers, or reference codes.
 */
class TripTranslationHelper
{
    /**
     * Curated human-verified logistics phrases & quick chips [en, ar, ur].
     */
    private const PHRASEBOOK = [
        ['Fragile - Do not stack', 'قابل للكسر - يمنع التكديس', 'نازک سامان - اوپر نہ رکھیں'],
        ['Keep dry & covered', 'تُحفظ جافة ومغطاة', 'خشک اور ڈھانپ کر رکھیں'],
        ['Palletized cargo', 'بضاعة محمّلة على طبالي', 'پیلیٹ پر لوڈ شدہ سامان'],
        ['Securing straps required', 'يلزم تثبيت بأحزمة ربط', 'باندھنے والی پٹیاں ضروری ہیں'],
        ['Forklift available on site', 'يتوفر فوركلفت في موقع التحميل', 'لوڈنگ مقام پر فورک لفٹ موجود ہے'],
        ['Call 30 min before arrival', 'الاتصال قبل الوصول بـ 30 دقيقة', 'پہنچنے سے 30 منٹ پہلے کال کریں'],
        ['Gate entry permit required', 'يتطلب تصريح دخول البوابة', 'گیٹ انٹری پرمٹ درکار ہے'],
        ['Driver assists with loading', 'السائق يساعد في التحميل', 'ڈرائیور لوڈنگ میں مدد کرے'],
        ['Call receiver before arrival', 'الاتصال بالمستلم قبل الوصول', 'پہنچنے سے پہلے وصول کنندہ کو کال کریں'],
        ['Forklift available for unloading', 'يتوفر فوركلفت للتنزيل', 'ان لوڈنگ کے لیے فورک لفٹ موجود ہے'],
        ['Enter via warehouse gate', 'الدخول من بوابة المستودع', 'گودام کے گیٹ سے داخل ہوں'],
        ['Verify & stamp delivery note', 'توقيع وختم سند التسليم', 'ڈیلیوری نوٹ پر دستخط اور مہر'],
        ['Delivered in full & good condition', 'تم التسليم بالكامل وبحالة سليمة', 'مکمل اور درست حالت میں ڈیلیور کیا گیا'],
        ['Handed directly to authorized receiver', 'تم التسليم للمستلم المفوّض شخصياً', 'براہ راست مجاز وصول کنندہ کے حوالے کیا گیا'],
        ['Unloaded at warehouse dock', 'تم التنزيل في رصيف المستودع', 'گودام کے ڈاک پر اتارا گیا'],
        ['Schedule conflict', 'الموعد غير مناسب', 'وقت مناسب نہیں'],
        ['Truck unavailable', 'الشاحنة غير متاحة حالياً', 'ٹرک دستیاب نہیں'],
        ['Location too far', 'موقع التحميل بعيد', 'مقام بہت دور ہے'],
        ['Price not suitable', 'السعر غير مناسب', 'قیمت مناسب نہیں'],
        ['Quick loading', 'تحميل سريع', 'فوری لوڈنگ'],
        ['Driver assists', 'مساعدة السائق', 'ڈرائیور کی مدد'],
        ['Scheduled cargo order', 'طلب شحنة مجدول', 'شیڈولڈ کارگو آرڈر'],
        ['Scheduled trip', 'رحلة مجدولة', 'شیڈولڈ ٹرپ'],
        ['Commercial Invoice', 'الفاتورة التجارية', 'کمرشل انوائس'],
        ['Packing List', 'قائمة التعبئة', 'پیکنگ لسٹ'],
        ['Certificate of Origin', 'شهادة المنشأ', 'سرٹیفکیٹ آف اوریجن'],
        ['Customs Declaration', 'البيان الجمركي', 'کسٹمز بیان'],
        ['Bill of Lading', 'بوليصة الشحن', 'بل آف لیڈنگ'],
        ['Import / Export Permit', 'تصريح استيراد / تصدير', 'درآمد / برآمد اجازت نامہ'],
        ['Import Permit', 'تصريح استيراد', 'درآمدی اجازت نامہ'],
        ['Export Permit', 'تصريح تصدير', 'برآمدی اجازت نامہ'],
        ['Delivery Note', 'سند التسليم', 'ڈیلیوری نوٹ'],
        ['Insurance Certificate', 'شهادة التأمين', 'انشورنس سرٹیفکیٹ'],
        ['MSDS / Safety Data Sheet', 'نشرة بيانات السلامة (MSDS)', 'سیفٹی ڈیٹا شیٹ (MSDS)'],
        ['Gate Entry Permit', 'تصريح دخول البوابة', 'گیٹ انٹری پرمٹ'],
        ['Weighbridge Ticket', 'تذكرة الميزان', 'کانٹے کی پرچی'],
        ['Cargo Manifest', 'مانيفست الحمولة', 'کارگو مینیفیسٹ'],
        ['Administrative Circular', 'تعميم إداري', 'انتظامی سرکلر'],
        ['Administrative Document', 'مستند إداري', 'انتظامی دستاویز'],
        ['Customs Clearance Permit', 'تصريح تخليص جمركي', 'کسٹمز کلیئرنس پرمٹ'],
        ['Border Transit Permit', 'تصريح عبور حدودي', 'بارڈر ٹرانزٹ پرمٹ'],
        ['Warehouse Entry Pass', 'تصريح دخول المستودع', 'گودام میں داخلے کا پاس'],
        ['Updated Delivery Instructions', 'تعليمات تسليم محدّثة', 'تازہ ترین ڈیلیوری ہدایات'],
        ['Cargo Photo / Attachment', 'صورة / مرفق الشحنة', 'کارگو کی تصویر / منسلکہ'],
        ['Please show this at the gate', 'يرجى إبراز هذا المستند عند البوابة', 'براہ کرم یہ دستاویز گیٹ پر دکھائیں'],
        ['Required for customs inspection', 'مطلوب للفحص الجمركي', 'کسٹمز معائنے کے لیے ضروری ہے'],
        ['Hand over upon delivery', 'يُسلّم عند الوصول للمستلم', 'ڈیلیوری کے وقت حوالے کریں'],
        ['Document', 'مستند', 'دستاویز'],
    ];

    /**
     * Returns ['en' => string, 'ar' => string, 'ur' => string] for a free-text field.
     */
    public static function trilingual(?string $raw): array
    {
        $clean = trim((string) ($raw ?? ''));
        if ($clean === '') {
            return ['en' => '', 'ar' => '', 'ur' => ''];
        }

        // 1. System-generated shipment title pattern e.g. "Scheduled Cargo #14"
        if (preg_match('/^(?:scheduled\s+cargo|cargo\s+for\s+scheduled\s+trip|شحنة\s+مجدولة|شیڈولڈ\s+کارگو)\s*#?\s*([A-Za-z0-9\-]+)$/iu', $clean, $m)) {
            $code = $m[1];
            return [
                'en' => "Scheduled Cargo #{$code}",
                'ar' => "شحنة مجدولة #{$code}",
                'ur' => "شیڈولڈ کارگو #{$code}",
            ];
        }

        // 2. Direct or multi-segment phrasebook lookup (0ms, no external call)
        $fromBook = self::tryPhrasebook($clean);
        if ($fromBook !== null) {
            return $fromBook;
        }

        // 3. Pure codes / digits -> keep identical across languages
        $sourceLang = self::detectScriptLang($clean);
        if ($sourceLang === 'neutral') {
            return ['en' => $clean, 'ar' => $clean, 'ur' => $clean];
        }

        // 4. Permanently cached translation bundle
        $cacheKey = 'salasil_tr_bundle_v1_' . md5($clean);
        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && isset($cached['en'], $cached['ar'], $cached['ur'])) {
                return $cached;
            }
        } catch (\Throwable $e) {
            // Fall through safely if cache store is unavailable
        }

        $bundle = [
            'en' => $sourceLang === 'en' ? $clean : self::translateRemote($clean, 'en'),
            'ar' => $sourceLang === 'ar' ? $clean : self::translateRemote($clean, 'ar'),
            'ur' => $sourceLang === 'ur' ? $clean : self::translateRemote($clean, 'ur'),
        ];

        // Only cache permanently if remote translation succeeded for cross-languages
        $allResolved = ($sourceLang === 'en' || $bundle['en'] !== $clean)
            && ($sourceLang === 'ar' || $bundle['ar'] !== $clean);
        try {
            if ($allResolved) {
                Cache::forever($cacheKey, $bundle);
            } else {
                Cache::put($cacheKey, $bundle, now()->addMinutes(15));
            }
        } catch (\Throwable $e) {
            // Ignore cache write errors safely
        }

        return $bundle;
    }

    private static function normalize(string $s): string
    {
        $out = mb_strtolower(trim($s), 'UTF-8');
        $out = str_replace(['أ', 'إ', 'آ'], 'ا', $out);
        $out = preg_replace('/\s+/u', ' ', $out) ?? $out;
        return $out;
    }

    private static function tryPhrasebook(string $text): ?array
    {
        $single = self::matchSinglePhrase($text);
        if ($single !== null) {
            return $single;
        }

        if (!str_contains($text, '·') && !str_contains($text, '•') && !str_contains($text, "\n")) {
            return null;
        }

        $parts = preg_split('/\s*(?:·|•|\r?\n)\s*/u', $text) ?: [];
        $parts = array_values(array_filter(array_map('trim', $parts), fn($p) => $p !== ''));
        if (count($parts) <= 1) {
            return null;
        }

        $enParts = [];
        $arParts = [];
        $urParts = [];
        foreach ($parts as $seg) {
            $m = self::matchSinglePhrase($seg);
            if ($m === null) {
                return null;
            }
            $enParts[] = $m['en'];
            $arParts[] = $m['ar'];
            $urParts[] = $m['ur'];
        }

        return [
            'en' => implode(' · ', $enParts),
            'ar' => implode(' · ', $arParts),
            'ur' => implode(' · ', $urParts),
        ];
    }

    private static function matchSinglePhrase(string $segment): ?array
    {
        $norm = self::normalize($segment);
        if ($norm === '') {
            return null;
        }
        foreach (self::PHRASEBOOK as $row) {
            if (
                $norm === self::normalize($row[0]) ||
                $norm === self::normalize($row[1]) ||
                $norm === self::normalize($row[2])
            ) {
                return ['en' => $row[0], 'ar' => $row[1], 'ur' => $row[2]];
            }
        }
        return null;
    }

    public static function detectScriptLang(string $text): string
    {
        $stripped = preg_replace('/#[A-Za-z0-9\-]+|\b(?:STO|TRP|SL|CLI|DR)-[A-Za-z0-9\-]+\b/iu', ' ', $text) ?? $text;
        $lettersOnly = preg_replace('/[0-9\s\p{P}\p{S}]/u', '', $stripped) ?? '';
        if ($lettersOnly === '') {
            return 'neutral';
        }

        if (preg_match('/[\x{0679}\x{0688}\x{0691}\x{06BA}\x{06D2}\x{06C1}\x{06BE}\x{067E}\x{0686}\x{0698}\x{06AF}]/u', $text)) {
            return 'ur';
        }
        if (preg_match('/[\x{06A9}\x{06CC}]/u', $text) && !preg_match('/[\x{0643}\x{064A}\x{0629}\x{0649}]/u', $text)) {
            return 'ur';
        }
        if (preg_match('/[\x{0600}-\x{06FF}]/u', $lettersOnly)) {
            return 'ar';
        }
        if (preg_match('/[A-Za-z]/', $lettersOnly)) {
            return 'en';
        }
        return 'neutral';
    }

    private static function translateRemote(string $text, string $targetLang): string
    {
        try {
            $response = Http::timeout(2.5)
                ->acceptJson()
                ->get('https://translate.googleapis.com/translate_a/single', [
                    'client' => 'gtx',
                    'sl'     => 'auto',
                    'tl'     => $targetLang,
                    'dt'     => 't',
                    'q'      => $text,
                ]);

            if ($response->successful()) {
                $payload = $response->json();
                if (is_array($payload) && isset($payload[0]) && is_array($payload[0])) {
                    $out = '';
                    foreach ($payload[0] as $part) {
                        if (is_array($part) && isset($part[0])) {
                            $out .= (string) $part[0];
                        }
                    }
                    $trimmed = trim($out);
                    if ($trimmed !== '') {
                        return $trimmed;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Gracefully return original text on timeout/network restriction
        }
        return $text;
    }
}
