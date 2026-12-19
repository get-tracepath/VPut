<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    protected $table = 'ra_reviews';

    protected $guarded = ['id'];
}
