<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\DB;

final class Consent
{
    public const VERSION = '1.0';

    public static function current(int $user): bool
    {
        return DB::table('ra_consents')->where(['user_id'=>$user, 'version'=>self::VERSION])->exists();
    }

    public static function record(int $user, string $source): void
    {
        DB::table('ra_consents')->upsert([[
            'user_id'=>$user, 'version'=>self::VERSION, 'source'=>$source, 'agreed_at'=>now('UTC'),
        ]], ['user_id','version'], ['version']);
    }
}
