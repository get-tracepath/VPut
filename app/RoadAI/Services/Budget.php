<?php

namespace App\RoadAI\Services;

final class Budget
{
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

        return compact('fuel', 'hotel', 'meals', 'total', 'shares', 'people') + ['litres' => $volume / 1e9];
    }
}
