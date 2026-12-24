<?php

namespace App\RoadAI\Services;

use Carbon\CarbonImmutable;

trait Booking
{
    protected static function bootBooking(): void
    {
        static::saving(function ($trip) {
            if (!$trip->isDirty(['departure','leave_time','departure_timezone','minutes'])) {
                return;
            }
            $start = $trip->departureTime()->utc();
            $trip->depart_utc = $start->toDateTimeString();
            $trip->expected_utc = $start->addMinutes((int)$trip->minutes)->toDateTimeString();
        });
    }

    public function departureTime(): CarbonImmutable
    {
        return CarbonImmutable::parse(substr((string)$this->departure,0,10).' '.($this->leave_time ?: '23:59:59'),
            $this->departure_timezone ?: config('app.timezone'));
    }

    public function isUpcoming(): bool
    {
        return $this->departureTime()->isFuture();
    }

    public function scopeUpcoming($q)
    {
        return $q->where(function ($q) {
            $q->where('depart_utc','>',now('UTC'))->orWhere(fn ($q) => $q->whereNull('depart_utc')
                ->whereRaw("timestamp(departure,coalesce(leave_time,'23:59:59')) > ?", [now()]));
        });
    }

    public function freeSeats(int $from = 0, ?int $to = null): int
    {
        $to ??= $this->points->count()-1;
        $peak = 0;
        $group = $this->accepted();
        for ($i=$from; $i<$to; $i++) {
            $peak = max($peak, $group->filter(fn ($m) => $m->pickup <= $i && $m->dropoff > $i)->sum('seats_count'));
        }
        return max(0,$this->seats-$peak);
    }

    public function seatQuote(int $extra = 1): int
    {
        return $this->seat_price ?? $this->cost($extra)['shares'][0];
    }

    public function legFare(int $from,int $to): int
    {
        if (!$this->by_distance) return (int)$this->seat_price;
        $delta=$this->points[$to]->route_ppm-$this->points[$from]->route_ppm;
        return max(1,intdiv($this->seat_price*$delta+500000,1000000));
    }

    public function legLabel($member): string
    {
        $points = $this->points;
        return ($points->get($member->pickup)?->name ?? '—').' → '.($points->get($member->dropoff)?->name ?? $points->last()?->name);
    }
}
