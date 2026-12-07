<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuoteFeedback extends Model
{
    protected $table = 'quote_feedbacks';

    protected $guarded = [];

    protected $casts = [
        'quoted_price' => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scheduledTrip()
    {
        return $this->belongsTo(ScheduledTrip::class);
    }
}
