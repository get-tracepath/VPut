<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

final class TollMonitor
{
    public function check(): string
    {
        $road = DB::table('toll_roads')->where('status', '!=', 'manual')->firstOrFail();
        $docs = json_decode(file_get_contents(resource_path('roadai/m11.json')), true);
        $status = 'ok';
        try {
            $get = fn ($url) => Http::withoutRedirecting()->connectTimeout(4)->timeout(15)->get($url)->throw()->body();
            $html = $get('https://m11-neva.ru/documentation/');
            $dom = new \DOMDocument;
            @$dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET);
            $links = (new \DOMXPath($dom))->query('//a[.//h2[contains(.,"Действующие тарифы")] and not(ancestor::div[button[contains(.,"Архив")]])]');
            if (! $links->length) {
                throw new \RuntimeException;
            }
            $known = array_column($docs, 'source');
            $published = [];
            foreach ($links as $link) {
                $url = 'https://m11-neva.ru'.$link->getAttribute('href');
                $published[] = $url;
                if (! in_array($url, $known, true)) {
                    $status = 'changed';
                }
            }
            foreach ($docs as $doc) {
                if ($doc['start'] < '2027-01-11' && now('Europe/Moscow')->subHour()->toDateString() > ($doc['start'] === '2027-01-01' ? '2027-01-10' : '2026-12-31')) {
                    continue;
                }
                if (! in_array($doc['source'], $published, true) || hash('sha256', $get($doc['source'])) !== $doc['sha256']) {
                    $status = 'changed';
                    break;
                }
            }
        } catch (\Throwable) {
            $status = 'failed';
        }
        DB::table('toll_roads')->where('id', $road->id)->update(['status' => $status, 'checked_at' => now()]);
        $note = match ($status) {
            'ok' => 'Документы СЗКК совпадают с загруженными тарифами.',
            'changed' => 'Изменились документы СЗКК. Проверьте новую редакцию перед публикацией.',
            default => 'Не удалось проверить документы СЗКК. Проверьте соединение и источник.',
        };
        DB::table('toll_updates')->insert(['road_id' => $road->id, 'note' => $note]);

        return $status;
    }
}
