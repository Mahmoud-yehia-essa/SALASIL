<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PushNotificationLog extends Model
{
    use HasFactory;

    protected $table = 'push_notification_logs';

    protected $guarded = [];

    protected $casts = [
        'saved_to_bell'    => 'boolean',
        'total_recipients' => 'integer',
        'fcm_sent_count'   => 'integer',
        'fcm_failed_count' => 'integer',
    ];

    public function targetUser()
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
