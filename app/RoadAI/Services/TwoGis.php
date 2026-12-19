<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class TwoGis
{
    private const CATEGORIES = ['АЗС' => 'АЗС', 'Магазины' => 'магазин', 'Магазин' => 'магазин', 'Еда' => 'кафе', 'Отели' => 'гостиница', 'Отель' => 'гостиница', 'Курорты' => 'база отдыха'];

    public function find(float $lat, float $lon, string $kind): array
    {
        $key = config('roadplaces.key');
        if (! filled($key)) {
            throw ValidationException::withMessages(['directory' => 'Справочник 2ГИС не подключён.']);
        }
        $limit = config('roadplaces.daily');
        if ($limit < 1 || ! RateLimiter::attempt('ra:gis:'.now()->format('Ymd'), $limit, fn () => true, 86400)) {
            throw ValidationException::withMessages(['directory' => 'Дневной лимит справочника RoadAI исчерпан.']);
        }
        $fields = 'items.point,items.rubrics,items.schedule,items.reviews,items.attribute_groups';
        if (config('roadplaces.contacts')) {
            $fields .= ',items.contact_groups';
        }
        $query = ['key' => $key, 'point' => round($lon, 6).','.round($lat, 6), 'radius' => 150, 'page_size' => 8, 'sort' => 'distance', 'type' => 'branch', 'fields' => $fields];
        if (isset(self::CATEGORIES[$kind])) {
            $query['q'] = self::CATEGORIES[$kind];
        }
        $response = Http::acceptJson()->connectTimeout(3)->timeout(8)->withoutRedirecting()->get('https://catalog.api.2gis.com/3.0/items', $query);
        $data = $response->json();
        $code = $response->successful() ? (int) ($data['meta']['code'] ?? 0) : $response->status();
        if ($code === 404 && isset($data['meta'])) {
            return [];
        }
        if ($code !== 200 || ! is_array($data['result']['items'] ?? null)) {
            logger()->warning('RoadAI 2GIS', ['status' => $code]);
            throw ValidationException::withMessages(['directory' => match ($code) {
                403,401 => '2ГИС не разрешил запрос. Проверьте ключ и доступ к полям.',
                429 => 'Лимит запросов 2ГИС исчерпан.',
                default => 'Справочник временно недоступен. Попробуйте позже.'
            }]);
        }
        $list = [];
        foreach (array_slice($data['result']['items'], 0, 8) as $item) {
            $p = $item['point'] ?? null;
            if (! isset($item['name']) || ! is_numeric($p['lat'] ?? null) || ! is_numeric($p['lon'] ?? null)) {
                continue;
            }
            $distance = (int) round(111200 * hypot($lat - $p['lat'], ($lon - $p['lon']) * cos(deg2rad($lat))));
            if ($distance > 150) {
                continue;
            }
            $list[] = $this->card($item) + compact('distance');
        }

        return collect($list)->sortBy('distance')->values()->all();
    }

    private function card(array $item): array
    {
        $schedule = [];
        foreach (['Mon' => 'Пн', 'Tue' => 'Вт', 'Wed' => 'Ср', 'Thu' => 'Чт', 'Fri' => 'Пт', 'Sat' => 'Сб', 'Sun' => 'Вс'] as $day => $title) {
            $times = [];
            foreach ($item['schedule'][$day]['working_hours'] ?? [] as $shift) {
                if (isset($shift['from'],$shift['to'])) {
                    $times[] = $shift['from'].'–'.$shift['to'];
                }
            }
            if ($times) {
                $schedule[implode(', ', $times)][] = $title;
            }
        }
        $hours = [];
        foreach ($schedule as $time => $days) {
            $hours[] = (count($days) === 7 ? 'Ежедневно' : implode(', ', $days)).' · '.$time;
        }
        $contacts = [];
        if (config('roadplaces.contacts')) {
            foreach ($item['contact_groups'] ?? [] as $group) {
                foreach ($group['contacts'] ?? [] as $c) {
                    $type = $c['type'] ?? '';
                    if ($type === 'phone' && isset($c['value'])) {
                        $contacts[] = ['type' => 'phone', 'value' => mb_substr($c['value'], 0, 50)];
                    }
                    if (in_array($type, ['website', 'url', 'site'], true)) {
                        $url = $c['url'] ?? $c['value'] ?? '';
                        if (filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['https', 'http'], true)) {
                            $contacts[] = ['type' => 'site', 'value' => $url];
                        }
                    }
                }
            }
        }
        $services = [];
        $fuels = [];
        foreach ($item['attribute_groups'] ?? [] as $group) {
            foreach ($group['attributes'] ?? [] as $a) {
                $label = mb_substr(trim($a['name'] ?? ''), 0, 100);
                if (! $label) {
                    continue;
                }
                if (preg_match('/^(?:АИ[ -]?(?:80|92|95|98|100)|ДТ|Дизель(?:ное топливо)?|Метан|Пропан|Газ|А[ -]?\d{2,3})(?:$|\s)/ui', $label)) {
                    $fuels[] = $label;
                } else {
                    $services[] = $label;
                }
            }
        }
        $r = $item['reviews'] ?? [];
        $score = $r['general_rating'] ?? $r['rating'] ?? null;
        $rating = is_numeric($score) && $score > 0 && $score <= 5 ? round($score, 2) : null;
        $count = $r['general_review_count'] ?? $r['review_count'] ?? null;

        return ['name' => mb_substr($item['name'], 0, 180), 'address' => $item['address_name'] ?? null, 'category' => $item['rubrics'][0]['name'] ?? null, 'rating' => $rating, 'count' => is_numeric($count) ? (int) $count : null,
            'hours' => $hours, 'contacts' => array_slice($contacts, 0, 6), 'services' => array_slice(array_values(array_unique($services)),0,40), 'fuels' => array_values(array_unique($fuels))];
    }
}
