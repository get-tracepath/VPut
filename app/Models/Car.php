<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Car extends Model
{
    protected $table = 'ra_cars';

    protected $fillable = ['user_id', 'model', 'fuel', 'consumption', 'body_type', 'image_path'];
}
