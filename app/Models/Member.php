<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Member extends Model
{
    protected $table = 'ra_members';

    protected $attributes = ['seats' => 1];

    protected $fillable = ['seats', 'user_id', 'trip_id', 'status', 'passenger_note', 'withdrawn_at'];

    protected $hidden = ['arrival_dispute_reason'];

    protected $casts = ['withdrawn_at' => 'datetime', 'arrival_confirmed_at' => 'datetime', 'arrival_disputed_at' => 'datetime', 'arrival_resolved_at' => 'datetime', 'arrival_dispute_reason' => 'encrypted'];

    public function arrivalPending(): bool
    {
        return ! $this->arrival_confirmed_at && ! $this->arrival_disputed_at && ! $this->arrival_resolved_at;
    }

    public function trip()
    {
        return $this->belongsTo(Trip::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
