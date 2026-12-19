<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Estimate extends Model
{
    protected $table = 'ra_estimates';

    protected $guarded = ['id'];

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'trip_id';
}
