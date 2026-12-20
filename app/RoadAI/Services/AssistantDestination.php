<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\Cache;

final class AssistantDestination
{
    public function __construct(private TwoGis $gis) {}

    public function resolve(string $name, array $origin): ?array
    {
        $cities = config('roadai.cities') + json_decode(file_get_contents(resource_path('roadai/cities.json')), true);
        $normalize = fn ($v) => trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', str_replace('ё', 'е', mb_strtolower($v))));
        foreach ($cities as $city => $xy) {
            if ($normalize($city) === $normalize($name)) {
                return ['name' => $city, 'lat' => $xy[0], 'lon' => $xy[1]];
            }
        }
        if (! filled(config('roadplaces.key'))) {
            return null;
        }
        try {
            // Cache only successful catalog lookups, scoped by approximate region, not user.
            $key = 'vput:ai:destination:'.hash('sha256', $normalize($name).'|'.round($origin['lat']).'|'.round($origin['lon']));
            return Cache::remember($key, 3600, function () use ($name, $origin, $normalize) {
                $items = $this->gis->mapItems(['action' => 'search', 'q' => $name, 'lat' => round($origin['lat'], 1), 'lon' => round($origin['lon'], 1)]);
                $matches = array_values(array_filter($items, fn ($item) => $normalize($item['name']) === $normalize($name)));
                if (count($matches) !== 1) {
                    return null;
                }
                $item = $matches[0];
                if (! is_numeric($item['lat']) || ! is_numeric($item['lon']) || abs($item['lat']) > 85 || abs($item['lon']) > 180) {
                    return null;
                }
                return ['name' => mb_substr($item['name'], 0, 140), 'lat' => $item['lat'], 'lon' => $item['lon']];
            });
        } catch (\Throwable) {
            return null;
        }
    }
}
