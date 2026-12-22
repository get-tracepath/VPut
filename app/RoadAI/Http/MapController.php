<?php

namespace App\RoadAI\Http;

use App\RoadAI\Services\Places;
use App\RoadAI\Services\RoadNetwork;
use App\RoadAI\Services\TrafficEvents;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MapController
{
    public static function cached(string $key): array
    {
        return Cache::get('ra:'.auth()->id().':'.$key) ?? abort(422, 'Истёк расчёт. Постройте маршрут заново.');
    }

    public function path(Request $r, RoadNetwork $network)
    {
        $points = $r->validate(TripRequest::points() + ['avoid' => 'sometimes|boolean'])['points'];
        $avoid = $r->boolean('avoid');
        $gis = \App\RoadAI\Services\TwoGisRouting::eligible($points);
        $tomtom = filled(config('navigation.tomtom'));
        $live = $gis || $tomtom;
        $hash = hash('sha256', serialize([$points, $avoid, $gis, $tomtom]));
        try {
            $options = Cache::remember('ra:nav:'.auth()->id().':'.$hash, $live ? 120 : 600, fn () => $network->options($points, $avoid));
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable) {
            return response()->json(['message' => 'Маршрут недоступен. Проверьте точки и повторите построение.'], 503);
        }
        foreach ($options as &$route) {
            $key = (string) Str::uuid();
            Cache::put('ra:'.auth()->id().':'.$key, $route, 3600);
            $route['key'] = $key;
        }
        unset($route);
        $first = array_shift($options);

        return $first + ['alternatives' => $options];
    }

    public function incidents(Request $r, TrafficEvents $events)
    {
        $data = $r->validate([
            'west' => 'required|numeric|between:-180,180', 'east' => 'required|numeric|between:-180,180|gt:west',
            'south' => 'required|numeric|between:-85,85', 'north' => 'required|numeric|between:-85,85|gt:south',
        ]);
        abort_if($data['east'] - $data['west'] > 1 || $data['north'] - $data['south'] > 1, 422, 'Приблизьте карту для дорожных событий.');
        try {
            return ['items' => $events->nearby([$data['west'], $data['south'], $data['east'], $data['north']])];
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        } catch (\Throwable $e) {
            logger()->warning('VPut traffic events', ['type' => $e::class]);

            return response()->json(['message' => 'Дорожные события временно недоступны.'], 503);
        }
    }

    public function nearby(Request $r, Places $places)
    {
        $d = $r->validate(['lat' => 'required|numeric|between:-85,85', 'lon' => 'required|numeric|between:-180,180']);
        try {
            $lat = round($d['lat'], 5);
            $lon = round($d['lon'], 5);

            return ['items' => Cache::remember("ra:near:$lat:$lon", 1800, fn () => $places->nearby($lat, $lon))];
        } catch (\Throwable) {
            return response()->json(['message' => 'Справочник временно недоступен.'], 503);
        }
    }

    public function places(Request $r, Places $places)
    {
        $d = $r->validate(['span' => 'sometimes|integer|between:1,6', 'key' => 'required|uuid', 'section' => 'nullable|integer|between:0,399', 'category' => ['required', Rule::in(['Все', ...array_keys(Places::FILTERS)])]]);
        $route = self::cached($d['key']);
        if (isset($d['section'])) {
            abort_if($route['meters'] <= $d['section'] * 50000, 422, 'Выберите участок маршрута.');
            $span = (int) ($d['span'] ?? 1);
            $route['segmentKm'] = min(50 * $span, $route['meters'] / 1000 - 50 * $d['section']);
            $route['line'] = $places->section($route, (int) $d['section'], $span);
        } else {
            abort_if($route['meters'] > 700000, 422, 'Выберите участок до 700 км.');
        }
        $route['segmentKm'] ??= $route['meters'] / 1000;
        $accessible = (bool) $r->attributes->get('raProfile')->accessible;
        $hash = hash('sha256', serialize([$route['line'], $route['segmentKm'], $accessible]));
        $offline = false;
        try {
            $items = Cache::remember('ra:guidepoi:'.$hash, 1800, fn () => $places->find($route, 'Все', $accessible));
        } catch (\Exception $e) {
            $offline = true;
            $route['snapshot'] = json_decode(file_get_contents(resource_path('roadai/ural.json')), true)['elements'];
            $items = $places->find($route, 'Все', $accessible);
            if (! $items) {
                return response()->json(['message' => 'Сервис мест недоступен. Выберите участок в 50 км или повторите поиск.'], 503);
            }
        }
        if ($d['category'] !== 'Все') {
            $items = array_values(array_filter($items, fn ($p) => $p['kind'] === $d['category']));
        }
        foreach ($items as &$item) {
            $item['progress'] += 50 * ($d['section'] ?? 0);
        }

        return compact('items', 'accessible', 'offline');
    }
}
