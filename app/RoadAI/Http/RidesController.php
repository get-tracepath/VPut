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
        if ($r->isMethod('post')) {
            \App\RoadAI\Services\Saved::add('search',array_filter($filters,fn ($v)=>$v!==null));
            return to_route('ra.saved')->with('ok','Новые совпадения появятся в уведомлениях.');
        }
        $query = \App\RoadAI\Services\RideSearch::query($filters,auth()->id())->with(['owner','points','estimate','members']);
        $price = \App\RoadAI\Services\Budget::prospectiveShareSql();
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
            abort_unless(in_array($t->status, ['open', 'closed'], true) && ! $t->started_at && ! $t->completed_at && ! $t->cancelled_at && $t->isUpcoming(), 409);
            $member = $t->members()->where('user_id', auth()->id())->whereIn('status', ['pending', 'accepted'])->lockForUpdate()->first();
            abort_unless($member, 403);
            $member->update(['status' => 'declined', 'withdrawn_at' => now()]);
            TripEvents::emit($t, 'withdrawn', $t->user_id, $member);
        });

        return to_route('ra.drivers')->with('ok', 'Заявка отозвана.');
    }
}

