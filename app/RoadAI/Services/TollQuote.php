<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class TollQuote
{
    // TollGuru accepts Google encoded polylines at five decimal places.
    private function encode(array $line): string
    {
        $previous = [0, 0];
        $polyline = '';
        foreach ($line as $point) {
            foreach ([0, 1] as $axis) {
                $value = (int) round($point[$axis] * 100000);
                $delta = $value - $previous[$axis];
                $previous[$axis] = $value;
                $bits = $delta < 0 ? ~($delta << 1) : $delta << 1;
                while ($bits >= 32) {
                    $polyline .= chr((($bits & 31) | 32) + 63);
                    $bits >>= 5;
                }
                $polyline .= chr($bits + 63);
            }
        }

        return $polyline;
    }

    public function estimate(array $route): ?float
    {
        $key = config('navigation.tollguru');
        if (blank($key) || count($route['line'] ?? []) < 2) {
            return null;
        }
        $payload = ['polyline' => $this->encode($route['line']), 'vehicle' => ['type' => '2AxlesAuto']];
        if ($route['provider'] === 'OSRM') {
            $payload['mapProvider'] = 'osm';
        } elseif ($route['provider'] === 'TomTom') {
            $payload['mapProvider'] = 'tomtom';
        }
        $cache = 'ra:toll:'.hash('sha256', serialize($payload));
        try {
            return Cache::remember($cache, 900, function () use ($key, $payload) {
                if (! ApiQuota::reserve('tollguru', config('navigation.toll_daily_limit'))) {
                    return null;
                }
                $data = Http::acceptJson()->withHeaders(['x-api-key' => $key])
                    ->withoutRedirecting()->connectTimeout(2)->timeout(6)
                    ->post('https://apis.tollguru.com/toll/v2/complete-polyline-from-mapping-service', $payload)
                    ->throw()->json();
                if (($data['status'] ?? '') !== 'OK' || ($data['summary']['currency'] ?? '') !== 'RUB') {
                    return null;
                }
                $cash = $data['route']['costs']['cash'] ?? null;

                return is_numeric($cash) && $cash >= 0.01 && $cash <= 1000000 ? round($cash, 2) : null;
            });
        } catch (\Throwable) {
            return null;
        }
    }
}
