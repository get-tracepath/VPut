<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\Cache;

final class AssistantDestination
{
    public function __construct(private TwoGis $gis) {}

    /** Never treat model-supplied coordinates as verified. Bound catalog requests per answer. */
    public function verify(array $points, ?array $origin): array
    {
        $cities = config('roadai.cities') + json_decode(file_get_contents(resource_path('roadai/cities.json')), true);
        $draft = [];
        $lookups = 0;
        $context = $origin;
        foreach ($points as $point) {
            $name = $point['name'];
            $resolved = null;
            if ($origin && RouteEnds::same($name, $origin['name'])) {
                $resolved = $origin;
            } else {
                foreach ($cities as $city => $xy) {
                    if (RouteEnds::same($name, $city)) {
                        $resolved = ['name' => $city, 'lat' => $xy[0], 'lon' => $xy[1]];
                        break;
                    }
                }
                if (! $resolved && $context && $lookups < 2) {
                    $lookups++;
                    $resolved = $this->resolve($name, $context);
                }
            }
            $draft[] = $resolved ?? ['name' => $name, 'lat' => '', 'lon' => ''];
            $context ??= $resolved;
        }
        if (count($draft) < 2 || RouteEnds::repeated($draft)) {
            return ['points' => [], 'draft' => []];
        }
        $complete = collect($draft)->every(fn ($p) => is_numeric($p['lat']) && is_numeric($p['lon']));

        return ['points' => $complete ? $draft : [], 'draft' => $complete ? [] : $draft];
    }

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
                $wanted = $normalize($name);
                $matches = array_values(array_filter($items, fn ($item) => $normalize($item['name']) === $wanted));
                // The catalog may put a natural feature's type after its name
                // (Андреевское озеро), or in a separate rubric.
                if (! $matches && preg_match('/(?:^| )(озеро|река|пруд|водохранилище)(?: |$)/u', $wanted, $match)) {
                    $kind = $match[1];
                    $base = fn ($v) => trim(preg_replace('/(?:^| )'.preg_quote($kind, '/').'(?: |$)/u', ' ', $normalize($v)));
                    $matches = array_values(array_filter($items, function ($item) use ($base, $wanted, $kind, $normalize) {
                        $catalogName = $normalize($item['name']);
                        $category = $normalize($item['category'] ?? '');
                        return $base($catalogName) === $base($wanted) &&
                            (in_array($kind, explode(' ', $catalogName), true) || in_array($kind, explode(' ', $category), true));
                    }));
                }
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
