<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\DB;

final class ApiQuota
{
    public static function reserve(string $service, int $limit): bool
    {
        if ($limit < 1) {
            return false;
        }
        $key = ['day' => now()->toDateString(), 'service' => $service];

        return DB::transaction(function () use ($key, $limit) {
            DB::table('ra_api_usage')->insertOrIgnore($key + ['requests' => 0, 'tokens' => 0]);

            return DB::table('ra_api_usage')->where($key)->where('requests', '<', $limit)->increment('requests') === 1;
        }, 3);
    }

    public static function tokens(string $service, int $tokens): void
    {
        if ($tokens > 0) {
            DB::table('ra_api_usage')->where(['day' => now()->toDateString(), 'service' => $service])->increment('tokens', $tokens);
        }
    }
}
