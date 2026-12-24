<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class TwoGisRouting
{
    private static function key(): string
    {
        return (string) (config('navigation.gis_key') ?: config('roadplaces.key'));
    }

    public static function configured(): bool
    {
        return config('navigation.gis_enabled') && filled(self::key());
    }

    public static function eligible(array $points): bool
    {
        if (! self::configured() || count($points) < 2 || count($points) > 10) {
            return false;
        }
        // A straight-line lower bound avoids spending demo requests on routes
        // already longer than the provider's contractual limit.
        $limit = (float) config('navigation.gis_max_km', 50);
        if ($limit <= 0) {
            return true;
        }
        $distance = 0.0;
        for ($i = 1; $i < count($points); $i++) {
            $a = $points[$i - 1];
            $b = $points[$i];
            $lat = deg2rad($b['lat'] - $a['lat']);
            $lon = deg2rad($b['lon'] - $a['lon']);
            $h = sin($lat / 2) ** 2 + cos(deg2rad($a['lat'])) * cos(deg2rad($b['lat'])) * sin($lon / 2) ** 2;
            $distance += 12742 * asin(sqrt(min(1, max(0, $h))));
        }

        return $distance <= $limit;
    }

    public function routes(array $points, bool $avoid): array
    {
        $cooldown = 'vput:gis:routing:cooldown:'.hash('sha256', self::key());
        if (Cache::has($cooldown) || ! ApiQuota::reserve('2gis_routing', (int) config('navigation.gis_daily_limit', 25))) {
            return [];
        }
        $last = count($points) - 1;
        $waypoints = [];
        foreach (array_values($points) as $i => $p) {
            $waypoint = ['type' => $i === 0 || $i === $last ? 'stop' : 'pref', 'lat' => round($p['lat'], 6), 'lon' => round($p['lon'], 6)];
            if ($i === 0) {
                $waypoint['start'] = true;
            }
            $waypoints[] = $waypoint;
        }
        $body = [
            'points' => $waypoints,
            'transport' => 'driving',
            'route_mode' => 'fastest',
            'traffic_mode' => 'jam',
            'output' => 'detailed',
            'locale' => 'ru',
            'alternative' => 1,
            'need_payment_info' => true,
        ];
        if ($avoid) {
            $body['hard_filters'] = ['toll_road'];
        }
        try {
            $response = Http::acceptJson()->connectTimeout(2)->timeout(6)->withoutRedirecting()
                ->post('https://routing.api.2gis.com/routing/7.0.0/global?key='.rawurlencode(self::key()), $body);
            if (in_array($response->status(), [401, 403, 429], true) || $response->serverError()) {
                Cache::put($cooldown, true, 120);
            }
            $data = $response->throw()->json();
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Cache::put($cooldown, true, 30);
            throw $e;
        }
        if (($data['status'] ?? null) !== 'OK' || ! is_array($data['result'] ?? null)) {
            return [];
        }

        $routes = [];
        foreach (array_slice($data['result'], 0, 3) as $row) {
            if (! is_numeric($row['total_distance'] ?? null) || ! is_numeric($row['total_duration'] ?? null)) {
                continue;
            }
            $line = [];
            foreach ($row['maneuvers'] ?? [] as $maneuver) {
                foreach ($maneuver['outcoming_path']['geometry'] ?? [] as $segment) {
                    $part = self::line($segment['selection'] ?? '');
                    if (! $part) {
                        continue 3;
                    }
                    foreach ($part as $xy) {
                        if (! $line || end($line) !== $xy) {
                            $line[] = $xy;
                        }
                    }
                    if (count($line) > 100000) {
                        continue 3;
                    }
                }
            }
            if (count($line) < 2) {
                continue;
            }
            $routes[] = ['line' => $line, 'meters' => (float) $row['total_distance'], 'seconds' => (float) $row['total_duration'],
                'toll_rub' => self::toll($row['total_payments'] ?? null)];
        }

        return $routes;
    }

    private static function toll(mixed $payments): ?float
    {
        if (! is_array($payments) || ! $payments) {
            return null;
        }
        $kopecks = 0;
        foreach ($payments as $payment) {
            $cost = $payment['cost'] ?? null;
            if (($payment['currency'] ?? null) !== 'RUB' || ! is_numeric($cost)
                || ! is_finite((float) $cost) || $cost < 0 || $cost > 1000000) {
                return null;
            }
            $kopecks += (int) round($cost * 100);
        }

        return $kopecks <= 100000000 ? $kopecks / 100 : null;
    }

    /** WKT uses longitude, latitude and optionally elevation; VPut uses latitude, longitude. */
    private static function line($wkt): array
    {
        if (! is_string($wkt) || strlen($wkt) > 4000000 || ! preg_match('/^LINESTRING(?:\s+Z)?\s*\(([^()]*)\)$/iD', trim($wkt), $match)) {
            return [];
        }
        $points = [];
        foreach (explode(',', $match[1]) as $raw) {
            $values = preg_split('/\s+/', trim($raw));
            if (count($values) < 2 || count($values) > 3 || ! is_numeric($values[0]) || ! is_numeric($values[1]) || (isset($values[2]) && ! is_numeric($values[2]))) {
                return [];
            }
            $lat = (float) $values[1];
            $lon = (float) $values[0];
            if (! is_finite($lat) || ! is_finite($lon) || abs($lat) > 90 || abs($lon) > 180) {
                return [];
            }
            $points[] = [$lat, $lon];
        }

        return count($points) >= 2 ? $points : [];
    }
}

