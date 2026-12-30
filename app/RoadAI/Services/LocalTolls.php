<?php

namespace App\RoadAI\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class LocalTolls
{
    // Tariff day changes at 01:00 Moscow time. Holiday overrides in the operator's annexes.
    private const FRIDAY = ['2026-11-03', '2026-12-30', '2027-11-03', '2027-12-30'];

    private const SATURDAY = ['2026-11-04', '2026-12-31', '2027-02-21', '2027-02-22', '2027-03-07', '2027-05-02', '2027-05-09', '2027-06-13', '2027-11-04', '2027-11-05', '2027-12-31'];

    private const SUNDAY = ['2027-02-23', '2027-03-08', '2027-05-03', '2027-05-10', '2027-06-14'];

    private function column(CarbonImmutable $time, string $date, bool $neva): int
    {
        if ($time->hour >= 1 && $time->hour < 6) {
            return 0;
        }
        if ($neva) {
            if (in_array($date, self::FRIDAY)) {
                return 2;
            }
            if (in_array($date, self::SATURDAY) || ($date >= '2027-01-01' && $date <= '2027-01-09')) {
                return 3;
            }
            if (in_array($date, self::SUNDAY)) {
                return 4;
            }
        }

        return max(1, $time->subHour()->dayOfWeekIso - 3);
    }

    // Project on line segments, not just vertices. Preserve repeated visits on return trips.
    private function crossings(array $line, $points): array
    {
        $km = [0.0];
        $events = $last = [];
        for ($i = 1; $i < count($line); $i++) {
            [$a,$b] = $line[$i - 1];
            [$x,$y] = $line[$i];
            $scale = cos(deg2rad(($a + $x) / 2));
            $dx = $x - $a;
            $dy = ($y - $b) * $scale;
            $length = hypot($dx, $dy);
            $km[$i] = $km[$i - 1] + 111.195 * $length;
            if (! $length || $length > .05) {
                continue;
            }
            foreach ($points as $p) {
                if ($p->lat < min($a, $x) - .001 || $p->lat > max($a, $x) + .001 || $p->lon < min($b, $y) - .004 || $p->lon > max($b, $y) + .004) {
                    continue;
                }
                $lat = $p->lat - $a;
                $lon = ($p->lon - $b) * $scale;
                $t = min(1, max(0, ($lat * $dx + $lon * $dy) / ($length * $length)));
                if (hypot($lat - $dx * $t, $lon - $dy * $t) * 111195 > 80) {
                    continue;
                }
                $at = $km[$i - 1] + 111.195 * $length * $t;
                if ($at - ($last[$p->id] ?? -1) < .25) {
                    continue;
                }
                $last[$p->id] = $at;
                $events[$p->section_id][] = [$at, $p->id, $i];
            }
        }

        return [$km, $events];
    }

    public function quote(array $route, CarbonImmutable $departure, int $category, string $payment): array
    {
        $roads = DB::table('toll_roads')->get()->keyBy('id');
        $sections = DB::table('toll_sections')->orderBy('position')->get();
        [$km,$events] = $this->crossings($route['line'], DB::table('toll_points')->get());
        $hits = [];
        foreach ($sections as $section) {
            $pairs = $events[$section->id] ?? [];
            sort($pairs);
            for ($i = 1; $i < count($pairs); $i++) {
                [$start,$a,$first] = $pairs[$i - 1];
                [$end,$b,$last] = $pairs[$i];
                if ($a === $b || $end - $start > 8) {
                    continue;
                }
                $road = $section->road_id;
                [$from,$to] = $a < $b ? [$section->origin, $section->destination] : [$section->destination, $section->origin];
                $hits[] = compact('start', 'end', 'first', 'last', 'road', 'from', 'to');
                $i++;
            }
        }
        usort($hits, fn ($a, $b) => $a['start'] <=> $b['start']);
        $trips = [];
        foreach ($hits as $hit) {
            $j = count($trips) - 1;
            // A closed ticket system bills an entry/exit pair, not each intervening junction.
            if ($j >= 0 && $roads[$hit['road']]->status !== 'manual' && $trips[$j]['road'] === $hit['road']
                && $trips[$j]['to'] === $hit['from'] && $hit['to'] !== $trips[$j]['from']
                && $hit['start'] - $trips[$j]['end'] < 15 && $hit['start'] > $trips[$j]['end']
                && $hit['to'] !== $trips[$j]['previous']) {
                $trips[$j]['previous'] = $hit['from'];
                foreach (['end', 'last', 'to'] as $k) {
                    $trips[$j][$k] = $hit[$k];
                }
            } else {
                $trips[] = $hit + ['previous' => $hit['from']];
            }
        }
        $items = [];
        $total = 0;
        $partial = false;
        $distance = end($km) ?: 1;
        foreach ($trips as $trip) {
            $road = $roads[$trip['road']];
            $neva = $road->status !== 'manual';
            $time = $departure->utc()->addMinutes((int) round($route['minutes'] * $trip['start'] / $distance))->setTimezone($road->zone);
            $date = $time->subHour()->toDateString();
            $tariff = DB::table('toll_tariffs')->where(['road_id' => $road->id, 'origin' => $trip['from'], 'destination' => $trip['to'], 'payment' => $payment, 'category' => $category, 'enabled' => true])
                ->where('starts', '<=', $date)->where('ends', '>=', $date)->latest('id')->first();
            $price = null;
            $outdated = $road->checked_at && now()->subDays(7)->gt($road->checked_at);
            $verifiedManually = $tariff && $tariff->source === $road->source;
            if ($tariff && ($verifiedManually || (! $outdated && ! in_array($road->status, ['changed', 'failed'], true)))) {
                $price = json_decode($tariff->prices, true)[$this->column($time, $date, $neva)];
                $total += $price;
            } else {
                $partial = true;
            }
            $items[] = ['name' => $road->name.' · '.$trip['from'].' → '.$trip['to'], 'rub' => $price, 'time' => $time->format('d.m H:i'), 'offset' => $time->format('P'),
                'source' => $tariff->source ?? $road->source, 'start' => $trip['first'] - 1, 'end' => $trip['last']];
        }
        foreach ($route['segments'] ?? [] as $segment) {
            if ($segment['type'] === 'traffic') {
                continue;
            }
            $covered = false;
            foreach ($trips as $trip) {
                if ($segment['type'] === 'toll' && $segment['from'] >= $trip['start'] - 7 && $segment['to'] <= $trip['end'] + 7) {
                    $covered = true;
                }
            }
            if (! $covered) {
                $partial = true;
            }
        }
        if ($trips && $route['provider'] !== 'TomTom') {
            $partial = $partial || $trips[0]['start'] > 15 || $distance - end($trips)['end'] > 15;
            for ($i = 1; $i < count($trips); $i++) {
                if ($trips[$i]['start'] - $trips[$i - 1]['end'] > 15) {
                    $partial = true;
                }
            }
        }

        return ['items' => $items, 'partial' => $partial, 'rub' => $items && ! $partial && $total <= 1000000 ? $total : null];
    }
}
