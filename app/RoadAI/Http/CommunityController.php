<?php

namespace App\RoadAI\Http;

use App\Models\Review;
use App\Models\Trip;
use App\RoadAI\Models\Identity;
use App\RoadAI\Services\TripEvents;
use App\RoadAI\Services\Trust;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CommunityController
{
    private function change(Trip $trip, callable $action)
    {
        DB::transaction(function () use ($trip, $action) {
            $locked = Trip::lockForUpdate()->findOrFail($trip->id);
            if ($locked->status !== 'open' || $locked->departure < today()->toDateString()) {
                throw ValidationException::withMessages(['trip' => 'Набор завершён.']);
            }
            $action($locked);
        });

        return to_route('ra.show', $trip)->with('ok', 'Статус заявки обновлён');
    }

    public function publish(Request $r, Trip $trip)
    {
        abort_unless($trip->user_id == auth()->id(), 403);
        Identity::requirePhone();
        if ($trip->ambiguous()) {
            throw ValidationException::withMessages(['trip' => 'Уточните маршрут перед публикацией.']);
        }
        $d = $r->validate(['seats' => 'required|integer|between:1,12']);
        abort_unless(Trip::whereKey($trip->id)->where('status', 'private')->whereDate('departure', '>=', today())
            ->update($d + ['status' => 'open']), 409);

        return to_route('ra.people');
    }

    public function close(Trip $trip)
    {
        abort_unless($trip->user_id == auth()->id() || (request()->attributes->get('raProfile')->role === 'admin' && session('staff_id') === auth()->id()), 403);
        DB::transaction(function () use ($trip) {
            $t = Trip::lockForUpdate()->findOrFail($trip->id);
            abort_unless($t->status === 'open', 409);
            $t->update(['status' => 'closed']);
            $t->members()->where('status', 'pending')->eachById(function ($member) use ($t) {
                TripEvents::emit($t, 'closed', $member->user_id, $member);
            });
            $t->members()->where('status', 'pending')->update(['status' => 'declined']);
        });

        return request()->routeIs('staff.hide') ? to_route('staff.home')->with('ok', 'Набор закрыт.') : to_route('ra.show', $trip);
    }

    public function join(Request $r, Trip $trip)
    {
        Identity::requirePhone();
        $d = $r->validate(['passenger_note' => 'nullable|string|max:350']);

        return $this->change($trip, function ($t) use ($d) {
            abort_if(Trust::blocked($t->user_id), 403);
            abort_if($t->ambiguous(), 409);
            abort_if($t->user_id == auth()->id(), 403);
            abort_if($t->accepted()->count() >= $t->seats, 409);
            $m = $t->members()->firstOrCreate(['user_id' => auth()->id()], ['status' => 'pending'] + $d);
            if ($m->wasRecentlyCreated) {
                TripEvents::emit($t, 'request', $t->user_id, $m);
            }
        });
    }

    public function decide(Request $r, Trip $trip)
    {
        $d = $r->validate(['member' => 'required|integer', 'status' => 'required|in:accepted,declined']);

        return $this->change($trip, function ($t) use ($d) {
            abort_unless($t->user_id == auth()->id(), 403);
            $member = $t->members()->where('status', 'pending')->findOrFail($d['member']);
            if ($d['status'] === 'accepted') {
                Identity::requirePhone();
                abort_if(Trust::blocked($member->user_id), 403);
            }
            if ($d['status'] === 'accepted' && $t->accepted()->count() >= $t->seats) {
                throw ValidationException::withMessages(['member' => 'Свободных мест больше нет.']);
            }
            $member->update(['status' => $d['status']]);
            TripEvents::emit($t, $d['status'], $member->user_id, $member);
        });
    }

    public function review(Request $r, Trip $trip)
    {
        $d = $r->validate(['target_id' => 'required|integer', 'rating' => 'required|integer|between:1,5', 'comment' => 'required|string|max:500']);
        $group = $trip->accepted()->pluck('user_id')->push($trip->user_id);
        abort_unless(! $trip->cancelled_at && $trip->departure < today()->toDateString() && $group->contains(auth()->id())
            && $group->contains($d['target_id']) && $d['target_id'] != auth()->id(), 403);
        DB::transaction(function () use ($trip, $d) {
            $review = Review::firstOrCreate(['trip_id' => $trip->id, 'author_id' => auth()->id(), 'target_id' => $d['target_id']], $d);
            if ($review->wasRecentlyCreated) {
                TripEvents::emit($trip, 'review', $d['target_id']);
            }
        });

        return to_route('ra.show', $trip)->with('ok', 'Отзыв сохранён');
    }
}
