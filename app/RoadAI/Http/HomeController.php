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
            $rides = Trip::with(['owner', 'members', 'estimate', 'points'])->distinctEnds()->whereNotIn('user_id', Trust::excluded())->where('user_id', '!=', auth()->id())->where('status', 'open')->whereDate('departure', '>=', today())->whereRaw("seats > (select count(*) from ra_members where ra_members.trip_id=ra_trips.id and ra_members.status='accepted')")->orderBy('departure')->orderBy('leave_time')->orderBy('id')->paginate(12);

            $feedback = Review::whereNotIn('author_id', Trust::excluded())->whereNotIn('target_id', Trust::excluded())->whereNotNull('comment')->latest('id')->limit(3)->get(['rating', 'comment']);

            return view('roadai.home', compact('rides', 'feedback'));
        });
    }
}
