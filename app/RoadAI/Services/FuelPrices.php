<?php

namespace App\RoadAI\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class FuelPrices
{
    private const SOURCE = 'https://wherefuel.ru/news/ceny';

    public const REGIONS = [
        'ru' => 'Россия (выборка АЗС)',
        'tyumen' => 'Тюмень',
        'ekaterinburg' => 'Екатеринбург',
        'chelyabinsk' => 'Челябинск',
        'perm' => 'Пермь',
        'moskva' => 'Москва',
    ];

    /** Assistant reads existing quotes only; no extra scraping on chat requests. */
    public function cachedForCity(string $city): ?array
    {
        $region = array_search($city, self::REGIONS, true) ?: 'ru';
        $value = Cache::get('vput:fuel:v1:'.$region);
        if (! is_array($value) || ($value['date'] ?? '') < today()->subDays(7)->toDateString() || ($value['date'] ?? '') > today()->toDateString() || empty($value['prices'])) {
            return null;
        }

        return ['region' => self::REGIONS[$region], 'source' => 'ГдеТопливо · средняя по наблюдаемым АЗС', 'date' => $value['date'], 'prices' => $value['prices']];
    }

    public function quote(string $region): array
    {
        $urls = [self::SOURCE];
        if ($region !== 'ru') {
            $urls = [
                'https://wherefuel.ru/city/'.rawurlencode(self::REGIONS[$region]).'/prices',
                self::SOURCE.'/'.$region,
            ];
        }
        $key = 'vput:fuel:v1:'.$region;
        $last = Cache::get($key);
        if (! Cache::has($key.':checked')) {
            foreach ($urls as $url) {
                try {
                    $response = Http::accept('text/html')->connectTimeout(2)->timeout(4)->withoutRedirecting()->get($url);
                    if (! $response->successful() || strlen($response->body()) > 2_000_000) {
                        continue;
                    }
                    $parsed = self::parse($response->body());
                    if ($parsed && $parsed['date'] >= ($last['date'] ?? '')) {
                        $last = $parsed + ['url' => $url];
                        Cache::put($key, $last, now()->addDays(7));
                        Cache::put($key.':checked', true, now()->addHours(6));
                        break;
                    }
                } catch (\Illuminate\Http\Client\ConnectionException $e) {
                    logger()->notice('VPut fuel source unavailable', ['type' => $e::class]);
                }
            }
            Cache::add($key.':checked', true, now()->addMinute());
        }
        $valid = $last && $last['date'] >= today()->subDays(7)->toDateString();

        return [
            'region' => self::REGIONS[$region],
            'source' => 'ГдеТопливо · средняя по наблюдаемым АЗС',
            'url' => $last['url'] ?? end($urls),
            'date' => $valid ? $last['date'] : null,
            'prices' => $valid ? $last['prices'] : (object) [],
            'stale' => $valid && $last['date'] < today()->subDays(2)->toDateString(),
        ];
    }

    /** Read only the published table of average prices and its observation date. */
    public static function parse(string $html): ?array
    {
        $doc = new DOMDocument;
        if (! @$doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return null;
        }
        $xpath = new DOMXPath($doc);
        $body = $xpath->query('//body')->item(0);
        if (! $body || ! preg_match('/(*UCP)(?:Данные\s+проверены|Последняя\s+проверка\s+цен\s*[—–:-])\s+(\d{1,2})\s+([а-яё]+)\s+(\d{4})/iu', $body->textContent, $date)) {
            return null;
        }
        $months = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
        $month = array_search(mb_strtolower($date[2]), $months, true);
        if ($month === false || ! checkdate($month + 1, (int) $date[1], (int) $date[3])) {
            return null;
        }
        $day = sprintf('%04d-%02d-%02d', $date[3], $month + 1, $date[1]);
        if ($day > today()->toDateString() || $day < today()->subDays(7)->toDateString()) {
            return null;
        }
        foreach ($xpath->query('//table') as $table) {
            $header = $xpath->query('.//tr[1]', $table)->item(0);
            if (! $header) {
                continue;
            }
            $columns = $xpath->query('./th|./td', $header);
            if (! preg_match('/^(Марка|Топливо)$/u', trim($columns->item(0)?->textContent ?? ''))) {
                continue;
            }
            $average = null;
            foreach ($columns as $i => $column) {
                if (preg_match('/(*UCP)^Средняя(?:\s*,?\s*₽\/л)?$/u', trim($column->textContent))) {
                    $average = $i;
                    break;
                }
            }
            if ($average === null) {
                continue;
            }
            $prices = [];
            foreach ($xpath->query('.//tr', $table) as $row) {
                $cells = $xpath->query('./th|./td', $row);
                if ($cells->length <= $average) {
                    continue;
                }
                $grade = match (trim($cells->item(0)->textContent)) {
                    'АИ-92' => '92',
                    'АИ-95' => '95',
                    'АИ-98' => '98',
                    'АИ-100' => '100',
                    'ДТ' => 'diesel',
                    default => null,
                };
                if ($grade && preg_match('/(*UCP)^\s*(\d{1,3}[,.]\d{2})\s*(?:₽(?:\/л)?)?\s*$/u', $cells->item($average)->textContent, $price)) {
                    $value = (float) str_replace(',', '.', $price[1]);
                    if ($value > 0 && $value <= 500) {
                        $prices[$grade] = $value;
                    }
                }
            }
            if ($prices) {
                return ['date' => $day, 'prices' => $prices];
            }
        }

        return null;
    }
}

