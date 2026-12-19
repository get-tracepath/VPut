<?php

namespace App\RoadAI\Http;

use App\Models\Member;
use App\Models\Profile;
use App\Models\Review;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController
{
    public function authenticate(Request $r)
    {
        $data = $r->validate(['email' => 'required|email|max:200', 'password' => 'required|string|max:256']);
        if (! auth()->attemptWhen($data, fn ($user) => Profile::whereKey($user->id)->where('role', 'admin')->whereNull('suspended_at')->exists())) {
            return to_route('staff.login')->withErrors(['email' => 'Проверьте данные и права администратора.'])->withInput($r->only('email'));
        }
        $r->session()->regenerate();
        $r->session()->put('staff_id', auth()->id());

        return to_route('staff.home');
    }

    public function logout(Request $r)
    {
        auth()->logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return to_route('staff.login');
    }

    public function index(Request $r)
    {
        $q = $r->validate(['q' => 'nullable|string|max:100'])['q'] ?? '';
        $users = User::leftJoin('ra_profiles as p', 'users.id', '=', 'p.user_id')->select('users.id as user_id', 'name', 'email', 'p.role', 'p.suspended_at')->when($q !== '', fn ($s) => $s->where(fn ($v) => $v->where('name', 'like', "%$q%")->orWhere('email', 'like', "%$q%")))->orderByDesc('users.id')->paginate(15)->withQueryString();
        $trips = Trip::with(['points', 'owner'])->where('status', '!=', 'private')->latest('id')->paginate(15, ['*'], 'trips')->withQueryString();
        $today = today();
        $groups = User::where('created_at', '>=', $today->copy()->subDays(29))->selectRaw('date(created_at) as day, count(*) as n')->groupByRaw('date(created_at)')->pluck('n', 'day');
        $series = collect(range(29, 0))->mapWithKeys(function ($n) use ($groups) {
            $day = today()->subDays($n)->toDateString();

            return [$day => (int) ($groups[$day] ?? 0)];
        });
        $active = Trip::whereNull('cancelled_at')->whereNull('completed_at')->where('status', '!=', 'private');
        $alerts = DB::table('ra_distress')->join('users', 'users.id', '=', 'ra_distress.user_id')->select('ra_distress.*', 'users.name')->orderByRaw('CASE WHEN resolved_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('ra_distress.id')->paginate(12, ['*'], 'alerts')->withQueryString();
        $stats = ['Пользователи' => User::count(), 'Активные поездки' => (clone $active)->count(), 'Открыт набор' => $active->where('status', 'open')->count(), 'Завершены' => Trip::whereNull('cancelled_at')->where('status', '!=', 'private')->whereNotNull('completed_at')->count(), 'Все заявки' => Member::count(), 'Регистрации · 7 дней' => $series->slice(-7)->sum(), 'Регистрации · 30 дней' => $series->sum(), 'Открытые SOS' => DB::table('ra_distress')->whereNull('resolved_at')->count()];
        $requests = Member::selectRaw('status,count(*) as n')->groupBy('status')->pluck('n', 'status');
        $reviews = Review::latest('id')->paginate(15, ['*'], 'reviews');

        return view('roadai.admin', compact('requests', 'stats', 'series', 'alerts', 'q', 'users', 'trips', 'reviews'));
    }

    public function block(Request $r, User $user)
    {
        $r->validate(['blocked' => 'required|boolean']);
        abort_if($user->id == auth()->id(), 403);
        DB::transaction(function () use ($user, $r) {
            User::lockForUpdate()->findOrFail($user->id);
            Profile::firstOrCreate(['user_id' => $user->id], ['preferences_saved' => false, 'city' => '', 'budget' => 0, 'pace' => '', 'lodging' => '']);
            $p = Profile::lockForUpdate()->findOrFail($user->id);
            abort_if($p->role === 'admin', 403);
            $p->update(['suspended_at' => $r->boolean('blocked') ? now() : null]);
        });

        return back()->with('ok', 'Доступ обновлён.');
    }

    public function hide(Trip $trip)
    {
        return app(CommunityController::class)->close($trip);
    }

    public function destroy(Request $r, Trip $trip)
    {
        $r->validate(['current_password' => 'required|string|current_password:web']);
        DB::transaction(function () use ($trip) {
            $t = Trip::lockForUpdate()->findOrFail($trip->id);
            abort_if($t->status !== 'closed' || DB::table('ra_distress')->where('trip_id', $t->id)->whereNull('resolved_at')->exists(), 409);
            $t->delete();
        });

        return to_route('staff.home')->with('ok', 'Поездка удалена.');
    }

    public function signal(Trip $trip)
    {
        DB::transaction(function () use ($trip) {
            $t = Trip::lockForUpdate()->findOrFail($trip->id);
            abort_unless(! $t->cancelled_at && ! $t->completed_at && ($t->user_id == auth()->id() || $t->members()->where('user_id', auth()->id())->where('status', 'accepted')->exists()), 403);
            $keys = ['user_id' => auth()->id(), 'trip_id' => $t->id];
            if (! DB::table('ra_distress')->where($keys)->whereNull('resolved_at')->exists()) {
                DB::table('ra_distress')->insert($keys + ['created_at' => now(), 'updated_at' => now()]);
            }
        });

        return back()->with('ok', 'Сигнал записан для модератора. Экстренные службы не вызваны.');
    }

    public function resolve(int $id)
    {
        abort_unless(DB::table('ra_distress')->where('id', $id)->whereNull('resolved_at')->update(['resolved_at' => now(), 'resolved_by' => auth()->id(), 'updated_at' => now()]), 404);

        return back()->with('ok', 'Сигнал обработан.');
    }

    public function role(Request $r, Profile $profile)
    {
        abort_if($profile->suspended_at || $profile->user_id == auth()->id(), 403);
        $r->validate(['current_password' => 'required|string|current_password:web'], ['current_password.current_password' => 'Пароль администратора не подошёл.']);
        $profile->update($r->validate(['role' => 'required|in:user,admin']));

        return back();
    }

    public function delete(Review $review)
    {
        $review->delete();

        return back();
    }
}
