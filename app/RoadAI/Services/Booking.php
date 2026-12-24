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
        $shares = $this->cost($extra)['shares'];
        return $shares[array_key_last($shares)];
    }

    public function prospectiveGroup(int $count): int
    {
        return array_sum(array_slice($this->cost($count)['shares'], -$count));
    }

    public function groupShare(\App\Models\Member $member): int
    {
        if ($member->status !== 'accepted') {
            return $this->prospectiveGroup($member->seats_count);
        }

        // Driver and original crew come first, then confirmed bookings by id.
        $offset = $this->crew + $this->accepted()->where('id', '<', $member->id)->sum('seats_count');
        return array_sum(array_slice($this->cost()['shares'], $offset, $member->seats_count));
    }

    public function legLabel($member): string
    {
        $points = $this->points;
        return ($points->get($member->pickup)?->name ?? '—').' → '.($points->get($member->dropoff)?->name ?? $points->last()?->name);
    }
}
