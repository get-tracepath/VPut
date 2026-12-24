<?php

namespace App\RoadAI\Services;

final class RouteProgress
{
    // Project the driver's stops onto the verified road geometry in travel order.
    // Store millionths of total length, never the full provider geometry.
    public static function positions(array $points, array $line): array
    {
        if (count($line)<2) return [];
        $distances=[0.0];
        for ($i=1;$i<count($line);$i++) {
            [$y,$x]=$line[$i-1];
            [$v,$u]=$line[$i];
            $distances[]=$distances[$i-1]+hypot($v-$y,($u-$x)*cos(deg2rad(($v+$y)/2)));
        }
        $length=end($distances);
        if (!$length) return [];
        $result=[0];
        $cursor=0;
        foreach (array_slice($points,1,-1) as $p) {
            $scale=cos(deg2rad($p['lat']));
            $best=INF;
            $at=null;
            for ($i=1;$i<count($line);$i++) {
                if ($distances[$i]<=$cursor) continue;
                [$y,$x]=$line[$i-1];
                $dx=($line[$i][1]-$x)*$scale;
                $dy=$line[$i][0]-$y;
                $px=($p['lon']-$x)*$scale;
                $py=$p['lat']-$y;
                $t=max(0,min(1,($px*$dx+$py*$dy)/max(1e-18,$dx*$dx+$dy*$dy)));
                $progress=$distances[$i-1]+$t*($distances[$i]-$distances[$i-1]);
                $gap=hypot($px-$dx*$t,$py-$dy*$t);
                if ($progress>$cursor && $gap<$best) {
                    $best=$gap;
                    $at=$progress;
                }
            }
            if ($at===null || $best*111>5) return [];
            $ppm=(int)round($at/$length*1000000);
            if ($ppm<=end($result) || $ppm>=1000000) return [];
            $result[]=$ppm;
            $cursor=$at;
        }
        return [...$result,1000000];
    }
}
