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
            if ($locked->status !== 'open' || !$locked->isUpcoming()) {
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
        $d = $r->validate(['by_distance'=>'sometimes|boolean','fixed_rubles'=>'nullable|integer|between:1,1000000','seats' => 'required|integer|between:1,12']);
        $d['seat_price'] = isset($d['fixed_rubles']) ? 100*$d['fixed_rubles'] : null;
        $d['by_distance']=!empty($d['by_distance']) && isset($d['fixed_rubles']);
        abort_if($d['by_distance'] && $trip->points->contains(fn ($p)=>$p->route_ppm===null),422);
        unset($d['fixed_rubles']);
        DB::transaction(function () use ($trip,$d) {
            $capacity=$trip->car_id ? \App\Models\Car::whereKey($trip->car_id)->lockForUpdate()->value('passenger_capacity') : null;
            if ($capacity!==null && $trip->crew-1+$d['seats']>$capacity) {
                throw ValidationException::withMessages(['seats'=>'Число пассажиров превышает вместимость автомобиля.']);
            }
            abort_unless(Trip::whereKey($trip->id)->where('status','private')->upcoming()->update($d+['status'=>'open']),409);
            \App\RoadAI\Services\Saved::published($trip);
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
        $d = $r->validate(['seats_count'=>'sometimes|integer|between:1,12','pickup'=>'sometimes|integer|between:0,10','dropoff'=>'sometimes|integer|between:1,11','passenger_note' => 'nullable|string|max:350']);

        return $this->change($trip, function ($t) use ($d) {
            Gate::authorize('join', $t);
            abort_if($t->ambiguous(), 409);
            $d += ['seats_count'=>1,'pickup'=>0,'dropoff'=>$t->points->count()-1,'passenger_note'=>null];
            abort_if($d['pickup'] >= $d['dropoff'] || $d['dropoff'] >= $t->points->count(),422);
            abort_if($t->freeSeats($d['pickup'],$d['dropoff']) < $d['seats_count'], 409);
            $d['agreed_price'] = $t->seat_price === null ? null : $t->legFare($d['pickup'],$d['dropoff'])*$d['seats_count'];
            $m = $t->members()->firstOrCreate(['user_id' => auth()->id()], ['status' => 'pending'] + $d);
            if ($m->withdrawn_at) {
                $m->update(['status' => 'pending', 'withdrawn_at' => null] + $d);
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
            if ($d['status'] === 'accepted' && $t->freeSeats($member->pickup, min($member->dropoff,$t->points->count()-1)) < $member->seats_count) {
                throw ValidationException::withMessages(['member' => 'Свободных мест больше нет.']);
            }
            $member->update(['status' => $d['status']]);
            TripEvents::emit($t, $d['status'], $member->user_id, $member);
        });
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

    public function notifyDriver(Trip $trip, \App\RoadAI\Services\TripLifecycle $lifecycle)
    {
        $lifecycle->notifyDriver($trip);
        return back()->with('ok','Водителю отправлено напоминание.');
    }

    public function arrival(Request $r, Trip $trip, \App\RoadAI\Services\TripLifecycle $lifecycle)
    {
        $d = $r->validate(['decision' => 'required|in:confirmed,disputed', 'reason' => 'nullable|required_if:decision,disputed|string|max:500']);
        $lifecycle->respond($trip, $d['decision'], $d['reason'] ?? null);

        return redirect(route('ra.show', $trip).'#lifecycle')->with('ok', $d['decision'] === 'confirmed' ? 'Прибытие подтверждено.' : 'Обращение передано модератору.');
    }

    public function review(Request $r, Trip $trip)
    {
        $d = $r->validate(['target_id' => 'required|integer', 'rating' => 'required|integer|between:1,5', 'comment' => 'nullable|string|max:500',
            'tags' => 'sometimes|array|max:6', 'tags.*' => ['string', 'distinct', \Illuminate\Validation\Rule::in(Review::TAGS)]]);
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

