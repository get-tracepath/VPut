<?php

namespace App\RoadAI\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class Places
{
    public const FILTERS = [
        'АЗС' => '["amenity"="fuel"]',
        'Отели' => '["tourism"~"^(hotel|motel|guest_house|hostel)$"]',
        'Магазины' => '["shop"~"^(supermarket|convenience|general|mall|department_store|bakery)$"]',
        'Курорты' => '["leisure"="resort"]',
        'Еда' => '["amenity"~"^(cafe|restaurant|fast_food)$"]',
        'Виды' => '["tourism"="viewpoint"]',
    ];

    /** Select one or more adjacent 50 km intervals along the polyline, including boundary segments. */
    public function section(array $route, int $index, int $span = 1): array
    {
        $line = $route['line'];
        $lengths = [0.0];
        $total = 0.0;
        for ($i = 1; $i < count($line); $i++) {
            $total += $this->distance($line[$i - 1], $line[$i]);
            $lengths[] = $total;
        }
        $start = $total * ($index * 50000 / $route['meters']);
        $end = $total * (($index + $span) * 50000 / $route['meters']);
        $result = [];
        for ($i = 1; $i < count($line); $i++) {
            if ($lengths[$i] < $start) {
                continue;
            }
            if ($lengths[$i - 1] > $end) {
                break;
            }
            $len = $lengths[$i] - $lengths[$i - 1];
            if ($len <= 0 || $lengths[$i] <= $start || $lengths[$i - 1] >= $end) {
                continue;
            }
            $at = fn ($d) => array_map(fn ($a, $b) => $a + ($b - $a) * max(0, min(1, ($d - $lengths[$i - 1]) / $len)), $line[$i - 1], $line[$i]);
            if (! $result) {
                $result[] = $at($start);
            }
            $result[] = $at($end);
        }

        return $result;
    }

    private function query(string $query): array
    {
        $urls = array_unique(array_filter([config('roadai.overpass'), 'https://overpass-api.de/api/interpreter']));
        foreach ($urls as $url) {
            $cooldown = 'ra:overpass:cooldown:'.hash('sha256', $url);
            if (Cache::has($cooldown)) {
                continue;
            }
            try {
                $http = Http::withHeaders(['Accept' => '*/*'])->connectTimeout(3)->timeout(str_contains($query, '[timeout:6]') ? 7 : 12);
                $response = strlen(urlencode($query)) < 7800 ? $http->get($url, ['data' => $query]) : $http->asForm()->post($url, ['data' => $query]);
                $data = $response->throw()->json();
                if (! is_array($data['elements'] ?? null) || isset($data['remark'])) {
                    throw new \RuntimeException('Incomplete');
                }

                return $data['elements'];
            } catch (\Exception $e) {
                if (! $e instanceof RequestException || $e->response->status() === 429 || $e->response->serverError()) {
                    Cache::put($cooldown, true, 20);
                }
                logger()->warning('RoadAI Overpass', ['host' => parse_url($url, PHP_URL_HOST), 'http' => $e instanceof RequestException ? $e->response->status() : 0, 'exception' => $e::class]);
            }
        }
        throw new \RuntimeException('Overpass');
    }

