<?php

namespace App\RoadAI\Http;

use App\Models\Review;
use App\Models\Trip;
use App\RoadAI\Services\RouteEnds;
use App\RoadAI\Services\TripEvents;
use App\RoadAI\Services\Trust;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RidesController
{
    public function people()
    {
        $mine = Trip::with(['points', 'members.user', 'estimate'])->where('user_id', auth()->id())->whereIn('status', ['private', 'open'])
            ->whereDate('departure', '>=', today())->orderBy('departure')->orderByDesc('id')->paginate(10);

        return view('roadai.people', compact('mine'));
    }

    public function drivers(Request $r)
    {
        $filters = $r->validate(['from' => ['nullable', 'string', 'max:100', 'regex:/\p{L}/u'], 'to' => ['nullable', 'string', 'max:100', 'regex:/\p{L}/u', function ($key, $v, $fail) use ($r) {
            if (RouteEnds::same($r->input('from'), $v)) {
                $fail('Укажите другой город назначения.');
            }
        }],
            'date' => 'nullable|date_format:Y-m-d|after_or_equal:today', 'seats' => 'nullable|integer|between:1,12', 'sort' => 'nullable|in:time,price,rating'],
            ['date.after_or_equal' => 'Выберите сегодня или более позднюю дату.', 'seats.between' => 'Укажите от 1 до 12 мест.']);
        $query = Trip::with(['owner', 'points', 'estimate', 'members'])->distinctEnds()->whereNotIn('user_id', Trust::excluded())->where('user_id', '!=', auth()->id())
            ->where('status', 'open')->whereDate('departure', '>=', today())
            ->whereRaw("seats - (select count(*) from ra_members where ra_members.trip_id=ra_trips.id and ra_members.status='accepted') >= ?", [(int) ($filters['seats'] ?? 1)]);
        if (! empty($filters['date'])) {
            $query->whereDate('departure', $filters['date']);
        }
        foreach (['from', 'to'] as $side) {
            if (! filled($filters[$side] ?? null)) {
                continue;
            }
            $name = mb_strtolower($filters[$side]);
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $name).'%';
            $query->whereHas('points', function ($p) use ($side, $pattern) {
                if ($side === 'from') {
                    $p->where('position', 0);
                } else {
                    $p->whereRaw('position=(select max(p2.position) from ra_points p2 where p2.trip_id=ra_trips.id)');
                }
                $p->where(function ($b) use ($pattern) {
                    $b->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("name LIKE ? ESCAPE '!'", [mb_convert_case($pattern, MB_CASE_TITLE)]);
                });
            });
        }
        if (($filters['sort'] ?? null) === 'rating') {
            $query->orderByDesc(Review::selectRaw('coalesce(avg(rating),0)')->whereColumn('target_id', 'ra_trips.user_id'));
        } elseif (($filters['sort'] ?? null) === 'price') {
            // The same per-seat estimate as the cards, including already accepted passengers.
            $people = "(ra_trips.crew + 1 + (select count(*) from ra_members m where m.trip_id=ra_trips.id and m.status='accepted' and m.user_id<>?))";
            $query->orderByRaw("(select (round(ra_trips.meters * e.consumption * e.factor * e.price / 100000.0) + e.rooms * e.nights * e.night + e.toll + e.extra) * 1.0 / $people + e.days * e.food from ra_estimates e where e.trip_id=ra_trips.id)", [auth()->id()]);
        }
        $trips = $query->orderBy('departure')->orderBy('leave_time')->orderBy('id')->paginate(12)->withQueryString();

        return view('roadai.drivers', compact('trips', 'filters'));
    }

    public function withdraw(Trip $trip)
    {
        DB::transaction(function () use ($trip) {
            $t = Trip::lockForUpdate()->findOrFail($trip->id);
            abort_unless($t->status === 'open' && $t->departure >= today()->toDateString(), 409);
            abort_unless($t->members()->where('user_id', auth()->id())->where('status', 'pending')->delete(), 403);
            TripEvents::emit($t, 'withdrawn', $t->user_id);
        });

        return to_route('ra.drivers')->with('ok', 'Заявка отозвана.');
    }
}
