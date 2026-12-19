<?php

namespace App\RoadAI\Http;

use App\Models\Review;
use App\RoadAI\Models\Identity;
use Illuminate\Validation\Rule;
use App\Models\Trip;
use App\RoadAI\Services\RouteEnds;
use App\RoadAI\Services\TripEvents;
use App\RoadAI\Services\Trust;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RidesController
{
    public function people(Request $r)
    {
        $side = $r->validate(['side' => 'nullable|in:in,out'])['side'] ?? 'in';

        return view('roadai.people', \App\RoadAI\Services\RequestWorkspace::data($side) + [
            'threads' => \App\RoadAI\Models\Conversation::sidebar()->withQueryString(),
        ]);
    }

    public function drivers(Request $r)
    {
        $filters = $r->validate(['from' => ['nullable', 'string', 'max:100', 'regex:/\p{L}/u'], 'to' => ['nullable', 'string', 'max:100', 'regex:/\p{L}/u', function ($key, $v, $fail) use ($r) {
            if (RouteEnds::same($r->input('from'), $v)) {
                $fail('Укажите другой город назначения.');
            }
        }],
            'date' => 'nullable|date_format:Y-m-d|after_or_equal:today', 'seats' => 'nullable|integer|between:1,12', 'sort' => 'nullable|in:time,price,rating',
            'max_price' => 'nullable|integer|between:1,1000000', 'depart' => 'sometimes|array|max:3', 'depart.*' => 'distinct|in:morning,day,evening',
            'amenities' => 'sometimes|array|max:5', 'amenities.*' => ['distinct', Rule::in(['smoke', 'pets', 'ac', 'luggage', 'seat'])], 'verified' => 'nullable|boolean'],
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
        $options = ['smoke' => 'Не курить', 'pets' => 'Можно с животными', 'ac' => 'Есть кондиционер', 'luggage' => 'Большой багаж', 'seat' => 'Есть детское кресло'];
        foreach ($filters['amenities'] ?? [] as $key) {
            $query->where('conditions->'.$key, $options[$key]);
        }
        if (! empty($filters['verified'])) {
            $query->whereIn('user_id', Identity::where('license', 'approved')->select('user_id'));
        }
        if (! empty($filters['depart'])) {
            $query->where(function ($times) use ($filters) {
                foreach ($filters['depart'] as $period) {
                    $times->orWhere(fn ($q) => match ($period) {
                        'morning' => $q->whereTime('leave_time', '>=', '06:00')->whereTime('leave_time', '<', '12:00'),
                        'day' => $q->whereTime('leave_time', '>=', '12:00')->whereTime('leave_time', '<', '18:00'),
                        'evening' => $q->where(fn ($v) => $v->whereTime('leave_time', '>=', '18:00')->orWhereTime('leave_time', '<', '06:00')),
                    });
                }
            });
        }
        // Highest individual share in kopecks, including the prospective passenger.
        $people = "(ra_trips.crew + 1 + (select count(*) from ra_members m where m.trip_id=ra_trips.id and m.status='accepted' and m.user_id<>?))";
        $price = "(select ceil((round(ra_trips.meters * e.consumption * e.factor * e.price / 100000.0) + e.rooms * e.nights * e.night + e.toll + e.extra) / $people) + e.days * e.food from ra_estimates e where e.trip_id=ra_trips.id)";
        if (! empty($filters['max_price'])) {
            $query->whereRaw("$price <= ?", [auth()->id(), $filters['max_price'] * 100]);
        }
        if (($filters['sort'] ?? null) === 'rating') {
            $query->orderByDesc(Review::selectRaw('coalesce(avg(rating),0)')->whereColumn('target_id', 'ra_trips.user_id'));
        } elseif (($filters['sort'] ?? null) === 'price') {
            $query->orderByRaw($price, [auth()->id()]);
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
