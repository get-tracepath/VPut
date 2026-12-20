<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Member extends Model
{
    protected $table = 'ra_members';

    protected $fillable = ['user_id', 'trip_id', 'status', 'passenger_note', 'withdrawn_at'];

    protected $casts = ['withdrawn_at' => 'datetime'];

    public function trip()
    {
        return $this->belongsTo(Trip::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