    public function find(array $route, string|array $category, bool $accessible): array
    {
        $categories = is_array($category) ? $category : ($category === 'Все' ? array_keys(self::FILTERS) : [$category]);
        $path = $this->simplify($route['line']);
        if (count($path) < 2) {
            return [];
        }
        // A series of overlapping boxes avoids repeating a long around polyline per category.
        $query = '[out:json][timeout:9];(';
        $line = $this->queryLine($path);
        $parts = [];
        $part = [$line[0]];
        $distance = 0;
        for ($i = 1; $i < count($line); $i++) {
            $distance += $this->distance($line[$i - 1], $line[$i]);
            $part[] = $line[$i];
            if ($distance >= 6 || $i === count($line) - 1) {
                $parts[] = $part;
                $part = [$line[$i]];
                $distance = 0;
            }
        }
        $tagsForQuery = array_intersect_key(self::FILTERS, array_flip($categories));
        if (count($tagsForQuery) === count(self::FILTERS)) {
            $tagsForQuery = ['[~"^(amenity|shop|tourism|leisure)$"~"^(fuel|supermarket|convenience|general|bakery|hotel|motel|guest_house|hostel|resort|viewpoint|cafe|restaurant|fast_food|mall|department_store)$"]'];
        }
        foreach ($parts as $part) {
            $x = array_column($part, 1);
            $y = array_column($part, 0);
            $pad = .012 / cos(deg2rad(max(abs(min($y)), abs(max($y)))));
            $bounds = [min($y) - .012, max(-180, min($x) - $pad), max($y) + .012, min(180, max($x) + $pad)];
            foreach ($tagsForQuery as $tag) {
                $query .= 'nwr'.$tag.'('.implode(',', array_map(fn ($v) => round($v, 4), $bounds)).');';
            }
        }
        $query .= ');out center 9000;';
        $items = [];
        $rows = $route['snapshot'] ?? $this->query($query);
        if (count($rows) >= 9000) {
            throw new \RuntimeException('Large response');
        }
        foreach ($rows as $row) {
            $tags = $row['tags'] ?? [];
            if ($accessible && ($tags['wheelchair'] ?? null) !== 'yes') {
                continue;
            }
            $p = $row['center'] ?? $row;
            if (! is_numeric($p['lat'] ?? null) || ! is_numeric($p['lon'] ?? null) || abs($p['lat']) > 85 || abs($p['lon']) > 180) {
                continue;
            }
            $kind = match (true) {
                ($tags['amenity'] ?? '') === 'fuel' => 'АЗС',
                ($tags['amenity'] ?? '') === 'cafe' || ($tags['amenity'] ?? '') === 'restaurant' || ($tags['amenity'] ?? '') === 'fast_food' => 'Еда',
                ($tags['leisure'] ?? '') === 'resort' || ($tags['tourism'] ?? '') === 'resort' => 'Курорты',
                ($tags['tourism'] ?? '') === 'viewpoint' => 'Виды',
                isset($tags['shop']) => 'Магазины',
                default => 'Отели'
            };
            if (! in_array($kind, $categories, true)) {
                continue;
            }
            $location = $this->project($path, $route, $p);
            if (! $location) {
                continue;
            }
            $id = ($row['type'] ?? '').($row['id'] ?? count($items));
            $items[$id] = ['name' => mb_substr($tags['name:ru'] ?? $tags['name'] ?? $tags['brand'] ?? $tags['operator'] ?? $kind, 0, 140),
                'lat' => $p['lat'], 'lon' => $p['lon'], 'kind' => $kind, 'snapshot' => isset($route['snapshot'])] + $location + PlaceInfo::read($tags, $row);
        }

        return collect($items)->sortBy('progress')->values()->all();
    }

    public function projectBranches(array $route, string $kind, array $rows): array
    {
        $path = $this->simplify($route['line']);
        $items = [];
        foreach ($rows as $row) {
            $location = $this->project($path, $route, $row);
            if ($location) {
                $items[] = $location + ['kind' => $kind, 'name' => mb_substr($row['name'], 0, 140),
                    'lat' => $row['lat'], 'lon' => $row['lon'], 'address' => $row['address'],
                    'gisId' => $row['id'], 'source' => '2gis', 'snapshot' => false];
            }
        }

        return $items;
    }

    private function project(array $path, array $route, array $p): ?array
    {
        $best = INF;
        $km = 0;
        $progress = 0;
        $scale = cos(deg2rad($p['lat']));
        for ($i = 1; $i < count($path); $i++) {
            [$a,$b] = $path[$i - 1];
            $x = ($path[$i][1] - $b) * $scale;
            $y = $path[$i][0] - $a;
            $px = ($p['lon'] - $b) * $scale;
            $py = $p['lat'] - $a;
            $u = max(0, min(1, ($x * $px + $y * $py) / max(1e-16, $x * $x + $y * $y)));
            $dist = hypot($px - $u * $x, $py - $u * $y) * 111200;
            $len = hypot($x, $y) * 111.2;
            if ($dist < $best) {
                $best = $dist;
                $progress = $km + $len * $u;
            }
            $km += $len;
        }
        if ($best > 1000) {
            return null;
        }

        return ['progress' => round($progress * ($route['segmentKm'] ?? $km) / max(0.000001, $km), 1), 'offset' => round($best)];
    }

