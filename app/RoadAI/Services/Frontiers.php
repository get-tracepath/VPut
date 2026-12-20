<?php

namespace App\RoadAI\Services;

class Frontiers
{
    private static ?array $grid = null;
    public static function check(array $line): ?array
    {
        if (count($line) < 2 || ! is_file(resource_path('roadai/frontiers.json'))) {
            return null;
        }
        $grid = self::$grid ??= json_decode(file_get_contents(resource_path('roadai/frontiers.json')), true);
        if (! $grid) {
            return null;
        }
        $hits = [];
        $last = null;
        for ($i = 1; $i < count($line); $i++) {
            [$y,$x] = $line[$i - 1];
            [$b,$a] = $line[$i];
            $dx = $a - $x;
            $dy = $b - $y;
            if (abs($dx) > 180) {
                return null;
            }
            for ($u = floor(min($x, $a)); $u <= floor(max($x, $a)); $u++) {
                for ($v = floor(min($y, $b)); $v <= floor(max($y, $b)); $v++) {
                    foreach (($grid["$u,$v"] ?? []) as [$c,$d,$e,$f]) {
                        if (max($x, $a) < min($c, $e) || min($x, $a) > max($c, $e) || max($y, $b) < min($d, $f) || min($y, $b) > max($d, $f)) {
                            continue;
                        }
                        $sx = $e - $c;
                        $sy = $f - $d;
                        $det = $dx * $sy - $dy * $sx;
                        if (abs($det) < 1e-14) {
                            continue;
                        }
                        $t = (($c - $x) * $sy - ($d - $y) * $sx) / $det;
                        $s = (($c - $x) * $dy - ($d - $y) * $dx) / $det;
                        if ($t < 0 || $t > 1 || $s < 0 || $s > 1) {
                            continue;
                        }
                        $hit = [round($y + $t * $dy, 5), round($x + $t * $dx, 5)];
                        if (! $last || hypot($last[0] - $hit[0], $last[1] - $hit[1]) > .001) {
                            $hits[] = $last = $hit;
                        }
                        if (count($hits) >= 40) {
                            return $hits;
                        }
                    }
                }
            }
        }

        return $hits;
    }
}
