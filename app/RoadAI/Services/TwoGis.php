<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class TwoGis
{
    private const CATEGORIES = ['АЗС' => 'АЗС', 'Магазины' => 'магазин', 'Магазин' => 'магазин', 'Еда' => 'кафе', 'Отели' => 'гостиница', 'Отель' => 'гостиница', 'Курорты' => 'база отдыха'];

    public function find(float $lat, float $lon, string $kind): array
    {
        $fields = 'items.point,items.full_address_name,items.rubrics,items.schedule,items.reviews,items.attribute_groups,items.flags,items.description';
        if (config('roadplaces.contacts')) {
            $fields .= ',items.contact_groups';
        }
        $query = ['point' => round($lon, 6).','.round($lat, 6), 'radius' => 150, 'page_size' => 8, 'sort' => 'distance', 'type' => 'branch', 'fields' => $fields];
        if (isset(self::CATEGORIES[$kind])) {
            $query['q'] = self::CATEGORIES[$kind];
        }
        $data = $this->request('items', $query);
        $list = [];
        foreach (array_slice($data, 0, 8) as $item) {
            $p = $item['point'] ?? null;
            if (! isset($item['name']) || ! is_numeric($p['lat'] ?? null) || ! is_numeric($p['lon'] ?? null)) {
                continue;
            }
            $distance = (int) round(111200 * hypot($lat - $p['lat'], ($lon - $p['lon']) * cos(deg2rad($lat))));
            if ($distance > 150) {
                continue;
            }
            $id = explode('_', (string) ($item['id'] ?? ''), 2)[0];
            $list[] = $this->card($item) + ['id' => preg_match('/^[0-9]{1,24}$/D', $id) ? $id : null, 'type' => 'branch', 'lat' => (float) $p['lat'], 'lon' => (float) $p['lon']] + compact('distance');
        }

        return collect($list)->sortBy('distance')->values()->all();
    }

    private function request(string $endpoint, array $query): array
    {
        $key = config('roadplaces.key');
        if (! filled($key)) {
            throw ValidationException::withMessages(['directory' => 'Справочник 2ГИС не подключён.']);
        }
        ksort($query);
        $ttl = max(0, min(300, (int) config('roadplaces.cache_seconds', 0)));
        $cacheKey = 'vput:gis:'.hash('sha256', $key.'|'.$endpoint.'|'.json_encode($query, JSON_THROW_ON_ERROR));
        if ($ttl && ($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }
        $limit = (int) config('roadplaces.daily');
        if (! ApiQuota::reserve('2gis', $limit)) {
            throw ValidationException::withMessages(['directory' => 'Дневной лимит справочника RoadAI исчерпан.']);
        }
        $response = Http::acceptJson()->connectTimeout(3)->timeout(8)->withoutRedirecting()->get('https://catalog.api.2gis.com/3.0/'.$endpoint, $query + ['key' => $key]);
        $data = $response->json();
        $code = $response->successful() ? (int) ($data['meta']['code'] ?? 0) : $response->status();
        if ($code === 404 && isset($data['meta'])) {
            return [];
        }
        // Demo keys may not allow all optional fields. Retry once with basic metadata.
        $basic = 'items.point,items.full_address_name';
        if ($code === 403 && isset($query['fields']) && $query['fields'] !== $basic && str_contains($query['fields'], 'items.schedule')) {
            $query['fields'] = $basic;

            return $this->request($endpoint, $query);
        }
        if ($code !== 200 || ! is_array($data['result']['items'] ?? null)) {
            logger()->warning('RoadAI 2GIS', ['status' => $code]);
            throw ValidationException::withMessages(['directory' => match ($code) {
                403,401 => '2ГИС не разрешил запрос. Проверьте ключ и доступ к полям.',
                429 => 'Лимит запросов 2ГИС исчерпан.',
                default => 'Справочник временно недоступен. Попробуйте позже.'
            }]);
        }
        if ($ttl) {
            Cache::put($cacheKey, $data['result']['items'], $ttl);
        }
        return $data['result']['items'];
    }

    public function mapItems(array $d): array
    {
        $fields = 'items.point,items.full_address_name,items.rubrics';
        $point = round($d['lon'], 6).','.round($d['lat'], 6);
        $query = ['fields' => $fields, 'page_size' => 10];
        if ($d['action'] === 'building') {
            $query += ['building_id' => $d['id'], 'type' => 'branch', 'search_type' => 'indoor'];
            $query['fields'] .= ',items.schedule,items.reviews,items.attribute_groups,items.flags,items.description';
            if (config('roadplaces.contacts')) {
                $query['fields'] .= ',items.contact_groups';
            }
            $items = $this->request('items', $query);
        } elseif ($d['action'] === 'suggest') {
            $items = $this->request('suggests', ['q' => $d['q'], 'location' => $point, 'suggest_type' => 'object', 'fields' => 'items.point,items.full_address_name', 'page_size' => 6]);
        } elseif ($d['action'] === 'search' && isset($d['bounds'])) {
            $b = $d['bounds'];
            $term = match (mb_strtolower(trim($d['q']))) {
                'заправка', 'заправки', 'автозаправки' => 'АЗС',
                'мойки' => 'автомойка',
                default => $d['q'],
            };
            $items = $this->request('items', $query + [
                'q' => $term, 'type' => 'branch', 'page' => $d['page'] ?? 1,
                'point1' => round($b['west'], 6).','.round($b['north'], 6),
                'point2' => round($b['east'], 6).','.round($b['south'], 6),
            ]);
        } elseif ($d['action'] === 'search') {
            $items = $this->request('items', $query + ['q' => $d['q'], 'location' => $point]);
        } else {
            $detailFields = $fields.',items.schedule,items.reviews,items.attribute_groups,items.flags,items.description';
            if (config('roadplaces.contacts')) {
                $detailFields .= ',items.contact_groups';
            }
            $items = isset($d['id']) ? $this->request('items/byid', ['id' => $d['id'], 'fields' => $detailFields]) : [];
            if (! $items) {
                $items = $this->request('items/geocode', array_merge($query, ['fields' => $detailFields]) + ['lon' => $d['lon'], 'lat' => $d['lat'], 'radius' => 40]);
            }
        }

        $result = [];
        foreach (array_slice($items, 0, 10) as $item) {
            $p = $item['point'] ?? [];
            if (! isset($item['name']) || ! is_numeric($p['lat'] ?? null) || ! is_numeric($p['lon'] ?? null)) {
                continue;
            }
            $id = explode('_', (string) ($item['id'] ?? ''), 2)[0];
            if (isset($b) && ($p['lon'] < $b['west'] || $p['lon'] > $b['east'] || $p['lat'] < $b['south'] || $p['lat'] > $b['north'])) {
                continue;
            }
            $result[] = array_merge($this->card($item), [
                'id' => preg_match('/^[0-9]{1,24}$/D', $id) ? $id : null,
                'type' => $item['type'] ?? '',
                'address' => $item['full_address_name'] ?? $item['address_name'] ?? null,
                'lat' => (float) $p['lat'],
                'lon' => (float) $p['lon'],
                'distance' => (int) round(111200 * hypot($d['lat'] - $p['lat'], ($d['lon'] - $p['lon']) * cos(deg2rad($d['lat'])))),
            ]);
        }

        return $result;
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

        return ['name' => mb_substr($item['name'], 0, 180), 'address' => $item['full_address_name'] ?? $item['address_name'] ?? null, 'category' => $item['rubrics'][0]['name'] ?? null, 'rating' => $rating, 'count' => is_numeric($count) ? (int) $count : null,
            'photo_available' => isset($item['flags']['photos']) && is_bool($item['flags']['photos']) ? $item['flags']['photos'] : null,
            'description' => is_string($item['description'] ?? null) ? mb_substr($item['description'], 0, 1000) : null,
            'rating_count' => is_numeric($r['general_review_count_with_stars'] ?? null) ? (int) $r['general_review_count_with_stars'] : null,
            'hours' => $hours, 'contacts' => array_slice($contacts, 0, 6), 'services' => array_slice(array_values(array_unique($services)),0,40), 'fuels' => array_values(array_unique($fuels))];
    }
}
