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
        if ($role === 'user' && config('roadai.auth') && ! \App\RoadAI\Services\Consent::current(auth()->id())) {
            if ($request->expectsJson() || ! $request->isMethod('get')) {
                abort(403, 'Подтвердите согласие на обработку данных.');
            }
            return redirect()->guest(route('ra.consent'));
        }
        $profile = Profile::firstOrCreate(['user_id' => auth()->id()], ['city' => '', 'budget' => 0, 'pace' => '', 'lodging' => '', 'preferences_saved' => false])->refresh();
        if ($profile->suspended_at) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403);
        }
        abort_if($role === 'admin' && $profile->role !== 'admin', 403);
        if ($role === 'admin' && ! \App\RoadAI\Services\StaffTotp::authorized((int) auth()->id())) {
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
        View::share('excluded', Trust::excluded());
        View::share('inbox', InboxItem::totals());
        View::share('pending', Member::where('status', 'pending')->whereIn('trip_id',
            Trip::select('id')->where('user_id', auth()->id())->where('status', 'open')->upcoming())->count());

        return $next($request);
    }
}

