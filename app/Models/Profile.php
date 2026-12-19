<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Profile extends Model
{
    protected $table = 'ra_profiles';

    protected $guarded = ['id'];

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $casts = ['interests' => 'array'];
}
