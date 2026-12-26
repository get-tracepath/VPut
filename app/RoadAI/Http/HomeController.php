<?php

namespace App\RoadAI\Http;

use App\Models\Trip;
use App\Models\Review;
use App\RoadAI\Services\Budget;
use Illuminate\Http\Request;

class HomeController
{
    // The order follows the two-column photo grid in destinations.webp.
    private const DESTINATIONS = [
        'Екатеринбург' => 'Тюмень', 'Санкт-Петербург' => 'Москва',
        'Уфа' => 'Казань', 'Сочи' => 'Краснодар',
        'Казань' => 'Нижний Новгород', 'Москва' => 'Тула',
    ];

    public function __invoke(Request $r)
    {
        if (! auth()->check()) {
            return view('roadai.home', ['destinations' => self::DESTINATIONS]);
        }

        return (new Access)->handle($r, function () use ($r) {
            $available = Trip::with(['owner', 'members', 'estimate', 'points'])->distinctEnds()->whereNotIn('user_id', $r->attributes->get('raExcluded'))->where('user_id', '!=', auth()->id())->where('status', 'open')->upcoming()->whereRaw("seats > (select count(*) from ra_members where ra_members.trip_id=ra_trips.id and ra_members.status='accepted')");
            $rides = (clone $available)->orderBy('departure')->orderBy('leave_time')->orderBy('id')->paginate(12);
            $popular = [];
            foreach (self::DESTINATIONS as $to => $from) {
                $direction = (clone $available)->whereHas('points', fn ($p) => $p->where('position', 0)->where('name', $from))
                    ->whereHas('points', fn ($p) => $p->whereRaw('position=(select max(p2.position) from ra_points p2 where p2.trip_id=ra_trips.id)')->where('name', $to));
                $popular[$to] = $direction->withoutEagerLoads()->whereHas('estimate')
                    ->select('ra_trips.*')
                    ->selectRaw('sum(departure = ?) over () as today_count', [today()->toDateString()])
                    ->selectRaw(Budget::prospectiveShareSql().' as fare', [auth()->id()])
                    ->orderBy('fare')->orderBy('departure')->orderBy('id')->first();
            }
            (new \Illuminate\Database\Eloquent\Collection(array_filter($popular)))->load('estimate');

            $feedback = Review::whereNotIn('author_id', $r->attributes->get('raExcluded'))->whereNotIn('target_id', $r->attributes->get('raExcluded'))->whereNotNull('comment')->latest('id')->limit(3)->get(['rating', 'comment']);

            return view('roadai.home', compact('rides', 'feedback', 'popular') + ['destinations' => self::DESTINATIONS]);
        });
    }
}
