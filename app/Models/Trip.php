<?php

namespace App\Models;

use App\RoadAI\Services\Budget;
use App\RoadAI\Services\RouteEnds;
use Illuminate\Database\Eloquent\Model;

class Trip extends Model
{
    protected $table = 'ra_trips';

    protected $fillable = ['user_id', 'car_id', 'vehicle', 'fuel', 'departure', 'crew', 'conditions', 'leave_time', 'driver_note', 'crosses', 'status', 'seats', 'meters', 'minutes', 'source', 'navigation', 'share', 'cancelled_at', 'completed_at'];

    protected $casts = ['navigation' => 'array', 'conditions' => 'array', 'crosses' => 'boolean', 'cancelled_at' => 'datetime', 'completed_at' => 'datetime', 'started_at' => 'datetime', 'arrival_requested_at' => 'datetime', 'confirmation_deadline_at' => 'datetime'];

    // Times use the application timezone. Legacy rows may have no departure time.
    public function scopeUpcoming($query)
    {
        $now = now();
        return $query->where(fn ($q) => $q->where('departure', '>', $now->toDateString())
            ->orWhere(fn ($today) => $today->where('departure', $now->toDateString())
                ->where(fn ($time) => $time->whereNull('leave_time')->orWhere('leave_time', '>=', $now->format('H:i')))));
    }

    public function upcomingDeparture(): bool
    {
        return $this->departure.' '.substr($this->leave_time ?: '23:59', 0, 5) >= now()->format('Y-m-d H:i');
    }

    public function state()
    {
        return $this->cancelled_at ? 'cancelled' : ($this->status === 'private' ? 'draft' : ($this->completed_at ? 'done' : 'active'));
    }

    public function phase(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'cancelled',
            $this->completed_at !== null => 'done',
            $this->accepted()->contains(fn ($m) => $m->arrival_disputed_at && ! $m->arrival_resolved_at) => 'disputed',
            $this->arrival_requested_at !== null => 'awaiting_confirmation',
            $this->started_at !== null => 'in_progress',
            $this->status === 'private' => 'draft',
            $this->status === 'open' => 'published',
            default => 'recruitment_closed',
        };
    }

    public function phaseLabel(): string
    {
        return match ($this->phase()) {
            'cancelled' => 'Отменена',
            'done' => 'Поездка завершена',
            'disputed' => 'На рассмотрении модератора',
            'awaiting_confirmation' => 'Ожидает подтверждения прибытия',
            'in_progress' => 'В пути',
            'draft' => 'Личная поездка',
            'published' => 'Опубликовано',
            default => 'Набор закрыт',
        };
    }

    public function reviewableParticipants()
    {
        return $this->accepted()->filter(fn ($m) => ! $this->arrival_requested_at || $m->arrival_confirmed_at)
            ->pluck('user_id')->push($this->user_id);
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
        if ($this->ambiguous()) {
            return 'Маршрут требует уточнения';
        }

        return $this->points->first()->name.' → '.$this->points->last()->name;
    }

    public function ambiguous(): bool
    {
        return $this->points->count() < 2 || RouteEnds::repeated($this->points->all());
    }

    public function scopeDistinctEnds($query)
    {
        return $query->whereExists(function ($q) {
            $q->selectRaw('1')->from('ra_points as a')->join('ra_points as b', 'a.trip_id', '=', 'b.trip_id')->whereColumn('a.trip_id', 'ra_trips.id')->where('a.position', 0)->whereRaw('b.position=(select max(z.position) from ra_points z where z.trip_id=a.trip_id)')->whereRaw('lower(trim(a.name)) <> lower(trim(b.name))')->whereRaw('(a.lat<>b.lat OR a.lon<>b.lon)');
        });
    }

    public function accepted()
    {
        return $this->members->where('status', 'accepted');
    }

    public function tollKnown(): bool
    {
        if ((int) $this->estimate?->toll > 0) {
            return true;
        }

        return $this->navigation['toll_known'] ?? (
            ($this->navigation['provider'] ?? null) === 'TomTom'
            && is_array($this->navigation['segments'] ?? null)
            && collect($this->navigation['segments'])->every(fn ($segment) => $segment['type'] === 'traffic')
        );
    }

    public function cost(int $extra = 0): array
    {
        return Budget::calculate($this->estimate->toArray(), $this->meters, $this->crew + $this->accepted()->count() + $extra);
    }
}