    /** Fill sparse geometry so a diagonal road does not produce a huge bounding box. */
    private function queryLine(array $line): array
    {
        $result = [];
        foreach ($line as $i => $point) {
            if ($i > 0) {
                $previous = $line[$i - 1];
                $parts = max(1, (int) ceil($this->distance($previous, $point) / 6));
                for ($j = 1; $j < $parts; $j++) {
                    $result[] = array_map(fn ($a, $b) => $a + ($b - $a) * $j / $parts, $previous, $point);
                }
            }
            $result[] = $point;
        }

        return $result;
    }

    public function refresh(string $ref, float $lat, float $lon): array
    {
        if (! preg_match('~^https://www\.openstreetmap\.org/(node|way|relation)/([0-9]{1,16})$~D', $ref, $m)) {
            return [];
        }
        $rows = Cache::remember('ra:osm:detail:'.$m[1].':'.$m[2], 600, fn () => $this->query('[out:json][timeout:6];'.$m[1].'('.$m[2].');out center;'));
        foreach ($rows as $row) {
            if (($row['type'] ?? null) !== $m[1] || (string) ($row['id'] ?? '') !== $m[2]) {
                continue;
            }
            $p = $row['center'] ?? $row;
            if (! isset($p['lat'],$p['lon']) || 111200 * hypot($lat - $p['lat'], ($lon - $p['lon']) * cos(deg2rad($lat))) > 150) {
                continue;
            }
            $tags = $row['tags'] ?? [];

            return [['name' => $tags['name:ru'] ?? $tags['name'] ?? $tags['brand'] ?? null] + PlaceInfo::read($tags, $row)];
        }

        return [];
    }

    public function nearby(float $lat, float $lon): array
    {
        $at = round($lat, 6).','.round($lon, 6);
        $list = $this->query('[out:json][timeout:10];(nwr(around:45,'.$at.')[~"^(amenity|shop|tourism|leisure|building|office)$"~"."];);out center 80;');
        $found = [];
        foreach ($list as $row) {
            $tags = $row['tags'] ?? [];
            $p = $row['center'] ?? $row;
            if (! isset($p['lat'],$p['lon'])) {
                continue;
            }
            $dist = 111200 * hypot($p['lat'] - $lat, ($p['lon'] - $lon) * cos(deg2rad($lat)));
            if ($dist > 75) {
                continue;
            }
            $kind = match (true) {
                ($tags['amenity'] ?? '') === 'fuel' => 'АЗС',isset($tags['shop']) => 'Магазин',in_array($tags['tourism'] ?? '', ['hotel', 'motel', 'hostel']) => 'Отель',isset($tags['building']) => 'Здание',default => 'Место'
            };
            $info = PlaceInfo::read($tags, $row);
            $found[] = ['name' => mb_substr($tags['name:ru'] ?? $tags['name'] ?? $tags['brand'] ?? ($info['address'] ?: $kind), 0, 140), 'kind' => $kind, 'distance' => round($dist), 'lat' => $p['lat'], 'lon' => $p['lon']] + $info;
        }

        return collect($found)->sortBy('distance')->take(5)->values()->all();
    }

    private function simplify(array $line, int $depth = 0): array
    {
        if (count($line) < 3 || $depth > 32) {
            return $line;
        }
        $a = $line[0];
        $b = end($line);
        $scale = cos(deg2rad(($a[0] + $b[0]) / 2));
        $dx = ($b[1] - $a[1]) * $scale;
        $dy = $b[0] - $a[0];
        $length2 = max(1e-14, $dx * $dx + $dy * $dy);
        $max = 0;
        foreach ($line as $i => $p) {
            $x = ($p[1] - $a[1]) * $scale;
            $y = $p[0] - $a[0];
            $u = min(1, max(0, ($x * $dx + $y * $dy) / $length2));
            $dist = hypot($x - $u * $dx, $y - $u * $dy) * 111200;
            if ($dist > $max) {
                $max = $dist;
                $split = $i;
            }
        }
        if ($max < 30) {
            return [$a, $b];
        }
        $left = $this->simplify(array_slice($line, 0, $split + 1), $depth + 1);
        array_pop($left);

        return array_merge($left, $this->simplify(array_slice($line, $split), $depth + 1));
    }

    private function distance(array $a, array $b): float
    {
        return 111.2 * hypot($a[0] - $b[0], ($a[1] - $b[1]) * cos(deg2rad($a[0])));
    }
}
