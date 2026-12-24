<?php

namespace App\RoadAI\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OperationMetrics
{
    public function handle(Request $request, Closure $next)
    {
        $op=match ($request->path()) {
            'roadai/ai'=>'AI', 'roadai/path'=>'Маршруты','roadai/places'=>'Места',
            'roadai/map-catalog','roadai/directory'=>'Справочник','roadai/incidents'=>'События',
            default=>null,
        };
        if (!$op || !$request->isMethod('POST')) return $next($request);
        $start=hrtime(true);
        $error=true;
        try {
            $response=$next($request);
            $error=$response->getStatusCode()>=400 || ($response instanceof \Illuminate\Http\JsonResponse
                && $op==='AI' && isset($response->getData(true)['failure']));
            return $response;
        } finally {
            $ms=(int)round((hrtime(true)-$start)/1000000);
            try {
                $key=['day'=>today()->toDateString(),'operation'=>$op];
                DB::table('ra_metrics')->insertOrIgnore($key);
                DB::table('ra_metrics')->where($key)->incrementEach(['calls'=>1,'errors'=>(int)$error,'elapsed_ms'=>$ms]);
            } catch (\Throwable $e) {
                logger()->warning('VPut metrics unavailable',['type'=>$e::class]);
            }
        }
    }
}
