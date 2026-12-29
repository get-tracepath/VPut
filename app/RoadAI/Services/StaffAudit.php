<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\DB;

final class StaffAudit
{
    public static function record(string $action, string $type, ?int $target, array $context = []): int
    {
        return DB::table('ra_staff_audit')->insertGetId([
            'actor_id' => auth()->id(), 'action' => $action, 'target_type' => $type,
            'target_id' => $target, 'context' => json_encode($context, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
