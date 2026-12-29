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
            if ($role === 'admin') {
                return to_route('staff.login');
            }
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Войдите снова.'], 401);
            }

            return redirect()->guest(config('roadai.auth') ? route('ra.login') : config('roadai.login'));
        }
        $profile = Profile::firstOrCreate(['user_id' => auth()->id()], ['city' => '', 'budget' => 0, 'pace' => '', 'lodging' => '', 'preferences_saved' => false])->refresh();
        if ($profile->suspended_at) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403);
        }
        abort_if($role === 'admin' && $profile->role !== 'admin', 403);
        if ($role === 'admin' && ! \App\RoadAI\Services\StaffSession::authorized($request->user())) {
            if ($request->isMethod('GET')) {
                return to_route('staff.login');
            }
            abort(403);
        }
        $request->attributes->set('raProfile', $profile);
        if ($request->routeIs('ra.counts', 'ra.feed', 'ra.seen', 'ra.message')) {
            return $next($request);
        }
        View::share('profile', $profile);
        View::share('trust', new Trust);
        $excluded = Trust::excluded();
        $request->attributes->set('raExcluded', $excluded);
        View::share('excluded', $excluded);
        View::share('inbox', InboxItem::totals());
        View::share('pending', Member::where('status', 'pending')->whereNotIn('user_id', $excluded)->whereIn('trip_id',
            Trip::select('id')->where('user_id', auth()->id())->where('status', 'open')->upcoming())->count());

        return $next($request);
    }
}
