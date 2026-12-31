<?php

namespace App\RoadAI\Services;

final class Energy
{
    public static function electric(mixed $value): bool
    {
        return is_string($value) && preg_match('/^(электро|электрокар|электромобиль|электричество|электроэнергия|ev|electric|bev)$/iuD', trim($value));
    }

    public static function metadata(mixed $fuel): array
    {
        $electric = self::electric($fuel);

        return ['fuel_type' => $electric ? 'ev' : 'ice', 'energy_unit' => $electric ? 'kwh' : 'l'];
    }

    public static function unit(string $value): string
    {
        return self::electric($value) ? 'кВт·ч' : 'л';
    }
}
