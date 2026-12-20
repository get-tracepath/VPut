<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class TrafficEvents
{
    /** Read current incidents in a bounded viewport, never an entire country. */
    public function nearby(array $bounds): array
    {
        $key = config('navigation.tomtom');
        if (! filled($key)) {
            throw new \DomainException('Дорожные события: ключ TomTom не подключён.');
        }
        $box = implode(',', array_map(fn ($v) => round($v, 3), $bounds));

        return Cache::remember('vput:traffic-events:'.hash('sha256', $box), 60, function () use ($key, $box) {
            if (! ApiQuota::reserve('tomtom', (int) config('navigation.tomtom_daily_limit', 200))) {
                throw new \DomainException('Дневной лимит дорожных событий исчерпан.');
            }
            $data = Http::acceptJson()->connectTimeout(3)->timeout(7)->withoutRedirecting()
                ->get('https://api.tomtom.com/traffic/services/5/incidentDetails', [
                    'key' => $key, 'bbox' => $box, 'language' => 'ru-RU', 'timeValidityFilter' => 'present',
                    'fields' => '{incidents{geometry{type,coordinates},properties{iconCategory,events{description},delay}}}',
                ])->throw()->json('incidents');
            if (! is_array($data)) {
                throw new \RuntimeException('Incomplete traffic response');
            }
            $labels = [1 => 'ДТП', 2 => 'Туман', 3 => 'Опасность', 4 => 'Дождь', 5 => 'Гололёд', 6 => 'Пробка', 7 => 'Полоса закрыта', 8 => 'Дорога закрыта', 9 => 'Дорожные работы', 10 => 'Ветер', 11 => 'Подтопление', 12 => 'Объезд', 14 => 'Неисправный автомобиль'];
            $items = [];
            foreach (array_slice($data, 0, 250) as $row) {
                $geometry = $row['geometry'] ?? [];
                $point = ($geometry['type'] ?? null) === 'Point' ? ($geometry['coordinates'] ?? []) : ($geometry['coordinates'][0] ?? []);
                if (! is_numeric($point[0] ?? null) || ! is_numeric($point[1] ?? null) || abs($point[0]) > 180 || abs($point[1]) > 85) {
                    continue;
                }
                $properties = $row['properties'] ?? [];
                $code = (int) ($properties['iconCategory'] ?? 0);
                $items[] = ['lon' => (float) $point[0], 'lat' => (float) $point[1], 'title' => $labels[$code] ?? 'Дорожное событие',
                    'description' => mb_substr((string) ($properties['events'][0]['description'] ?? ''), 0, 300),
                    'delay' => is_numeric($properties['delay'] ?? null) ? (int) ceil(max(0, $properties['delay']) / 60) : null,
                    'category' => $code];
            }

            return $items;
        });
    }
}
