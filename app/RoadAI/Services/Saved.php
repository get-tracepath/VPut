<?php

namespace App\RoadAI\Services;

use App\Models\Trip;
use Illuminate\Support\Facades\DB;

final class Saved
{
    public static function add(string $kind,array $data): void
    {
        ksort($data);
        $json = json_encode($data,JSON_THROW_ON_ERROR);
        DB::table('ra_saved')->insertOrIgnore([
            'user_id'=>auth()->id(),'kind'=>$kind,'payload'=>encrypt($data),
            'fingerprint'=>hash_hmac('sha256',$json,config('app.key')),
            'cursor'=>DB::table('ra_publications')->max('id') ?? 0,
        ]);
    }

    public static function published(Trip $trip): void
    {
        DB::table('ra_publications')->insertOrIgnore(['trip_id'=>$trip->id]);
    }

    public static function dispatchMatches(): void
    {
        $end = DB::table('ra_publications')->max('id');
        if (!$end) return;
        DB::table('ra_saved')->where('kind','search')->where('cursor','<',$end)->chunkById(100,function ($rows) use ($end) {
            foreach ($rows as $item) {
                DB::transaction(function () use ($item,$end) {
                    $saved = DB::table('ra_saved')->where('id',$item->id)->lockForUpdate()->first();
                    if (!$saved || $saved->cursor >= $end) return;
                    $filters = decrypt($saved->payload);
                    $ids = DB::table('ra_publications')->whereBetween('id',[$saved->cursor+1,$end])->select('trip_id');
                    $matches = RideSearch::query($filters,$saved->user_id)->whereIn('ra_trips.id',$ids)->get();
                    foreach ($matches as $trip) {
                        if (!DB::table('ra_inbox')->where(['trip_id'=>$trip->id,'user_id'=>$saved->user_id,'kind'=>'match'])->exists()) {
                            TripEvents::emit($trip,'match',$saved->user_id);
                        }
                    }
                    DB::table('ra_saved')->where('id',$item->id)->update(['cursor'=>$end]);
                },3);
            }
        });
    }
}
