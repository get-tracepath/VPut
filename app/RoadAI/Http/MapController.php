<?php

namespace App\RoadAI\Http;

use App\RoadAI\Services\LocalTolls;
use App\RoadAI\Services\Places;
use App\RoadAI\Services\RoadNetwork;
use App\RoadAI\Services\TollQuote;
use App\RoadAI\Services\TrafficEvents;
use App\RoadAI\Services\TwoGisRouting;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\RequestException;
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

    public function toll(Request $request, TollQuote $quotes): array
    {
        $d = $request->validate([
            'key' => 'required|uuid', 'departure' => 'sometimes|date_format:Y-m-d', 'leave_time' => 'sometimes|date_format:H:i',
            'departure_zone' => 'sometimes|string|timezone',
            'category' => 'sometimes|integer|between:1,4', 'payment' => 'sometimes|in:cash,m11,tpass,ev,other',
        ]);
        $route = self::cached($d['key']);
        $zone = $d['departure_zone'] ?? config('app.timezone');
        $date = ($d['departure'] ?? now($zone)->toDateString()).' '.($d['leave_time'] ?? now($zone)->format('H:i'));
        $category = (int) ($d['category'] ?? 1);
        $payment = $d['payment'] ?? 'cash';
        $result = app(LocalTolls::class)->quote($route, CarbonImmutable::parse($date, $zone)->utc(), $category, $payment);
        if (! $result['items'] && $category === 1 && $payment === 'cash' && ($rub = $quotes->estimate($route)) !== null) {
            return ['rub' => $rub, 'source' => 'TollGuru', 'items' => [], 'partial' => false];
        }

        return $result + ['source' => 'VPut'];
    }

    public function path(Request $r, RoadNetwork $network)
    {
        $points = $r->validate(TripRequest::points() + ['avoid' => 'sometimes|boolean'])['points'];
        $avoid = $r->boolean('avoid');
        $gis = TwoGisRouting::eligible($points);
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
        } catch (RequestException $e) {
            if ($e->response->status() === 429) {
                return response()->json(['message' => 'Поставщик дорожных событий ограничил запросы.'], 429)->header('Retry-After', '60');
            }
            logger()->warning('VPut traffic events', ['http' => $e->response->status()]);

            return response()->json(['message' => 'Дорожные события временно недоступны.'], 503);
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
        $d = $r->validate(['span' => 'sometimes|integer|between:1,6', 'key' => 'required|uuid', 'section' => 'nullable|integer|between:0,399', 'category' => ['required', Rule::in(['Все', ...array_keys(Places::FILTERS)])], 'categories' => 'sometimes|array|list|min:1|max:6', 'categories.*' => ['required', 'distinct', Rule::in(array_keys(Places::FILTERS))]]);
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
        $categories = $d['categories'] ?? ($d['category'] === 'Все' ? array_keys(Places::FILTERS) : [$d['category']]);
        sort($categories);
        $cachePrefix = 'ra:guidepoi:v2:'.$hash.':';
        $cacheKey = $cachePrefix.hash('sha256', serialize($categories));
        $all = array_keys(Places::FILTERS);
        sort($all);
        $allKey = $cachePrefix.hash('sha256', serialize($all));
        $offline = false;
        try {
            $items = Cache::remember($cacheKey, 1800, function () use ($allKey, $route, $places, $categories, $accessible) {
                $full = Cache::get($allKey);
                if (is_array($full)) {
                    return array_values(array_filter($full, fn ($item) => in_array($item['kind'], $categories, true)));
                }

                return $places->find($route, $categories, $accessible);
            });
        } catch (\Exception $e) {
            $offline = true;
            $route['snapshot'] = json_decode(file_get_contents(resource_path('roadai/ural.json')), true)['elements'];
            $items = $places->find($route, $categories, $accessible);
            if (! $items) {
                return response()->json(['message' => 'Сервис мест недоступен. Повторите поиск позже.'], 503);
            }
        }
        foreach ($items as &$item) {
            $item['progress'] += 50 * ($d['section'] ?? 0);
        }

        return compact('items', 'accessible', 'offline');
    }
}
