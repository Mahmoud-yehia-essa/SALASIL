<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DriverSharedDocument extends Model
{
    use HasFactory;

    protected $table = 'driver_shared_documents';

    protected $guarded = [];

    protected $casts = [
        'is_required'     => 'boolean',
        'is_company_copy' => 'boolean',
        'seen_at'         => 'datetime',
        'seen_by_json'    => 'array',
    ];

    public function driver()
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function order()
    {
        return $this->belongsTo(ScheduledTripOrder::class, 'scheduled_trip_order_id');
    }

    public function scheduledTrip()
    {
        return $this->belongsTo(ScheduledTrip::class, 'scheduled_trip_id');
    }
}
