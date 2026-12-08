<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AppDistribution extends Model
{
    use HasFactory;

    protected $table = 'app_distributions';

    protected $guarded = [];

    protected $casts = [
        'is_active'       => 'boolean',
        'file_size'       => 'integer',
        'downloads_count' => 'integer',
    ];

    protected $hidden = [
        'password',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($app) {
            if (empty($app->token)) {
                do {
                    $token = Str::random(10);
                } while (static::where('token', $token)->exists());
                $app->token = $token;
            }
        });
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getShareUrlAttribute(): string
    {
        return route('app.distribution.public', $this->token);
    }

    public function getManifestUrlAttribute(): string
    {
        return route('app.distribution.manifest', $this->token);
    }

    public function getDownloadUrlAttribute(): string
    {
        return route('app.distribution.download', $this->token);
    }

    public function getHasPasswordAttribute(): bool
    {
        return !empty($this->password);
    }

    public function getFormattedSizeAttribute(): string
    {
        $bytes = (int) $this->file_size;
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2) . ' GB';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }
}
