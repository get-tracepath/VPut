<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Point extends Model
{
    protected $table = 'ra_points';

    protected $guarded = ['id'];

    public $timestamps = false;
}
