<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AppMaintenance extends Model
{
    use HasFactory;

    protected $table = 'app_maintenances';

    protected $fillable = [
        'app_type',
        'platform',
        'is_maintenance',
        'estimated_return',
        'title_en',
        'title_ar',
        'title_ur',
        'message_en',
        'message_ar',
        'message_ur',
    ];

    protected $casts = [
        'is_maintenance' => 'boolean',
    ];

    /**
     * Ensure all 4 independent records exist:
     * (customer + ios), (customer + android), (driver + ios), (driver + android).
     */
    public static function ensureDefaults(): void
    {
        $pairs = [
            ['customer', 'ios'],
            ['customer', 'android'],
            ['driver', 'ios'],
            ['driver', 'android'],
        ];

        foreach ($pairs as [$appType, $platform]) {
            self::firstOrCreate(
                ['app_type' => $appType, 'platform' => $platform],
                [
                    'is_maintenance' => false,
                    'estimated_return' => '',
                    'title_en' => 'Under Scheduled Maintenance',
                    'title_ar' => 'التطبيق تحت الصيانة حالياً',
                    'title_ur' => 'ایپ فی الحال مرمت کے تحت ہے',
                    'message_en' => 'We are currently performing essential maintenance to improve service quality and performance. We will be back online shortly. Thank you for your patience.',
                    'message_ar' => 'نعمل حالياً على إجراء أعمال صيانة وتحديثات ضرورية لضمان أفضل أداء وجودة للخدمة. سنعود للعمل خلال وقت قصير، نشكركم على تفهمكم وصبركم.',
                    'message_ur' => 'ہم سروس کے معیار اور کارکردگی کو بہتر بنانے کے لیے فی الحال ضروری مرمت کر رہے ہیں۔ ہم جلد دوبارہ آن لائن ہوں گے، آپ کے صبر کا شکریہ۔',
                ]
            );
        }
    }
}
