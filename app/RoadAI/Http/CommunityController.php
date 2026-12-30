<?php

namespace App\RoadAI\Http;

use App\Models\Review;
use App\Models\User;
use App\RoadAI\Services\TripSchedule;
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
            if ($locked->cancelled_at || $locked->completed_at || $locked->status !== 'open' || ! $locked->upcomingDeparture()) {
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
        DB::transaction(function () use ($trip, $d) {
            $t = Trip::lockForUpdate()->findOrFail($trip->id);
            User::lockForUpdate()->findOrFail($t->user_id);
            abort_unless($t->status === 'private' && $t->upcomingDeparture() && ! $t->cancelled_at, 409);
            TripSchedule::checkCapacity($t->crew, $d['seats'], $t->capacity, 'seats');
            TripSchedule::check($t->user_id, $t->departure_utc, $t->arrival_utc, $t->id);
            $t->update($d + ['status' => 'open']);
        });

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
        $d = $r->validate(['passenger_note' => 'nullable|string|max:350', 'seats' => 'sometimes|integer|between:1,12']);
        $seats = (int) ($d['seats'] ?? 1);

        return $this->change($trip, function ($t) use ($d, $seats) {
            $user = auth()->id();
            User::lockForUpdate()->findOrFail($user);
            Gate::authorize('join', $t);
            abort_if($t->ambiguous(), 409);
            $m = $t->members()->firstOrNew(['user_id' => $user]);
            if ($m->exists && ! $m->withdrawn_at) {
                if ($m->status === 'declined') {
                    throw ValidationException::withMessages(['trip' => 'Водитель отклонил заявку.']);
                }
                if ((int) $m->seats !== $seats) {
                    throw ValidationException::withMessages(['seats' => 'Сначала отзовите предыдущую заявку.']);
                }

                return;
            }
            if ($seats > $t->availableSeats()) {
                throw ValidationException::withMessages(['seats' => 'Недостаточно мест. Сейчас свободно: '.$t->availableSeats().'.']);
            }
            TripSchedule::check($user, $t->departure_utc, $t->arrival_utc, $t->id, 'trip');
            $m->fill(['status' => 'pending', 'seats' => $seats, 'withdrawn_at' => null, 'passenger_note' => $d['passenger_note'] ?? null])->save();
            TripEvents::emit($t, 'request', $t->user_id, $m);
        });
    }

    public function decide(Request $r, Trip $trip)
    {
        Gate::authorize('manage', $trip);
        $d = $r->validate(['waiting' => 'sometimes|boolean', 'return_to' => 'sometimes|in:requests', 'member' => 'required|integer|min:1|max_digits:18', 'status' => 'required|in:accepted,declined']);

        $result = $this->change($trip, function ($t) use ($d) {
            Gate::authorize('manage', $t);
            $member = $t->members()->where('status', 'pending')->lockForUpdate()->findOrFail($d['member']);
            if ($d['status'] === 'accepted') {
                User::lockForUpdate()->findOrFail($member->user_id);
                Identity::requirePhone();
                abort_if(Trust::blocked($member->user_id), 403);
                if ($member->seats > $t->availableSeats($member->id)) {
                    throw ValidationException::withMessages(['member' => 'Недостаточно мест для всей заявки.']);
                }
                TripSchedule::check($member->user_id, $t->departure_utc, $t->arrival_utc, $t->id, 'member');
            }
            $member->update(['status' => $d['status']]);
            TripEvents::emit($t, $d['status'], $member->user_id, $member);
        });

        if ($r->input('return_to') === 'requests') {
            $query = $r->boolean('waiting') ? ['waiting' => 1] : [];
            return to_route('ra.people', $query)->with('ok', $d['status'] === 'accepted' ? 'Заявка принята.' : 'Заявка отклонена.');
        }

        return $result;
    }

    public function start(Trip $trip, \App\RoadAI\Services\TripLifecycle $lifecycle)
    {
        $lifecycle->start($trip);

        return redirect(route('ra.show', $trip).'#lifecycle')->with('ok', 'Поездка началась.');
    }

    public function complete(Trip $trip, \App\RoadAI\Services\TripLifecycle $lifecycle)
    {
        $lifecycle->arrive($trip);

        return redirect(route('ra.show', $trip).'#lifecycle')->with('ok', 'Прибытие отмечено.');
    }

    public function arrival(Request $r, Trip $trip, \App\RoadAI\Services\TripLifecycle $lifecycle)
    {
        $d = $r->validate(['decision' => 'required|in:confirmed,disputed', 'reason' => 'nullable|required_if:decision,disputed|string|max:500']);
        $lifecycle->respond($trip, $d['decision'], $d['reason'] ?? null);

        return redirect(route('ra.show', $trip).'#lifecycle')->with('ok', $d['decision'] === 'confirmed' ? 'Прибытие подтверждено.' : 'Обращение передано модератору.');
    }

    public function review(Request $r, Trip $trip)
    {
        $d = $r->validate(['target_id' => 'required|integer|min:1|max_digits:18', 'rating' => 'required|integer|between:1,5', 'comment' => 'nullable|string|max:500',
            'tags' => 'sometimes|array|list|max:6', 'tags.*' => ['string', 'distinct', \Illuminate\Validation\Rule::in(Review::TAGS)]]);
        DB::transaction(function () use ($trip, $d) {
            $locked = Trip::lockForUpdate()->findOrFail($trip->id);
            Gate::authorize('review', [$locked, (int) $d['target_id']]);
            $review = Review::firstOrCreate(['trip_id' => $locked->id, 'author_id' => auth()->id(), 'target_id' => $d['target_id']], array_merge($d, ['comment' => $d['comment'] ?? '']));
            if ($review->wasRecentlyCreated) {
                TripEvents::emit($locked, 'review', $d['target_id']);
            }
        });

        return redirect(route('ra.show', $trip).'#reviews-trip')->with('ok', 'Отзыв сохранён');
    }
}
