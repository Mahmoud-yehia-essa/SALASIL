<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AppUpdate extends Model
{
    use HasFactory;

    protected $table = 'app_updates';

    protected $fillable = [
        'app_type',
        'platform',
        'is_active',
        'is_force_update',
        'latest_version',
        'store_url',
        'title_en',
        'title_ar',
        'title_ur',
        'description_en',
        'description_ar',
        'description_ur',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_force_update' => 'boolean',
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
                    'is_active' => false,
                    'is_force_update' => false,
                    'latest_version' => '1.0.0',
                    'store_url' => '',
                    'title_en' => 'New Update Available',
                    'title_ar' => 'يتوفر تحديث جديد',
                    'title_ur' => 'نیا اپ ڈیٹ دستیاب ہے',
                    'description_en' => '',
                    'description_ar' => '',
                    'description_ur' => '',
                ]
            );
        }
    }

    /**
     * Normalize semantic version strings like "v1.2.3+4" -> "1.2.3".
     */
    public static function normalizeVersion(?string $version): string
    {
        $v = trim((string) $version);
        if ($v === '') {
            return '';
        }
        $v = ltrim($v, 'vV');
        if (str_contains($v, '+')) {
            $v = explode('+', $v)[0];
        }
        if (str_contains($v, '-')) {
            $v = explode('-', $v)[0];
        }
        return trim($v);
    }

    /**
     * Determine whether an installed version needs this update.
     */
    public function isUpdateRequiredFor(?string $currentVersion): bool
    {
        if (!$this->is_active) {
            return false;
        }

        $latest = self::normalizeVersion($this->latest_version);
        $current = self::normalizeVersion($currentVersion);

        if ($latest === '' || $current === '') {
            return true;
        }

        return version_compare($current, $latest, '<');
    }
}
