<?php

namespace App\RoadAI\Http;

use App\Models\Car;
use App\Models\Profile;
use App\Models\Review;
use App\Models\Trip;
use App\RoadAI\Services\Trust;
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
        $copy = $r->filled('copy') ? Trip::where('user_id', auth()->id())->findOrFail((int) $r->query('copy')) : null;

        $place=null;
        if ($r->filled('place')) {
            $payload=DB::table('ra_saved')->where('kind','place')->where('user_id',auth()->id())->where('id',$r->integer('place'))->value('payload');
            abort_unless($payload,404);
            $place=decrypt($payload);
        }
        return view('roadai.plan', ['savedPlace'=>$place,'cars' => Car::where('user_id', auth()->id())->get(), 'copy' => $copy]);
    }

    public function quote(Request $r)
    {
        $input = $r->validate(TripRequest::budgetRules() + ['key' => 'nullable|uuid']);
        $meters = empty($input['key']) ? (int) round($input['km'] * 1000) : (int) MapController::cached($input['key'])['meters'];

        return \App\RoadAI\Services\Budget::calculate(\App\RoadAI\Services\Budget::estimateFromInput($input), $meters, (int) $input['crew']);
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
            $path = empty($d['key']) ? null : MapController::cached($d['key']);
            if ($path) {
                abort_unless($path['points'] == $d['points'], 422, 'Маршрут изменён. Постройте его заново.');
            }
            if (! empty($d['car_id'])) {
                $car=Car::where('user_id', auth()->id())->lockForUpdate()->findOrFail($d['car_id']);
                if ($car->passenger_capacity!==null && $d['crew']-1+($d['publish_seats']??0)>$car->passenger_capacity) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['crew'=>'Экипаж и свободные места превышают вместимость автомобиля.']);
                }
            }
            $navigation = $path ? Arr::only($path, ['segments', 'asof', 'delay', 'avoid', 'provider']) : null;
            if (array_key_exists('toll_known', $d)) {
                $navigation = ($navigation ?? []) + ['toll_known' => (bool) $d['toll_known'] || $d['toll'] > 0];
            }
            $progress=\App\RoadAI\Services\RouteProgress::positions($d['points'],$path['line']??[]);
            $proportional=!empty($d['by_distance']) && isset($d['fixed_rubles']);
            if ($proportional && !$progress) {
                throw \Illuminate\Validation\ValidationException::withMessages(['by_distance'=>'Для тарифа по участкам постройте маршрут через все остановки на карте.']);
            }
            $trip = Trip::create(Arr::only($d, ['departure_timezone','arrival_timezone','car_id', 'vehicle', 'fuel', 'departure', 'crew']) + [
                'by_distance'=>$proportional, 'seat_price'=> isset($d['fixed_rubles']) ? 100*$d['fixed_rubles'] : null,
                'conditions' => Arr::only($d, array_keys(config('roadclub.options'))), 'leave_time' => $d['leave_time'] ?? null, 'driver_note' => $d['driver_note'] ?? null,
                'crosses' => isset($path['borders']) ? count($path['borders']) > 0 : null,
                'status' => empty($d['publish_seats']) ? 'private' : 'open', 'seats' => $d['publish_seats'] ?? 0,
                'user_id' => auth()->id(), 'meters' => $path['meters'] ?? round($d['km'] * 1000),
                'minutes' => $path['minutes'] ?? $d['minutes'], 'source' => $path ? ($path['provider'] ?? 'OSRM') : 'Вручную', 'navigation' => $navigation,
            ]);
            if (!$trip->isUpcoming() && ($trip->status === 'open' || $trip->departureTime()->isBefore($trip->departureTime()->nowWithSameTz()->startOfDay()))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['departure'=>'Выберите будущее время выезда.']);
            }
            if ($requestId) {
                $trip->forceFill(['request_id' => $requestId, 'request_hash' => $hash])->save();
            }
            foreach ($d['points'] as $i => $point) {
                $trip->points()->create($point + ['position' => $i,'route_ppm'=>$progress[$i]??null]);
            }
            $trip->estimate()->create(\App\RoadAI\Services\Budget::estimateFromInput($d));

            if ($trip->status === 'open') \App\RoadAI\Services\Saved::published($trip);
            return $trip;
        });

        return response()->json(['url' => route('ra.show', $trip), 'budget' => $trip->cost()], 201);
    }

    public function show(Trip $trip)
    {
        abort_if(Trust::blocked($trip->user_id), 404);
        $own = $trip->user_id == auth()->id();
        $me = $trip->members->firstWhere('user_id', auth()->id());
        Gate::authorize('view', $trip);

        return view('roadai.trip', compact('trip', 'own', 'me') + [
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
        $trip->update(['share' => $r->boolean('enable') ? Str::random(48) : null]);

        return to_route('ra.show', $trip);
    }

    public function shared(string $token)
    {
        return response()->view('roadai.shared', ['trip' => Trip::where('share', $token)->whereNotIn('user_id', Profile::whereNotNull('suspended_at')->select('user_id'))->firstOrFail()])
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }
}



