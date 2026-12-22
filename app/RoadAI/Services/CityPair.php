<?php

namespace App\RoadAI\Services;

final class CityPair
{
    /** Extract known cities for context from natural requests, without bypassing the model. */
    public static function contextPair(string $prompt): array
    {
        if ($pair = self::read($prompt)) {
            return $pair;
        }
        $cities = config('roadai.cities') + json_decode(file_get_contents(resource_path('roadai/cities.json')), true);
        $aliases = ['тюмени' => 'Тюмень', 'екатеринбурга' => 'Екатеринбург', 'москвы' => 'Москва', 'москву' => 'Москва', 'казани' => 'Казань', 'перми' => 'Пермь', 'уфу' => 'Уфа', 'уфы' => 'Уфа', 'тобольска' => 'Тобольск', 'челябинска' => 'Челябинск', 'санкт-петербурга' => 'Санкт-Петербург', 'санкт-петербург' => 'Санкт-Петербург', 'питер' => 'Санкт-Петербург', 'краснодара' => 'Краснодар', 'кунгура' => 'Кунгур'];
        foreach ($cities as $name => $xy) {
            $aliases[mb_strtolower($name)] = $name;
        }
        uksort($aliases, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $text = mb_strtolower($prompt);
        $out = [];
        foreach ([0 => 'из', 1 => 'в|до|к'] as $side => $prefix) {
            foreach ($aliases as $alias => $name) {
                if (isset($cities[$name]) && preg_match('~(?<!\p{L})(?:'.$prefix.')\s+'.preg_quote($alias, '~').'(?!\p{L})~iu', $text)) {
                    $out[$side] = ['name' => $name, 'lat' => $cities[$name][0], 'lon' => $cities[$name][1]];
                    break;
                }
            }
        }

        return $out;
    }

    /** Only handle an explicit pair. Never infer the destination from the profile. */
    public static function read(string $prompt): array
    {
        $text = trim(mb_strtolower($prompt), " .!?\t\n\r");
        if (! preg_match('/^(?:(?:построй|проложи|составь|покажи)\s+)?(?:маршрут\s+)?(?:из\s+)?([а-яё-]+)\s*(?:→|->|\s[—–-]\s|\sв\s|\sдо\s)\s*([а-яё-]+)$/u', $text, $m)) {
            return [];
        }
        $cities = config('roadai.cities') + json_decode(file_get_contents(resource_path('roadai/cities.json')), true);
        $keys = [];
        foreach ($cities as $name => $xy) {
            $keys[mb_strtolower($name)] = $name;
        }
        $keys += ['тюмени' => 'Тюмень', 'екатеринбурга' => 'Екатеринбург', 'москвы' => 'Москва', 'москву' => 'Москва', 'казани' => 'Казань', 'перми' => 'Пермь', 'уфу' => 'Уфа', 'уфы' => 'Уфа', 'тобольска' => 'Тобольск', 'челябинска' => 'Челябинск', 'санкт-петербурга' => 'Санкт-Петербург', 'краснодара' => 'Краснодар', 'кунгура' => 'Кунгур'];
        $out = [];
        foreach ([$m[1], $m[2]] as $key) {
            $name = $keys[$key] ?? null;
            if (! $name || ! isset($cities[$name])) {
                return [];
            }
            $out[] = ['name' => $name, 'lat' => $cities[$name][0], 'lon' => $cities[$name][1]];
        }

        return $out[0] === $out[1] ? [] : $out;
    }
}
