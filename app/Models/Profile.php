<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Profile extends Model
{
    protected $table = 'ra_profiles';

    protected $fillable = ['user_id', 'city', 'pace', 'budget', 'lodging', 'preferences_saved', 'interests', 'bio', 'accessible'];

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $casts = ['interests' => 'array'];
}
