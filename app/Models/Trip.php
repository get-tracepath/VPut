<?php

namespace App\Models;

use App\RoadAI\Services\Budget;
use App\RoadAI\Services\RouteEnds;
use App\RoadAI\Services\TripSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

class Trip extends Model
{
    protected $table = 'ra_trips';

    protected $fillable = ['user_id', 'car_id', 'vehicle', 'fuel', 'capacity', 'departure_zone', 'departure', 'crew', 'conditions', 'leave_time', 'driver_note', 'crosses', 'status', 'seats', 'meters', 'minutes', 'source', 'navigation', 'share', 'cancelled_at', 'completed_at'];

    protected $casts = [
        'navigation' => 'array', 'conditions' => 'array', 'crosses' => 'boolean',
        'cancelled_at' => TripInstant::class, 'completed_at' => TripInstant::class,
        'started_at' => TripInstant::class, 'arrival_requested_at' => TripInstant::class,
        'confirmation_deadline_at' => TripInstant::class, 'arrival_reminded_at' => TripInstant::class,
    ];

    protected static function booted(): void
    {
        static::saving(function (Trip $trip) {
            if ($trip->isDirty(['crew', 'capacity', 'seats'])) {
                $trip->capacity ??= TripSchedule::DEFAULT_CAPACITY;
                TripSchedule::checkCapacity($trip->crew, $trip->seats ?? 0, $trip->capacity, 'capacity');
            }
            if ($trip->isDirty(['departure', 'leave_time', 'departure_zone', 'minutes'])) {
                $trip->departure_zone ??= config('app.timezone');
                $trip->forceFill(TripSchedule::interval($trip->departure, $trip->leave_time, $trip->departure_zone, $trip->minutes));
            }
        });
    }

    public function scopeUpcoming($query)
    {
        return $query->where(fn ($q) => $q->where('departure_utc', '>=', now('UTC')->startOfMinute()->toDateTimeString())
            ->orWhere(fn ($legacy) => $legacy->whereNull('leave_time')->where('departure_day_end_utc', '>', now('UTC')->toDateTimeString())));
    }

    public function upcomingDeparture(): bool
    {
        return $this->leave_time
            ? $this->departure_utc >= now('UTC')->startOfMinute()->toDateTimeString()
            : $this->departure_day_end_utc > now('UTC')->toDateTimeString();
    }

    public function localTime(string $column = 'departure_utc'): ?CarbonImmutable
    {
        return $this->leave_time ? CarbonImmutable::parse($this->$column, 'UTC')->setTimezone($this->departure_zone) : null;
    }

    public function scopeWithSeats($query, int $needed = 1, ?int $viewer = null)
    {
        return $query->whereRaw('ra_trips.crew + ra_trips.seats <= ra_trips.capacity')
            ->whereRaw("ra_trips.seats >= ? + (select coalesce(sum(m.seats),0) from ra_members m
                where m.trip_id = ra_trips.id and m.status in ('pending','accepted') and m.user_id <> ?)", [$needed, $viewer ?? 0]);
    }

    public function availableSeats(?int $except = null): int
    {
        if ($this->crew + $this->seats > $this->capacity) {
            return 0;
        }
        $held = $this->members->whereIn('status', ['pending', 'accepted'])
            ->reject(fn ($m) => $m->id === $except)->sum('seats');

        return max(0, $this->seats - $held);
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
            && ! empty($this->navigation['segments'])
            && is_array($this->navigation['segments'] ?? null)
            && collect($this->navigation['segments'])->every(fn ($segment) => $segment['type'] === 'traffic')
        );
    }

    // The crew takes the first shares, then confirmed bookings in member ID order.
    // A provisional booking goes last. Never multiply a rounded share by the group size.
    public function bookingPrice(int $quantity, ?Member $member = null): array
    {
        $accepted = $member?->status === 'accepted';
        if ($accepted || $member?->status === 'pending') {
            $quantity = $member->seats;
        }
        $shares = $this->cost($accepted ? 0 : $quantity)['shares'];
        $start = $accepted
            ? $this->crew + $this->accepted()->where('id', '<', $member->id)->sum('seats')
            : count($shares) - $quantity;
        $group = array_slice($shares, $start, $quantity);
        $rub = static fn (int $value) => number_format($value / 100, $value % 100 ? 2 : 0, ',', ' ').' ₽';
        $seat = $rub(max($group));
        $label = $quantity.' '.match ($quantity) {
            1 => 'место',
            2, 3, 4 => 'места',
            default => 'мест',
        };

        return [
            'seat' => $seat,
            'group' => $quantity > 1 ? $rub(array_sum($group)).' за '.$label : '',
            'rounded' => min($group) !== max($group),
        ];
    }

    public function cost(int $extra = 0): array
    {
        return Budget::calculate($this->estimate->toArray(), $this->meters, $this->crew + $this->accepted()->sum('seats') + $extra)
            + \App\RoadAI\Services\Energy::metadata($this->fuel);
    }
}
