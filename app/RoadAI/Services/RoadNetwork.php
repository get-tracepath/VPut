<?php

namespace App\RoadAI\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;

class RoadNetwork
{
    public function route(array $points): array
    {
        return $this->options($points)[0];
    }

    public function options(array $points, bool $avoid = false): array
    {
        $gisAttempt = TwoGisRouting::eligible($points);
        if ($gisAttempt) {
            try {
                $list = [];
                foreach (app(TwoGisRouting::class)->routes($points, $avoid) as $route) {
                    $packed = $this->pack($points, $route['line'], $route['meters'], $route['seconds'], '2ГИС', null, [], $avoid);
                    if ($packed) {
                        $list[] = $packed + ['toll_rub' => $route['toll_rub'] ?? null];
                    }
                }
                if ($list = $this->ordered($list)) {
                    return $list;
                }
            } catch (\Throwable $e) {
                logger()->warning('RoadAI routing', ['provider' => '2GIS', 'error' => $e::class]);
            }
        }
        $live = filled(config('navigation.tomtom'));
        $cooldown = 'ra:traffic:cooldown:'.hash('sha256', (string)config('navigation.tomtom'));
        if ($live && !Cache::has($cooldown)) {
            try {
                $routes = $this->traffic($points, $avoid);
                if ($routes) {
                    return $gisAttempt ? array_map(fn ($r) => array_replace($r, ['fallback' => true]), $routes) : $routes;
                }
            } catch (\Throwable $e) {
                if ($e instanceof ConnectionException || ($e instanceof RequestException
                    && in_array($e->response->status(), [401,403,429,502,503,504],true))) {
                    Cache::put($cooldown, true, 30);
                }
                logger()->warning('RoadAI routing', ['provider' => 'TomTom', 'error' => $e::class]);
            }
        }
        if ($avoid) {
            throw new \DomainException('Не удалось подтвердить объезд платных дорог. Измените точки или отключите фильтр.');
        }
        $coords = implode(';', array_map(fn ($p) => round($p['lon'], 6).','.round($p['lat'], 6), $points));
        $url = rtrim(config('roadai.osrm'), '/').'/route/v1/driving/'.$coords;
        $data = Http::timeout(4)->connectTimeout(2)->retry(2, 150, fn ($e) =>
            $e instanceof RequestException && in_array($e->response->status(), [502, 503, 504], true))->get($url, ['overview' => 'full', 'geometries' => 'polyline6', 'alternatives' => 'true'])->throw()->json('routes');
        $list = [];
        foreach (array_slice($data ?? [], 0, 4) as $r) {
            $geometry = $r['geometry'] ?? [];
            $line = is_string($geometry) ? self::decodeLine($geometry)
                : array_map(fn ($p) => [$p[1], $p[0]], $geometry['coordinates'] ?? []);
            $list[] = $this->pack($points, $line, $r['distance'] ?? 0, $r['duration'] ?? 0, 'OSRM', null, [], false, $live || $gisAttempt);
        }
        $list = $this->ordered($list);
        if (! $list) {
            throw new \RuntimeException('Route unavailable');
        }

        return $list;
    }

    // OSRM polyline6 preserves the full path at microdegree precision.
    private static function decodeLine(string $encoded): array
    {
        $line = [];
        $coord = [0, 0];
        $end = strlen($encoded);
        for ($i=0; $i<$end;) {
            foreach ([0, 1] as $axis) {
                $delta = $shift = 0;
                do {
                    if ($i >= $end || $shift > 30) return [];
                    $chunk = ord($encoded[$i++])-63;
                    if ($chunk < 0 || $chunk > 63) return [];
                    $delta |= ($chunk & 31) << $shift;
                    $shift += 5;
                } while ($chunk >= 32);
                $coord[$axis] += ($delta & 1) ? ~($delta >> 1) : ($delta >> 1);
            }
            $line[] = [$coord[0]/1000000, $coord[1]/1000000];
        }
        return $line;
    }

