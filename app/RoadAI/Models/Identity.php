<?php

namespace App\RoadAI\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class Identity extends Model
{
    protected $table = 'ra_identities';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'birthday', 'gender', 'photo', 'contact', 'events', 'reviews'];

    protected $hidden = ['phone', 'phone_key', 'contact', 'birthday', 'verified_email'];

    protected $casts = ['phone' => 'encrypted', 'contact' => 'encrypted:array', 'birthday' => 'date', 'events' => 'boolean', 'reviews' => 'boolean'];

    public static function mine()
    {
        return static::firstOrCreate(['user_id' => auth()->id()])->refresh();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function requirePhone()
    {
        if (! static::where('user_id', auth()->id())->whereNotNull('verified_at')->exists()) {
            throw ValidationException::withMessages(['phone' => 'Сначала подтвердите телефон в кабинете в разделе «Безопасность».']);
        }
    }
}
