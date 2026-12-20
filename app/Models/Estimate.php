<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Estimate extends Model
{
    protected $table = 'ra_estimates';

    protected $fillable = ['trip_id', 'consumption', 'factor', 'days', 'rooms', 'nights', 'price', 'night', 'food', 'toll', 'extra'];

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'trip_id';
}
