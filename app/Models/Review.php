<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    protected $table = 'ra_reviews';

    protected $fillable = ['trip_id', 'author_id', 'target_id', 'rating', 'comment'];
}
