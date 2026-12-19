<?php

namespace App\Models;

use App\RoadAI\Services\Budget;
use Illuminate\Database\Eloquent\Model;

class Trip extends Model
{
    protected $table = 'ra_trips';

    protected $guarded = ['id'];

    protected $casts = ['navigation' => 'array', 'conditions' => 'array', 'crosses' => 'boolean', 'cancelled_at' => 'datetime'];

    public function state()
    {
        return $this->cancelled_at ? 'cancelled' : ($this->status === 'private' ? 'draft' : ($this->departure < today()->toDateString() ? 'done' : 'active'));
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function points()
    {
        return $this->hasMany(Point::class)->orderBy('position');
    }

    public function members()
    {
        return $this->hasMany(Member::class)->orderBy('id');
    }

    public function estimate()
    {
        return $this->hasOne(Estimate::class);
    }

    public function title(): string
    {
        return $this->points->first()->name.' → '.$this->points->last()->name;
    }

    public function accepted()
    {
        return $this->members->where('status', 'accepted');
    }

    public function cost(int $extra = 0): array
    {
        return Budget::calculate($this->estimate->toArray(), $this->meters, $this->crew + $this->accepted()->count() + $extra);
    }
}
