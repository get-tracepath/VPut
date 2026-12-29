<?php

namespace App\RoadAI\Services;

final class Energy
{
    public static function electric(mixed $value): bool
    {
        return is_string($value) && preg_match('/^(электро|электрокар|электромобиль|электричество|электроэнергия|ev|electric|bev)$/iuD', trim($value));
    }

    public static function unit(string $value): string
    {
        return self::electric($value) ? 'кВт·ч' : 'л';
    }
}
