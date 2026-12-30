<?php

namespace App\RoadAI\Services;

use App\Models\Trip;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class TripSchedule
{
    public const DEFAULT_CAPACITY = 5;

    public static function interval(string $day, ?string $time, string $zone, int $minutes): array
    {
        $local = CarbonImmutable::parse($day.' '.($time ?: '00:00'), $zone);
        if ($time && $local->format('Y-m-d H:i') !== $day.' '.$time) {
            throw ValidationException::withMessages(['leave_time' => 'Такого местного времени нет. Выберите другое время выезда.']);
        }
        $start = $local->utc();
        // Older trips without a time can depart at any point in the day.
        $dayEnd = $local->startOfDay()->addDay()->utc();
        $end = ($time ? $start : $dayEnd)->addMinutes(max(1, $minutes));

        return [
            'departure_utc' => $start->toDateTimeString(),
            'arrival_utc' => $end->toDateTimeString(),
            'departure_day_end_utc' => $dayEnd->toDateTimeString(),
        ];
    }

    public static function checkCapacity(int $crew, int $seats, int $capacity, string $field): void
    {
        if ($crew + $seats > $capacity) {
            throw ValidationException::withMessages([$field => "В машине всего $capacity мест с водителем. Уже едут $crew. Уменьшите число мест или уточните вместимость."]);
        }
    }

    // Lock the user's row before the transaction's first consistent read.
    public static function check(int $user, string $start, string $end, ?int $except = null, string $field = 'leave_time'): void
    {
        $busy = Trip::whereNull('cancelled_at')->whereNull('completed_at')
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->where('departure_utc', '<', $end)->where('arrival_utc', '>', $start)
            ->where(fn ($q) => $q->where('user_id', $user)
                ->orWhereHas('members', fn ($m) => $m->where('user_id', $user)->whereIn('status', ['pending', 'accepted'])))
            ->exists();

        if ($busy) {
            throw ValidationException::withMessages([$field => $field === 'member'
                ? 'У пассажира уже есть поездка на это время.'
                : 'На это время уже есть поездка или заявка. Выберите другое время или отмените пересекающуюся поездку.']);
        }
    }
}
