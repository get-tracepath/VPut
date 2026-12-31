<?php

namespace App\RoadAI\Http;

use App\Models\Car;
use App\Models\Profile;
use App\Models\Review;
use App\Models\Trip;
use App\RoadAI\Services\Trust;
use App\RoadAI\Services\TripSchedule;
use Illuminate\Validation\ValidationException;
use App\RoadAI\Models\Identity;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class TripController
{
    public function index(Request $r)
    {
        $input = $r->validate([
            'copy' => 'sometimes|required|regex:/^[1-9][0-9]{0,17}$/D',
            'vehicle' => 'sometimes|required|regex:/^[1-9][0-9]{0,17}$/D',
            'ai' => 'sometimes|boolean', 'avoid' => 'sometimes|boolean', 'stops' => 'sometimes|boolean',
        ]);
        $copy = isset($input['copy']) ? Trip::where('user_id', auth()->id())->findOrFail($input['copy']) : null;
        $cars = Car::where('user_id', auth()->id())->get();
        if (isset($input['vehicle'])) {
            abort_unless($cars->contains('id', $input['vehicle']), 404);
        }

        return view('roadai.plan', compact('cars', 'copy'));
    }

    public function quote(Request $r)
    {
        $input = $r->validate(TripRequest::budgetRules(\App\RoadAI\Services\Energy::electric($r->input('fuel'))) + ['key' => 'nullable|uuid', 'fuel' => 'sometimes|nullable|string|max:30', 'toll_known' => 'sometimes|boolean']);
        $meters = empty($input['key']) ? (int) round($input['km'] * 1000) : (int) MapController::cached($input['key'])['meters'];

        $budget = \App\RoadAI\Services\Budget::calculate(\App\RoadAI\Services\Budget::estimateFromInput($input), $meters, (int) $input['crew'])
            + \App\RoadAI\Services\Energy::metadata($input['fuel'] ?? null);
        $budget['toll_known'] = $budget['toll'] > 0 || ($input['toll_known'] ?? true);
        if (! $budget['toll_known']) {
            $budget['toll'] = null;
        }

        return $budget;
    }

    public function store(TripRequest $r)
    {
        $d = $r->validated();
        if (! empty($d['publish_seats'])) {
            Identity::requirePhone();
        }
        $trip = DB::transaction(function () use ($d) {
            \App\Models\User::lockForUpdate()->findOrFail(auth()->id());
            $requestId = $d['request_id'] ?? null;
            $hash = hash('sha256', json_encode(Arr::except($d, ['request_id']), JSON_THROW_ON_ERROR));
            if ($requestId) {
                $existing = Trip::where('user_id', auth()->id())->where('request_id', $requestId)->first();
                if ($existing) {
                    abort_unless(hash_equals($existing->request_hash, $hash), 409, 'Ключ сохранения уже использован для другой поездки.');
                    return $existing;
                }
            }
            $zone = $d['departure_zone'] ?? config('app.timezone');
            $capacity = $d['capacity'] ?? TripSchedule::DEFAULT_CAPACITY;
            TripSchedule::checkCapacity($d['crew'], $d['publish_seats'] ?? 0, $capacity, 'capacity');
            if ($d['departure'] < today($zone)->toDateString()) {
                throw ValidationException::withMessages(['departure' => 'Выберите сегодня или более позднюю дату.']);
            }
            $path = empty($d['key']) ? null : MapController::cached($d['key']);
            $minutes = $path['minutes'] ?? $d['minutes'];
            $interval = TripSchedule::interval($d['departure'], $d['leave_time'], $zone, $minutes);
            if (! empty($d['publish_seats']) && $interval['departure_utc'] < now('UTC')->startOfMinute()->toDateTimeString()) {
                throw ValidationException::withMessages(['leave_time' => 'Это время уже прошло. Укажите новый выезд.']);
            }
            TripSchedule::check(auth()->id(), $interval['departure_utc'], $interval['arrival_utc']);
            if ($path) {
                if ($path['points'] != $d['points']) {
                    throw ValidationException::withMessages(['points' => 'Маршрут изменён. Постройте его заново.']);
                }
            }
            if (! empty($d['car_id'])) {
                Car::where('user_id', auth()->id())->findOrFail($d['car_id']);
            }
            $navigation = $path ? Arr::only($path, ['segments', 'asof', 'delay', 'avoid', 'provider']) : null;
            if (array_key_exists('toll_known', $d)) {
                $navigation = ($navigation ?? []) + ['toll_known' => (bool) $d['toll_known'] || $d['toll'] > 0];
            }
            if ($path && isset($d['toll_category'],$d['toll_payment'])) {
                $date = \Carbon\CarbonImmutable::parse($interval['departure_utc'], 'UTC');
                $local=app(\App\RoadAI\Services\LocalTolls::class)->quote($path,$date,(int)$d['toll_category'],$d['toll_payment']);
                if ($local['rub']===null || (float)$local['rub']!==(float)$d['toll']) {
                    throw ValidationException::withMessages(['toll'=>'Тариф изменился. Пересчитайте проезд или введите сумму вручную.']);
                }
                $navigation['toll_items']=$local['items'];
                $navigation['toll_category']=$d['toll_category'];
                $navigation['toll_payment']=$d['toll_payment'];
            }
            $trip = Trip::create(Arr::only($d, ['car_id', 'vehicle', 'fuel', 'departure', 'crew']) + [
                'conditions' => Arr::only($d, array_keys(config('roadclub.options'))), 'leave_time' => $d['leave_time'] ?? null, 'driver_note' => $d['driver_note'] ?? null,
                'crosses' => isset($path['borders']) ? count($path['borders']) > 0 : null,
                'status' => empty($d['publish_seats']) ? 'private' : 'open', 'seats' => $d['publish_seats'] ?? 0,
                'user_id' => auth()->id(), 'meters' => $path['meters'] ?? round($d['km'] * 1000),
                'departure_zone' => $zone, 'capacity' => $capacity, 'minutes' => $minutes, 'source' => $path ? ($path['provider'] ?? 'OSRM') : 'Вручную', 'navigation' => $navigation,
            ]);
            if ($requestId) {
                $trip->forceFill(['request_id' => $requestId, 'request_hash' => $hash])->save();
            }
            foreach ($d['points'] as $i => $point) {
                $trip->points()->create($point + ['position' => $i]);
            }
            $trip->estimate()->create(\App\RoadAI\Services\Budget::estimateFromInput($d));

            return $trip;
        });

        $budget = $trip->cost();
        $budget['toll_known'] = $trip->tollKnown();
        if (! $budget['toll_known']) {
            $budget['toll'] = null;
        }

        return response()->json(['url' => route('ra.show', $trip), 'budget' => $budget], 201);
    }

    public function show(Request $r, Trip $trip)
    {
        abort_if(Trust::blocked($trip->user_id), 404);
        $own = $trip->user_id == auth()->id();
        $me = $trip->members->firstWhere('user_id', auth()->id());
        Gate::authorize('view', $trip);

        $input = $r->validate(['seats' => 'sometimes|integer|between:1,12']);
        $requested = $me && ! $me->withdrawn_at ? $me->seats : (int) ($input['seats'] ?? 1);

        return view('roadai.trip', compact('trip', 'own', 'me', 'requested') + [
            'reviewed' => Review::where('trip_id', $trip->id)->where('author_id', auth()->id())->pluck('target_id'),
            'distress' => ($own || $me?->status === 'accepted')
                ? DB::table('ra_distress')->where('trip_id', $trip->id)->where('user_id', auth()->id())->latest('id')->first()
                : null,
        ]);
    }

    public function share(Request $r, Trip $trip)
    {
        Gate::authorize('manage', $trip);
        abort_if($trip->cancelled_at, 409);
        $r->validate(['enable' => 'sometimes|boolean']);
        $trip->update(['share' => $r->boolean('enable') ? Str::random(48) : null]);

        return to_route('ra.show', $trip);
    }

    public function shared(string $token)
    {
        $trip = Trip::where('share', $token)->whereNotIn('user_id', Profile::whereNotNull('suspended_at')->select('user_id'))->firstOrFail();
        abort_unless(hash_equals($trip->share, $token), 404);

        return response()->view('roadai.shared', compact('trip'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }
}


