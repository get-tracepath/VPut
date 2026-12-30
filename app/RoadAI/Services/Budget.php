<?php

namespace App\RoadAI\Services;

final class Budget
{
    // Same integer-kopeck rounding as calculate(), for search before pagination.
    public static function prospectiveShareSql(int $seats = 1): string
    {
        // A passenger who has already applied sees the price for their actual group.
        $people = "(ra_trips.crew + (select coalesce(sum(case when m.status='accepted' then m.seats else 0 end),0)
            + coalesce(max(case when m.user_id=? then case when m.status='accepted' then 0 else m.seats end end), $seats)
            from ra_members m where m.trip_id=ra_trips.id and m.status in ('accepted','pending')))";

        return "(select ceil((round(ra_trips.meters * e.consumption * e.factor * e.price / 100000.0) + e.rooms * e.nights * e.night + e.toll + e.extra) / $people) + e.days * e.food from ra_estimates e where e.trip_id=ra_trips.id)";
    }

    public static function estimateFromInput(array $input): array
    {
        $estimate = \Illuminate\Support\Arr::only($input, ['consumption', 'factor', 'days', 'rooms', 'nights']);
        foreach (['price', 'night', 'food', 'toll', 'extra'] as $field) {
            $estimate[$field] = (int) round($input[$field] * 100);
        }

        return $estimate;
    }

    public static function calculate(array $e, int $meters, int $people): array
    {
        // Hundredths of l/100km and hundredths of the correction factor.
        $volume = $meters * (int) round($e['consumption'] * 100) * (int) round($e['factor'] * 100);
        $fuel = intdiv($volume * $e['price'] + 500000000, 1000000000);
        $hotel = $e['nights'] * $e['rooms'] * $e['night'];
        $meals = $e['days'] * $people * $e['food'];
        $total = $fuel + $hotel + $meals + $e['toll'] + $e['extra'];
        $shares = array_fill(0, $people, intdiv($total, $people));
        for ($i = 0; $i < $total % $people; $i++) {
            $shares[$i]++;
        }

        return compact('fuel', 'hotel', 'meals', 'total', 'shares', 'people') + ['litres' => $volume / 1e9, 'toll' => $e['toll']];
    }
}
