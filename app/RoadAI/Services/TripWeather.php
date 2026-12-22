<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class TripWeather
{
    public function current(array $point): ?array
    {
        $lat = round($point['lat'], 2);
        $lon = round($point['lon'], 2);
        try {
            return Cache::remember("road:weather:v2:$lat:$lon", 600, function () use ($lat, $lon) {
                $q = ['latitude' => $lat, 'longitude' => $lon, 'current' => 'temperature_2m,weather_code,wind_speed_10m', 'timeformat' => 'unixtime', 'daily' => 'temperature_2m_min,temperature_2m_max,precipitation_probability_max,weather_code', 'forecast_days' => 7, 'timezone' => 'auto'];
                if (config('roadclub.weather_key')) {
                    $q['apikey'] = config('roadclub.weather_key');
                }
                $data = Http::connectTimeout(2)->timeout(3)->get(config('roadclub.weather'), $q)->throw()->json();
                $v = $data['current'] ?? [];
                if (! is_numeric($v['temperature_2m'] ?? null) || abs(time() - (int) ($v['time'] ?? 0)) > 3600) {
                    return null;
                }
                $code = (int) ($v['weather_code'] ?? -1);
                $sky = match (true) {
                    $code < 0 => '', $code === 0 => 'ясно',$code <= 3 => 'облачно',$code <= 48 => 'туман',$code >= 95 => 'гроза',($code >= 71 && $code <= 77) || $code >= 85 => 'снег',default => 'осадки'
                };

                $out = ['temp' => (float) $v['temperature_2m'], 'sky' => $sky, 'utc' => gmdate('H:i', $v['time'])];
                if (is_numeric($v['wind_speed_10m'] ?? null)) {
                    $out['wind_kmh'] = (float) $v['wind_speed_10m'];
                }
                $daily = $data['daily'] ?? [];
                $forecast = [];
                foreach (array_slice((array) ($daily['time'] ?? []), 0, 7) as $i => $time) {
                    if (! is_numeric($time) || ! is_numeric($daily['temperature_2m_min'][$i] ?? null) || ! is_numeric($daily['temperature_2m_max'][$i] ?? null)) {
                        continue;
                    }
                    $forecast[] = ['date' => gmdate('Y-m-d', (int) $time + (int) ($data['utc_offset_seconds'] ?? 0)), 'min_c' => (float) $daily['temperature_2m_min'][$i], 'max_c' => (float) $daily['temperature_2m_max'][$i], 'precipitation_probability' => $daily['precipitation_probability_max'][$i] ?? null, 'weather_code' => $daily['weather_code'][$i] ?? null];
                }
                if ($forecast) {
                    $out['forecast'] = $forecast;
                }

                return $out;
            });
        } catch (\Throwable) {
            return null;
        }
    }

    public function context(array $d, string $city, string $prompt, bool $includeWeather = true): array
    {
        $pair = CityPair::contextPair($prompt);
        $towns = config('roadai.cities') + json_decode(file_get_contents(resource_path('roadai/cities.json')), true);
        $origin = $pair[0] ?? null;
        if (! $origin && isset($d['lat'],$d['lon'])) {
            $origin = ['lat' => round($d['lat'], 2), 'lon' => round($d['lon'], 2), 'name' => 'Моё местоположение'];
        }
        if (! $origin && isset($towns[$city])) {
            $origin = ['lat' => $towns[$city][0], 'lon' => $towns[$city][1], 'name' => $city];
        }
        $date = now(config('roadclub.zone'));
        $season = ['зима', 'весна', 'лето', 'осень'][((int) floor($date->month / 3) + (($origin['lat'] ?? 1) < 0 ? 2 : 0)) % 4];
        if (! $includeWeather) {
            return compact('season', 'origin') + ['date' => $date->toDateString()];
        }
        $places = [];
        if ($origin) {
            $places[] = $origin;
        }
        if (isset($pair[1])) {
            $places[] = $pair[1];
        } elseif (preg_match('/гор(ы|ах|ам|ный)|лыж|снегу/ui', $prompt)) {
            $places[] = ['lat' => 43.68, 'lon' => 40.20, 'name' => 'Красная Поляна'];
            $places[] = ['lat' => 43.59, 'lon' => 39.72, 'name' => 'Сочи'];
        } else {
            foreach ($towns as $name => $xy) {
                if ($name !== ($origin['name'] ?? '') && preg_match('~(?<!\p{L})'.preg_quote($name, '~').'(?!\p{L})~iu', $prompt)) {
                    $places[] = ['lat' => $xy[0], 'lon' => $xy[1], 'name' => $name];
                    break;
                }
            }
        }
        $weather = [];
        foreach ($places as $point) {
            $weather[$point['name']] = $this->current($point);
        }

        return compact('season', 'origin', 'weather') + ['date' => $date->toDateString()];
    }

    public function enrich(array $answer, array $ctx): array
    {
        $forecast = $ctx['weather'];
        if ($answer['points']) {
            foreach ([$answer['points'][0], end($answer['points'])] as $point) {
                if (! array_key_exists($point['name'], $forecast)) {
                    $forecast[$point['name']] = $this->current($point);
                }
            }
        }
        $rows = [];
        if (! isset($answer['failure']) && ! empty($answer['points']) && ($answer['source'] ?? '') === 'RoadAI') {
            $v = $forecast[end($answer['points'])['name']] ?? null;
            $answer['answer'] .= ' Сейчас '.$ctx['season'].' в точке старта.';
            if ($v) {
                $answer['answer'] .= match (true) {
                    $v['temp'] < 0 => ' В пункте назначения мороз. Возьмите тёплую одежду и проверьте состояние дороги перед выездом.',
                    $v['temp'] >= 30 => ' В пункте назначения жарко. Запланируйте остановки и возьмите воду.',
                    in_array($v['sky'], ['гроза', 'осадки', 'снег', 'туман']) => ' Учитывайте видимость на дороге и заложите дополнительное время.',
                    default => ' Проверьте прогноз ещё раз ближе к выезду.'
                };
            }
        }
        foreach ($forecast as $place => $v) {
            $rows[] = $place.' · '.($v ? (($v['temp'] > 0 ? '+' : '').$v['temp'].' °C, '.$v['sky'].' · '.$v['utc'].' UTC') : 'нет свежих данных');
        }
        if ($rows) {
            $answer['answer'] .= "\n\nСейчас · Open-Meteo\n".implode("\n",$rows);
        }

        return $answer;
    }
}
