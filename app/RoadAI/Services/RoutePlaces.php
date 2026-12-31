<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\Cache;

final class RoutePlaces
{
    private const TERMS = ['АЗС' => 'АЗС', 'Еда' => 'кафе', 'Отели' => 'гостиница', 'Магазины' => 'магазин', 'Курорты' => 'база отдыха'];

    public function __construct(private TwoGis $gis, private Places $osm) {}

    public function search(array $route, array $categories, bool $accessible): array
    {
        $items = [];
        $remaining = $categories;
        // Only OSM currently supplies verified wheelchair tags and viewpoints.
        if (count($route['line']) >= 2 && ! $accessible && filled(config('roadplaces.key'))) {
            $lat = array_column($route['line'], 0);
            $lon = array_column($route['line'], 1);
            $pad = .012 / cos(deg2rad(max(abs(min($lat)), abs(max($lat)))));
            $bounds = ['west' => max(-180, min($lon) - $pad), 'east' => min(180, max($lon) + $pad),
                'south' => min($lat) - .012, 'north' => max($lat) + .012];
            $started = microtime(true);
            foreach ($categories as $i => $kind) {
                if (! isset(self::TERMS[$kind]) || microtime(true) - $started > 5) {
                    continue;
                }
                try {
                    $rows = $this->gis->mapItems(['action' => 'search', 'q' => self::TERMS[$kind],
                        'lat' => $lat[0], 'lon' => $lon[0], 'bounds' => $bounds]);
                } catch (\Exception) {
                    break;
                }
                $near = $this->osm->projectBranches($route, $kind, $rows);
                array_push($items, ...$near);
                // A full first page may omit other towns. Supplement it with OSM.
                if ($near && count($rows) < 10) {
                    unset($remaining[$i]);
                }
            }
        }
        $offline = false;
        $staleSince = null;
        if ($remaining) {
            [$extra, $offline, $staleSince] = $this->openPlaces($route, array_values($remaining), $accessible);
            array_push($items, ...$extra);
        }
        if (! $items && $offline) {
            return ['unavailable' => true];
        }

        $items = collect($items)->unique(fn ($p) => $p['kind'].'|'.$p['lat'].'|'.$p['lon'])->sortBy('progress')->values()->all();

        return [
            'items' => $items, 'offline' => $offline, 'accessible' => $accessible,
            'total_found' => count($items), 'partial_update' => $offline, 'stale_since' => $staleSince,
        ];
    }

    private function openPlaces(array $route, array $categories, bool $accessible): array
    {
        $hash = hash('sha256', serialize([$route['line'], $route['segmentKm'], $accessible]));
        $prefix = 'ra:osm:route:'.$hash.':';
        $all = array_keys(Places::FILTERS);
        sort($all);
        $key = $prefix.hash('sha256', serialize($categories));
        $allKey = $prefix.hash('sha256', serialize($all));
        $store = Cache::store('database');
        $saved = $store->get($key);
        $full = $key === $allKey ? null : $store->get($allKey);
        if ($full && (! $saved || $full['at'] > $saved['at'])) {
            $saved = ['at' => $full['at'], 'items' => array_values(array_filter($full['items'], fn ($p) => in_array($p['kind'], $categories, true)))];
        }
        if ($saved && $saved['at'] > now()->subMinutes(30)->timestamp) {
            return [$saved['items'], false, null];
        }
        try {
            $items = $this->osm->find($route, $categories, $accessible);
        } catch (\RuntimeException) {
            if ($saved) {
                return [$saved['items'], true, gmdate('c', $saved['at'])];
            }
            $route['snapshot'] = json_decode(file_get_contents(resource_path('roadai/ural.json')), true)['elements'];

            $archive = $this->osm->find($route, $categories, $accessible);

            return [$archive, true, $archive ? '2026-12-17' : null];
        }
        $store->put($key, ['at' => now()->timestamp, 'items' => $items], now()->addDays(7));

        return [$items, false, null];
    }
}
