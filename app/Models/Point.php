<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Point extends Model
{
    protected $table = 'ra_points';

    protected $fillable = ['route_ppm','trip_id', 'position', 'name', 'lat', 'lon'];

    public $timestamps = false;
}

