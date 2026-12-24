<?php

namespace App\RoadAI\Http;

use App\RoadAI\Services\Places;
use App\RoadAI\Services\RoadNetwork;
use App\RoadAI\Services\TrafficEvents;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use App\RoadAI\Services\RoutePlans;
use Symfony\Component\HttpFoundation\AcceptHeader;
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
        $start = hrtime(true);
        try {
            $options = RoutePlans::get($network, $points, $avoid);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable) {
            return response()->json(['message' => 'Маршрут недоступен. Проверьте точки и повторите построение.'], 503);
        }
        $first = array_shift($options);
        $age = max(0, time() - strtotime($first['asof'] ?? 'now'));
        $response = response()->json($first + ['alternatives' => $options, 'cacheAgeMs' => $age * 1000]);
        $response->headers->set('Server-Timing', 'route;dur='.round((hrtime(true)-$start)/1e6, 1));
        $response->setVary('Accept-Encoding', false);
        $body = $response->getContent();
        $gzip = AcceptHeader::fromString($r->header('Accept-Encoding', ''))->get('gzip');
        if (strlen($body) > 32768 && $gzip && $gzip->getQuality() > 0
            && function_exists('gzencode') && !ini_get('zlib.output_compression')) {
            $compressed = gzencode($body, 1);
            if ($compressed !== false && strlen($compressed) < strlen($body)) {
                $response->headers->set('Content-Encoding', 'gzip');
                $response->setContent($compressed);
            }
        }
        return $response;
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
        } catch (\Illuminate\Http\Client\RequestException $e) {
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
        $d = $r->validate(['span' => 'sometimes|integer|between:1,6', 'key' => 'required|uuid', 'section' => 'nullable|integer|between:0,399', 'category' => ['required', Rule::in(['Все', ...array_keys(Places::FILTERS)])], 'categories' => 'sometimes|array|min:1|max:6', 'categories.*' => ['required', 'distinct', Rule::in(array_keys(Places::FILTERS))]]);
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

