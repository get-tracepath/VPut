<?php

namespace App\RoadAI\Services;

final class RouteEnds
{
    public static function same($from, $to): bool
    {
        $normalize = fn ($v) => is_string($v) ? str_replace('ё', 'е', mb_strtolower(preg_replace('/\s+/u', '', $v))) : '';

        return $normalize($from) !== '' && $normalize($from) === $normalize($to);
    }

    public static function repeated(array $points): bool
    {
        if (count($points) < 2) {
            return false;
        }
        $a = reset($points);
        $b = end($points);
        if (self::same($a['name'] ?? null, $b['name'] ?? null)) {
            return true;
        }
        foreach (['lat', 'lon'] as $k) {
            if (! is_numeric($a[$k] ?? null) || ! is_numeric($b[$k] ?? null) || abs($a[$k] - $b[$k]) > 0.000001) {
                return false;
            }
        }

        return true;
    }

    public static function check($attribute, $value, $fail): void
    {
        if (is_array($value) && self::repeated($value)) {
            $fail('Выберите другой пункт назначения.');
        }
    }
}
