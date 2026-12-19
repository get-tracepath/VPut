<?php

namespace App\RoadAI\Http;

use App\Models\Car;
use App\Models\Member;
use App\Models\Review;
use App\Models\Trip;
use App\Models\User;
use App\RoadAI\Models\Identity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class AccountController
{
    public function account(Request $r)
    {
        $id = auth()->id();

        $group = $r->query('as') === 'passenger' ? 'passenger' : 'driver';
        $state = in_array($r->query('state'), ['active', 'done', 'cancelled', 'draft'], true) ? $r->query('state') : 'active';
        $query = Trip::with(['points', 'estimate', 'members']);
        if ($group === 'driver') {
            $query->where('user_id', $id);
        } else {
            $query->whereHas('members', fn ($q) => $q->where('user_id', $id)->where('status', 'accepted'));
        }
        if ($state === 'cancelled') {
            $query->whereNotNull('cancelled_at');
        } elseif ($state === 'draft') {
            $query->where('status', 'private');
        } else {
            $query->whereNull('cancelled_at')->where('status', '!=', 'private')->whereDate('departure', $state === 'done' ? '<' : '>=', today());
        }
        $requests = Member::when($r->query('side') === 'out', fn ($q) => $q->where('user_id', $id))->when($r->query('side') === 'in', fn ($q) => $q->where('user_id', '!=', $id))->with(['user', 'trip.owner', 'trip.points'])->where(function ($q) use ($id) {
            $q->where('user_id', $id)->orWhereHas('trip', fn ($t) => $t->where('user_id', $id));
        })->latest('id')->paginate(12, ['*'], 'requests')->withQueryString()->fragment('requests');

        return view('roadai.account', compact('requests', 'group', 'state') + [
            'identity' => Identity::mine(),
            'blocks' => User::whereIn('id', DB::table('ra_blocks')->where('user_id', $id)->select('target_id'))->get(),
            'trips' => $query->latest('id')->paginate(12)->withQueryString()->fragment('rides'),

            'cars' => Car::where('user_id', $id)->get(),
            'reviews' => Review::where('target_id', $id)->latest()->limit(20)->get(),
        ]);
    }

    public function profile(Request $r)
    {
        $data = $r->validate(['city' => 'required|string|max:100', 'pace' => 'required|in:Спокойный,Комфортный,Активный',
            'budget' => 'required|integer|min:0|max:10000000', 'lodging' => 'required|in:Отель,Кемпинг,Апартаменты,Без ночёвки',
            'bio' => 'nullable|string|max:350', 'interests' => 'array|max:6', 'interests.*' => ['string', 'distinct', Rule::in(config('roadai.interests'))]]);
        $r->attributes->get('raProfile')->update($data + ['interests' => [], 'accessible' => $r->boolean('accessible')]);

        return ($r->boolean('setup') ? to_route('ra.account') : to_route('ra.account'))->with('ok', 'Анкета сохранена');
    }

    public function car(Request $r)
    {
        $data = $r->validate(['model' => 'required|string|max:100', 'fuel' => 'required|string|max:30', 'consumption' => 'required|numeric|decimal:0,2|between:0.1,60']);

        return $this->persistCar($r, new Car($data + ['user_id' => auth()->id()]));
    }

    public function style(Request $r, Car $car)
    {
        abort_unless($car->user_id == auth()->id(), 403);

        return $this->persistCar($r, $car);
    }

    private function persistCar(Request $r, Car $car)
    {
        $d = $r->validate(['body_type' => ['nullable', Rule::in(array_keys(config('navigation.bodies')))], 'image' => 'nullable|file|mimes:jpeg,png,webp|max:4096|dimensions:max_width=5000,max_height=5000']);
        $old = $car->image_path;
        $car->body_type = $d['body_type'] ?? 'sedan';
        if ($r->hasFile('image')) {
            $name = $r->file('image')->store('road-cars', 'local');
            abort_unless($name, 500);
            $car->image_path = $name;
        } elseif ($r->boolean('remove_image')) {
            $car->image_path = null;
        }
        try {
            $car->saveOrFail();
        } catch (\Throwable $e) {
            if (isset($name)) {
                Storage::disk('local')->delete($name);
            }throw $e;
        }
        if ($old && $old !== $car->image_path) {
            Storage::disk('local')->delete($old);
        }

        return redirect(route('ra.account').'#garage')->with('ok', 'Автомобиль сохранён');
    }

    public function image(Car $car)
    {
        abort_unless($car->user_id == auth()->id() && $car->image_path, 404);

        return Storage::disk('local')->response($car->image_path);
    }

    public function remove(Car $car)
    {
        abort_unless($car->user_id == auth()->id(), 403);
        $car->delete();
        if ($car->image_path) {
            Storage::disk('local')->delete($car->image_path);
        }

        return redirect(route('ra.account').'#garage');
    }
}
