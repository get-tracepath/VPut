<?php

namespace App\RoadAI\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

final class TollAtlas
{
    private const NAMES = [
        'm1' => 'М-1', 'm3' => 'М-3', 'm4' => 'М-4', 'm11' => 'М-11', 'm12' => 'М-12',
        'a113' => 'ЦКАД', 'zsd' => 'ЗСД', 'msd-n' => 'МСД север', 'msd-s' => 'МСД юг',
        'sam-togliatti' => 'Обход Тольятти', 'ufa-east-leave' => 'Восточный выезд из Уфы',
        'm1-nkd' => 'Обход Одинцова', 'm1-sdkp' => 'Проспект Багратиона',
        'msk-mytisсhi' => 'Мытищи — Пушкино', 'm4-a289' => 'А-289',
    ];

    private array $pairs = [];

    private array $samples;

    private array $report;

    private array $tables;

    public function __construct()
    {
        $this->samples = RoadPriceWatch::data('samples')['prices'];
        $this->report = Cache::get('toll:report', []);
        $this->tables = RoadPriceWatch::data('mroad');
    }

    public function points(): array
    {
        $points = [];
        foreach (RoadPriceWatch::data('network') as $alias => $variants) {
            foreach ($variants as [$length, $x, $y, $u, $v]) {
                // Negative identifiers keep these controls separate from operator-entered rows.
                $section = -count($this->pairs) - 1;
                $this->pairs[$section] = [$alias, $length];
                $points[] = (object) ['section_id' => $section, 'id' => 2 * $section, 'lat' => $x, 'lon' => $y];
                $points[] = (object) ['section_id' => $section, 'id' => 2 * $section + 1, 'lat' => $u, 'lon' => $v];
            }
        }

        return $points;
    }

    public function match(array $events, array $manual): array
    {
        $hits = [];
        // On the ЗСД a longer ramp can overlap two through sections.
        // Match the contiguous main carriageway before alternative ramps.
        $priority = fn ($pair) => str_contains($pair[0], 'zsd--') && str_contains($pair[0], 'km5.5') ? 0 : $pair[1];
        uasort($this->pairs, fn ($a, $b) => $priority($b) <=> $priority($a));
        foreach ($this->pairs as $section => [$alias, $length]) {
            $pairs = $events[$section] ?? [];
            for ($i = 1; $i < count($pairs); $i++) {
                [$start,$a,$first] = $pairs[$i - 1];
                [$end,$b,$last] = $pairs[$i];
                $expected = $length - 2 * min(1, .18 * $length);
                if ($a === $b || abs($end - $start - $expected) > max(.35, .07 * $length)) {
                    continue;
                }
                // A locally configured gate takes precedence. Do not double charge parallel geometries.
                foreach ([...$manual, ...$hits] as $prior) {
                    if ($prior['start'] < $end && $prior['end'] > $start) {
                        continue 2;
                    }
                }
                $direction = $a < $b ? '+' : '-';
                $hits[] = compact('alias', 'direction', 'start', 'end', 'first', 'last');
                $i++;
            }
        }
        usort($hits, fn ($a, $b) => $a['start'] <=> $b['start']);
        $result = [];
        for ($i = 0; $i < count($hits); $i++) {
            $hit = $hits[$i];
            $road = explode('--', $hit['alias'])[0];
            $key = $hit['direction'].$hit['alias'];
            // Closed systems bill a single journey. A shorter quote cannot price a longer journey.
            if (in_array($road, ['m12', 'a113', 'zsd', 'm11', 'sam-togliatti', 'm4-a289'], true) && ! str_contains($key, 'm11--km679--km684')) {
                while (isset($hits[$i + 1])) {
                    $next = $hits[$i + 1];
                    if (! str_starts_with($next['alias'], $road.'--') || $hit['direction'] !== $next['direction']
                        || $next['start'] - $hit['end'] > 6 || $next['alias'] === 'm11--km679--km684') {
                        break;
                    }
                    $key .= '|'.$next['alias'];
                    $hit['end'] = $next['end'];
                    $hit['last'] = $next['last'];
                    $i++;
                }
            }
            $result[] = $hit + ['key' => $key, 'code' => $road];
        }

        return $result;
    }

    public function item(array $hit, CarbonImmutable $departure, int $minutes, int $category, string $payment): array
    {
        $key = $hit['key'];
        $code = $hit['code'];
        $sample = $this->samples[$key] ?? null;
        $zone = $sample['zone'] ?? match ($code) {
            'sam-togliatti' => 'Europe/Samara',
            'ufa-east-leave' => 'Asia/Yekaterinburg',
            default => 'Europe/Moscow',
        };
        $time = $departure->utc()->addMinutes($minutes)->setTimezone($zone);
        $name = self::NAMES[$code];
        $source = RoadPriceWatch::CALCULATOR;
        $rub = $reference = null;
        if (in_array($code, ['m1-sdkp', 'm1-nkd'], true)) {
            $source = RoadPriceWatch::MROAD;
            if ($code === 'm1-nkd') {
                $name .= str_ends_with($key, 'km6.9') ? ' · ПВП 6,9 км' : ' · ПВП 17,7 км';
            }
            if ($payment === 'cash' && Cache::get('toll:mroad') === 'ok') {
                $rub = $code === 'm1-sdkp' ? $this->tables['bagration'][$category - 1] : $this->odintsovo($time, $key, $category);
            }
        } elseif ($sample && $category === 1 && $payment === 'cash') {
            $name .= ' · '.$sample['from'].' → '.$sample['to'];
            $seen = CarbonImmutable::parse($this->report['verified'][$key] ?? $sample['at'])->setTimezone($zone);
            $changed = in_array($key, $this->report['changed'] ?? [], true);
            if (! $changed && $code !== 'm3' && $sample['period'] === 1 && $time->isSameDay($seen) && isset($this->report['verified'][$key])) {
                $rub = $sample['rub'];
            } elseif (! $changed) {
                $reference = $sample['rub'].' ₽ на '.$seen->format('d.m.Y H:i').' UTC'.$seen->format('P');
            }
        }

        return compact('name', 'rub', 'reference', 'source') + [
            'time' => $time->format('d.m H:i'), 'offset' => $time->format('P'),
            'start' => $hit['first'] - 1, 'end' => $hit['last'],
        ];
    }

    private function odintsovo(CarbonImmutable $time, string $key, int $category): ?int
    {
        $rows = $this->tables['odintsovo'][$category - 1];
        $column = str_ends_with($key, 'km6.9') ? 0 : 2;
        $hour = $time->hour;
        if ($hour >= 1 && $hour < 5) {
            return $rows[6][$column];
        }
        $out = $key[0] === '+';
        $peak = $out ? ($hour >= 16 && $hour < 22) : ($hour >= 7 && $hour < 13);
        $base = $out ? 3 : 0;
        $workday = $rows[$base + (int) $peak][$column];

        // Without a verified production calendar do not guess transferred holidays.
        return $workday === $rows[$base + 2][$column] ? $workday : null;
    }
}
