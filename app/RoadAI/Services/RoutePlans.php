<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Reuse the same user-scoped route for the chat, map and saved trip. */
final class RoutePlans
{
    public static function get(RoadNetwork $network, array $points, bool $avoid): array
    {
        $live = TwoGisRouting::eligible($points) || filled(config('navigation.tomtom'));
        $identity = array_map(fn ($p) => [$p['name'], (float)$p['lat'], (float)$p['lon']], $points);
        $scope = 'ra:'.auth()->id().':';
        $index = $scope.'routes:v2:'.hash('sha256', serialize([$identity, $avoid, $live]));
        $keys = Cache::get($index);
        if ($keys) {
            $entries = Cache::many(array_map(fn ($key) => $scope.$key, $keys));
            $routes = [];
            foreach ($keys as $key) {
                if (!isset($entries[$scope.$key])) {
                    break;
                }
                $routes[] = $entries[$scope.$key] + ['key'=>$key];
            }
            if (count($routes) === count($keys)) {
                return $routes;
            }
        }

        $routes = $network->options($points, $avoid);
        $entries = [];
        foreach ($routes as $i=>$route) {
            $key = (string) Str::uuid();
            $entries[$scope.$key] = $route;
            $routes[$i]['key'] = $key;
        }
        // One batch for all variants. The short-lived index contains only ids.
        $ttl = $live ? 120 : 600;
        Cache::putMany($entries, 3600 + $ttl);
        Cache::put($index, array_column($routes, 'key'), $ttl);

        return $routes;
    }
}
