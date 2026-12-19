<?php

namespace App\RoadAI\Http;

use App\Models\Member;
use App\Models\Profile;
use App\Models\Trip;
use App\RoadAI\Models\InboxItem;
use App\RoadAI\Services\Trust;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;

class Access
{
    public function handle(Request $request, \Closure $next, string $role = 'user')
    {
        if (! auth()->check()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Войдите снова.'], 401);
            }

            return redirect()->guest(config('roadai.auth') ? route('ra.login') : config('roadai.login'));
        }
        $profile = Profile::firstOrCreate(['user_id' => auth()->id()])->refresh();
        abort_if($role === 'admin' && $profile->role !== 'admin', 403);
        $request->attributes->set('raProfile', $profile);
        if ($request->routeIs('ra.counts', 'ra.feed', 'ra.seen', 'ra.message')) {
            return $next($request);
        }
        View::share('profile', $profile);
        View::share('trust', new Trust);
        View::share('excluded', Trust::excluded());
        View::share('inbox', InboxItem::totals());
        View::share('pending', Member::where('status', 'pending')->whereIn('trip_id',
            Trip::select('id')->where('user_id', auth()->id())->where('status', 'open')->whereDate('departure', '>=', today()))->count());
        $request->attributes->set('raProfile', $profile);

        return $next($request);
    }
}