    private function ordered($list)
    {
        $routes = collect($list)->filter()->unique(fn ($v) => hash('sha256', serialize($v['line'])))
            ->sortBy('minutes')->take(3)->values()->all();
        foreach ($routes as $i=>$route) {
            $routes[$i]['borders'] = Frontiers::check($route['line']);
        }
        return $routes;
    }

    private function pack($points, $line, $meters, $seconds, $provider, $delay, $segments, $avoid, $fallback = false)
    {
        if (count($line) < 2 || $meters < 10 || $meters > 20000000 || $seconds <= 0) {
            return null;
        }
        foreach ($line as $p) {
            if (! is_numeric($p[0] ?? null) || ! is_numeric($p[1] ?? null) || abs($p[0]) > 90 || abs($p[1]) > 180) {
                return null;
            }
        }
        $borders = null;

        return compact('points', 'line', 'provider', 'delay', 'segments', 'avoid', 'fallback', 'borders') + ['meters' => (int) round($meters), 'minutes' => (int) ceil($seconds / 60), 'asof' => now()->toIso8601String()];
    }

    private function traffic($points, $avoid)
    {
        $coords = implode(':', array_map(fn ($p) => round($p['lat'], 6).','.round($p['lon'], 6), $points));
        $url = "https://api.tomtom.com/routing/1/calculateRoute/$coords/json?sectionType=traffic&sectionType=toll&sectionType=tollVignette&traffic=true&routeType=fastest&travelMode=car&maxAlternatives=2".($avoid ? '&avoid=tollRoads' : '').'&key='.rawurlencode(config('navigation.tomtom'));
        if (! ApiQuota::reserve('tomtom', (int) config('navigation.tomtom_daily_limit', 200))) {
            throw new \DomainException('Дневной лимит TomTom исчерпан.');
        }
        $rows = Http::connectTimeout(2)->timeout(5)->get($url)->throw()->json('routes');
        $list = [];
        foreach (array_slice($rows ?? [], 0, 3) as $row) {
            $s = $row['summary'];
            $line = [];
            foreach ($row['legs'] as $leg) {
                foreach ($leg['points'] as $i => $p) {
                    $xy = [$p['latitude'], $p['longitude']];
                    if (! $i && $line && end($line) == $xy) {
                        continue;
                    }
                    $line[] = $xy;
                }
            }
            $distance = [0];
            for ($i = 1; $i < count($line); $i++) {
                [$a,$b] = $line[$i - 1];
                [$x,$y] = $line[$i];
                $distance[] = $distance[$i - 1] + 111.195 * hypot($x - $a, ($y - $b) * cos(deg2rad(($a + $x) / 2)));
            }
            $segments = [];
            $paid = false;
            foreach ($row['sections'] ?? [] as $section) {
                $type = $section['sectionType'] ?? '';
                if (! in_array($type, ['TRAFFIC', 'TOLL', 'TOLL_ROAD', 'TOLL_VIGNETTE'], true)) {
                    continue;
                }
                $traffic = $type === 'TRAFFIC';
                $paid = $paid || ! $traffic;
                $start = $section['startPointIndex'] ?? -1;
                $end = $section['endPointIndex'] ?? -1;
                if (! isset($distance[$start],$distance[$end]) || $end < $start) {
                    continue 2;
                }
                $segments[] = ['type' => $traffic ? 'traffic' : ($type === 'TOLL_VIGNETTE' ? 'vignette' : 'toll'), 'start' => $start, 'end' => $end, 'from' => round($distance[$start], 1), 'to' => round($distance[$end], 1), 'delay' => ceil(($section['delayInSeconds'] ?? 0) / 60)];
            }
            if ($avoid && $paid) {
                continue;
            }
            $list[] = $this->pack($points, $line, $s['lengthInMeters'], $s['travelTimeInSeconds'], 'TomTom', isset($s['trafficDelayInSeconds']) ? (int) ceil($s['trafficDelayInSeconds'] / 60) : null, $segments, $avoid);
        }

        return $this->ordered($list);
    }
}

