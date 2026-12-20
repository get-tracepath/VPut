<?php

namespace App\RoadAI\Http;

use App\Models\Trip;
use App\Models\Review;
use App\RoadAI\Services\Trust;
use Illuminate\Http\Request;

class HomeController
{
    public function __invoke(Request $r)
    {
        if (! auth()->check()) {
            return view('roadai.home');
        }

        return (new Access)->handle($r, function () {
            $available = Trip::with(['owner', 'members', 'estimate', 'points'])->distinctEnds()->whereNotIn('user_id', Trust::excluded())->where('user_id', '!=', auth()->id())->where('status', 'open')->whereDate('departure', '>=', today())->whereRaw("seats > (select count(*) from ra_members where ra_members.trip_id=ra_trips.id and ra_members.status='accepted')");
            $rides = (clone $available)->orderBy('departure')->orderBy('leave_time')->orderBy('id')->paginate(12);
            $popular = [];
            foreach (['Екатеринбург'=>'Тюмень', 'Санкт-Петербург'=>'Москва', 'Уфа'=>'Казань'] as $to => $from) {
                $direction = (clone $available)->whereHas('points', fn ($p) => $p->where('position', 0)->where('name', $from))
                    ->whereHas('points', fn ($p) => $p->whereRaw('position=(select max(p2.position) from ra_points p2 where p2.trip_id=ra_trips.id)')->where('name', $to));
                $example = (clone $direction)->whereHas('estimate')->orderByRaw(\App\RoadAI\Services\Budget::prospectiveShareSql(), [auth()->id()])->first();
                $popular[$to] = ['trip' => $example, 'today' => (clone $direction)->whereDate('departure', today())->count()];
            }

            $feedback = Review::whereNotIn('author_id', Trust::excluded())->whereNotIn('target_id', Trust::excluded())->whereNotNull('comment')->latest('id')->limit(3)->get(['rating', 'comment']);

            return view('roadai.home', compact('rides', 'feedback', 'popular'));
        });
    }
}
