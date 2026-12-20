<?php

namespace App\RoadAI\Http;

use App\Models\Review;
use App\Models\Trip;
use App\RoadAI\Models\Identity;
use App\RoadAI\Services\TripEvents;
use App\RoadAI\Services\Trust;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
        Gate::authorize('manage', $trip);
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
        Gate::authorize('close', $trip);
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
            Gate::authorize('join', $t);
            abort_if($t->ambiguous(), 409);
            abort_if($t->accepted()->count() >= $t->seats, 409);
            $m = $t->members()->firstOrCreate(['user_id' => auth()->id()], ['status' => 'pending'] + $d);
            if ($m->withdrawn_at) {
                $m->update(['status' => 'pending', 'withdrawn_at' => null, 'passenger_note' => $d['passenger_note'] ?? null]);
                TripEvents::emit($t, 'request', $t->user_id, $m);
            } elseif ($m->wasRecentlyCreated) {
                TripEvents::emit($t, 'request', $t->user_id, $m);
            } elseif ($m->status === 'declined') {
                throw ValidationException::withMessages(['trip' => 'Водитель отклонил заявку.']);
            }
        });
    }

    public function decide(Request $r, Trip $trip)
    {
        $d = $r->validate(['member' => 'required|integer', 'status' => 'required|in:accepted,declined']);

        return $this->change($trip, function ($t) use ($d) {
            Gate::authorize('manage', $t);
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

    public function complete(Trip $trip)
    {
        DB::transaction(function () use ($trip) {
            $t = Trip::lockForUpdate()->findOrFail($trip->id);
            Gate::authorize('manage', $t);
            abort_if($t->status === 'private' || $t->cancelled_at || $t->completed_at || $t->departure > today()->toDateString(), 409);
            $t->update(['completed_at' => now(), 'status' => 'closed']);
            $t->members()->where('status', 'pending')->eachById(function ($member) use ($t) {
                TripEvents::emit($t, 'closed', $member->user_id, $member);
            });
            $t->members()->where('status', 'pending')->update(['status' => 'declined']);
        });

        return to_route('ra.show', $trip)->with('ok', 'Поездка завершена. Теперь можно оставить отзыв.');
    }

    public function review(Request $r, Trip $trip)
    {
        $d = $r->validate(['target_id' => 'required|integer', 'rating' => 'required|integer|between:1,5', 'comment' => 'required|string|max:500']);
        Gate::authorize('review', [$trip, (int) $d['target_id']]);
        DB::transaction(function () use ($trip, $d) {
            $review = Review::firstOrCreate(['trip_id' => $trip->id, 'author_id' => auth()->id(), 'target_id' => $d['target_id']], $d);
            if ($review->wasRecentlyCreated) {
                TripEvents::emit($trip, 'review', $d['target_id']);
            }
        });

        return to_route('ra.show', $trip)->with('ok', 'Отзыв сохранён');
    }
}
