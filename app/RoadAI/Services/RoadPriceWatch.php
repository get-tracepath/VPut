<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

final class RoadPriceWatch
{
    public const MROAD = 'https://m-road.ru/tariffs/';

    public const CALCULATOR = 'https://www.russianhighways.ru/for_drivers/calculation/';

    public static function data(string $name): array
    {
        return json_decode(file_get_contents(resource_path("roadai/toll-$name.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function tables(string $html): array
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
        $xpath = new \DOMXPath($dom);
        $tables = [];
        foreach ($xpath->query('//table[.//*[contains(@class,"table__price-base") or contains(@class,"table_v2__price--base")]]') as $table) {
            $tables[] = preg_replace('/\s+/u', ' ', trim($table->textContent));
        }
        $get = function ($selector) use ($xpath) {
            $values = [];
            foreach ($xpath->query($selector) as $cell) {
                $values[] = (int) trim($cell->textContent);
            }

            return $values;
        };
        $bagration = $get('//td[contains(@class,"table_v2__price--base")]/span');
        $odintsovo = $get('//span[contains(@class,"table__price-base")]');
        if (count($odintsovo) !== 112 || count($bagration) !== 8 || count($tables) !== 8) {
            throw new \RuntimeException('Изменился формат таблиц оператора.');
        }

        return ['digest' => hash('sha256', implode('|', $tables)), 'bagration' => array_column(array_chunk($bagration, 2), 0),
            'odintsovo' => array_chunk(array_chunk($odintsovo, 4), 7)];
    }

    public function check(): array
    {
        try {
            $page = Http::withoutRedirecting()->timeout(20)->get(self::MROAD)->throw()->body();
            $mroad = self::tables($page) === self::data('mroad') ? 'ok' : 'changed';
        } catch (\Throwable) {
            $mroad = 'failed';
        }
        Cache::put('toll:mroad', $mroad, now()->addHours(36));
        $fresh = [];
        try {
            $result = Process::path(base_path())->timeout(1200)->run(['node', 'scripts/check-road-prices.mjs']);
            if ($result->successful()) {
                $fresh = json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR)['prices'] ?? [];
            }
        } catch (\Throwable) {
            // A missing browser must not silently certify the saved observations.
        }
        $changed = $missing = $observed = [];
        $verified = [];
        foreach (self::data('samples')['prices'] as $key => $old) {
            $new = $fresh[$key] ?? null;
            if (! $new || ! isset($new['at'], $new['rub'], $new['order'], $new['period'], $new['zone'])) {
                $missing[] = $key;
            } elseif (array_diff_assoc(array_intersect_key($old, array_flip(['rub', 'order', 'zone', 'period', 'from', 'to'])), $new)) {
                $changed[] = $key;
                $observed[$key] = $new['rub'];
            } else {
                $verified[$key] = $new['at'];
            }
        }
        $report = compact('mroad', 'changed', 'missing', 'verified', 'observed') + ['checked' => now()->toDateTimeString()];
        Cache::put('toll:report', $report, now()->addHours(36));

        return $report;
    }
}
