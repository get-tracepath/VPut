<?php

namespace App\RoadAI\Http;

use App\Models\Member;
use App\Models\Profile;
use App\Models\Review;
use App\Models\Trip;
use App\Models\User;
use App\RoadAI\Services\StaffAudit;
use App\RoadAI\Services\StaffTotp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AdminController
{
    public function authenticate(Request $r)
    {
        $data = $r->validate(['email' => 'required|email|max:200', 'password' => 'required|string|max:256']);
        $otp = config('roadai.staff_totp') ? $r->validate(['otp' => 'required|digits:6'])['otp'] : null;
        if (! auth()->attemptWhen($data, fn ($user) => Profile::whereKey($user->id)->where('role', 'admin')->whereNull('suspended_at')->exists())) {
            return to_route('staff.login')->withErrors(['email' => 'Проверьте данные и права администратора.'])->withInput($r->only('email'));
        }
        $version = $otp === null ? null : StaffTotp::verify((int) auth()->id(), (string) $otp);
        if ($otp !== null && ! $version) {
            auth()->logout();
            $r->session()->invalidate();
            $r->session()->regenerateToken();

            return to_route('staff.login')->withErrors(['email' => 'Проверьте данные и код приложения-аутентификатора.'])->withInput($r->only('email'));
        }
        $r->session()->regenerate();
        $r->session()->forget(['staff_password_at', 'staff_version', 'staff_2fa_at']);
        $r->session()->put('staff_id', auth()->id());
        if ($version !== null) {
            $r->session()->put(['staff_version' => $version, 'staff_2fa_at' => now()->timestamp]);
        } else {
            $r->session()->put('staff_password_at', now()->timestamp);
        }
        StaffAudit::record('login', 'user', auth()->id());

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
        $filters = $r->validate([
            'q' => 'nullable|string|max:100',
            'role_filter' => 'nullable|in:user,admin,blocked',
            'trip_q' => 'nullable|string|max:100',
            'trip_state' => 'nullable|in:overdue,open,closed,in_progress,awaiting,disputed,done,cancelled',
            'request_state' => 'nullable|in:pending,accepted,declined',
            'sos_state' => 'nullable|in:open,resolved',
            'report_state' => 'nullable|in:open,resolved',
        ]);
        $q = $filters['q'] ?? '';
        $users = User::leftJoin('ra_profiles as p', 'users.id', '=', 'p.user_id')
            ->select('users.id as user_id', 'name', 'email', 'p.role', 'p.suspended_at', 'users.created_at')
            ->selectSub(Trip::selectRaw('count(*)')->whereColumn('ra_trips.user_id', 'users.id')->where('status', '!=', 'private'), 'trip_count')
            ->when($q !== '', fn ($s) => $s->where(fn ($v) => $v->where('name', 'like', "%$q%")->orWhere('email', 'like', "%$q%")));
        match ($filters['role_filter'] ?? '') {
            'admin' => $users->where('p.role', 'admin'),
            'user' => $users->where(fn ($s) => $s->where('p.role', 'user')->orWhereNull('p.role'))->whereNull('p.suspended_at'),
            'blocked' => $users->whereNotNull('p.suspended_at'),
            default => null,
        };
        $users = $users->orderByDesc('users.id')->paginate(15)->withQueryString();
        $trips = Trip::with(['points', 'owner', 'members'])->withCount('members')->where('status', '!=', 'private');
        $tripQ = $filters['trip_q'] ?? '';
        if ($tripQ !== '') {
            $trips->where(function ($s) use ($tripQ) {
                $s->whereHas('points', fn ($p) => $p->where('name', 'like', "%$tripQ%"))
                    ->orWhereHas('owner', fn ($u) => $u->where('name', 'like', "%$tripQ%"));
            });
        }
        match ($filters['trip_state'] ?? '') {
            'open', 'closed' => $trips->where('status', $filters['trip_state'])->whereNull('cancelled_at')->whereNull('completed_at')->whereNull('started_at'),
            'overdue' => $trips->whereNull('completed_at')->whereNull('cancelled_at')->whereNull('arrival_requested_at')
                ->where(fn ($q) => $q->whereNotNull('overdue_notice_at')->orWhereNotNull('passenger_notice_at')
                    ->orWhere(fn ($p) => $p->whereNull('started_at')->whereNot(fn ($x) => $x->upcoming()))),
            'in_progress' => $trips->whereNotNull('started_at')->whereNull('arrival_requested_at')->whereNull('cancelled_at')->whereNull('completed_at'),
            'awaiting' => $trips->whereNotNull('arrival_requested_at')->whereNull('cancelled_at')->whereNull('completed_at')->whereDoesntHave('members', fn ($q) => $q->whereNotNull('arrival_disputed_at')->whereNull('arrival_resolved_at')),
            'disputed' => $trips->whereNull('cancelled_at')->whereNull('completed_at')->whereHas('members', fn ($q) => $q->whereNotNull('arrival_disputed_at')->whereNull('arrival_resolved_at')),
            'done' => $trips->whereNotNull('completed_at')->whereNull('cancelled_at'),
            'cancelled' => $trips->whereNotNull('cancelled_at'),
            default => null,
        };
        $trips = $trips->latest('id')->paginate(15, ['*'], 'trips')->withQueryString();
        $bookings = Member::with(['user', 'trip.points', 'trip.owner'])->whereHas('trip', fn ($q) => $q->where('status', '!=', 'private'))
            ->when(isset($filters['request_state']), fn ($q) => $q->where('status', $filters['request_state']))
            ->latest('id')->paginate(15, ['*'], 'bookings')->withQueryString();
        $today = today();
        $groups = User::where('created_at', '>=', $today->copy()->subDays(29))->selectRaw('date(created_at) as day, count(*) as n')->groupByRaw('date(created_at)')->pluck('n', 'day');
        $series = collect(range(29, 0))->mapWithKeys(function ($n) use ($groups) {
            $day = today()->subDays($n)->toDateString();

            return [$day => (int) ($groups[$day] ?? 0)];
        });
        $tripSeries = Trip::where('status', '!=', 'private')->where('created_at', '>=', $today->copy()->subDays(6))
            ->selectRaw('date(created_at) as day, count(*) as n')->groupByRaw('date(created_at)')->pluck('n', 'day');
        $active = Trip::whereNull('cancelled_at')->whereNull('completed_at')->where('status', '!=', 'private');
        $alerts = DB::table('ra_distress')->join('users', 'users.id', '=', 'ra_distress.user_id')->select('ra_distress.*', 'users.name')
            ->when(($filters['sos_state'] ?? '') === 'open', fn ($q) => $q->whereNull('resolved_at'))
            ->when(($filters['sos_state'] ?? '') === 'resolved', fn ($q) => $q->whereNotNull('resolved_at'))
            ->orderByRaw('CASE WHEN resolved_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('ra_distress.id')->paginate(12, ['*'], 'alerts')->withQueryString();
        $stats = ['Пользователи' => User::count(), 'Активные поездки' => (clone $active)->count(), 'Открыт набор' => $active->where('status', 'open')->count(), 'Завершены' => Trip::whereNull('cancelled_at')->where('status', '!=', 'private')->whereNotNull('completed_at')->count(), 'Все заявки' => Member::count(), 'Регистрации · 7 дней' => $series->slice(-7)->sum(), 'Регистрации · 30 дней' => $series->sum(), 'Открытые SOS' => DB::table('ra_distress')->whereNull('resolved_at')->count(), 'Открытые жалобы' => DB::table('ra_reports')->whereNull('resolved_at')->count(), 'Заблокированы' => Profile::whereNotNull('suspended_at')->count(), 'Заявки · 30 дней' => Member::where('created_at', '>=', $today->copy()->subDays(29))->count(), 'Администраторы' => Profile::where('role', 'admin')->count()];
        $requests = Member::selectRaw('status,count(*) as n')->groupBy('status')->pluck('n', 'status');
        $reports = DB::table('ra_reports')
            ->when(($filters['report_state'] ?? 'open') === 'open', fn ($q) => $q->whereNull('resolved_at'), fn ($q) => $q->whereNotNull('resolved_at'))
            ->orderByDesc('urgent')->latest('id')->paginate(15, ['*'], 'reports')->withQueryString();
        $reviews = Review::latest('id')->paginate(15, ['*'], 'reviews');
        $metrics=DB::table('ra_metrics')->where('day',today()->toDateString())->orderBy('operation')->get();
        $usage = DB::table('ra_api_usage')->orderByDesc('day')->orderBy('service')->limit(90)->get();
        $audit = DB::table('ra_staff_audit')->latest('id')->paginate(20, ['*'], 'audit')->withQueryString();

        $arrivalDisputes = Member::with(['user', 'trip.points', 'trip.owner'])->whereNotNull('arrival_disputed_at')->whereNull('arrival_resolved_at')
            ->whereHas('trip', fn ($q) => $q->whereNull('cancelled_at')->whereNull('completed_at'))->oldest('arrival_disputed_at')->paginate(15, ['*'], 'disputes')->withQueryString();

        return view('roadai.admin', compact('metrics','arrivalDisputes', 'requests', 'stats', 'series', 'tripSeries', 'alerts', 'q', 'users', 'trips', 'reviews', 'filters', 'bookings', 'reports', 'audit', 'usage'));
    }

    public function cancelOverdue(Request $request,Trip $trip)
    {
        $request->validate(['current_password'=>'required|current_password:web','reason'=>'required|in:abandoned,no_departure']);
        DB::transaction(function () use ($trip,$request) {
            $t=Trip::lockForUpdate()->findOrFail($trip->id);
            abort_if($t->user_id==auth()->id() || $t->accepted()->contains('user_id',auth()->id()),403);
            abort_if($t->state()!=='active' || $t->arrival_requested_at ||
                $t->departureTime()->addMinutes((int)$t->minutes)->addHours(48)->isFuture() ||
                $t->started_at?->gt(now()->subHours(48)) ||
                DB::table('ra_distress')->where('trip_id',$t->id)->whereNull('resolved_at')->exists(),409);
            $t->update(['status'=>'closed','cancelled_at'=>now(),'share'=>null]);
            $t->members()->where('status','pending')->update(['status'=>'declined']);
            \App\RoadAI\Services\TripLifecycle::record($t,'staff_cancelled');
            StaffAudit::record('cancel_overdue','trip',$t->id,['reason'=>$request->input('reason')]);
            \App\RoadAI\Services\TripEvents::emit($t,'cancelled',$t->user_id);
            foreach ($t->members->whereIn('status',['pending','accepted']) as $m) {
                \App\RoadAI\Services\TripEvents::emit($t,'cancelled',$m->user_id,$m);
            }
        });
        return back()->with('ok','Поездка отменена. Данные и обращения сохранены.');
    }

    public function assign(Request $request,int $id)
    {
        $data=$request->validate(['urgent'=>'required|boolean']);
        DB::transaction(function () use ($id,$data) {
            $q=DB::table('ra_reports')->where('id',$id)->whereNull('resolved_at');
            $report=$q->lockForUpdate()->first();
            abort_unless($report,409);
            abort_if(in_array(auth()->id(),[$report->target_id,$report->user_id]),403);
            $q->update(['assigned_to'=>auth()->id(),'urgent'=>$data['urgent']]);
            StaffAudit::record('report_assigned','report',$id,['urgent'=>(bool)$data['urgent']]);
        });
        return back()->with('ok','Жалоба закреплена за вами.');
    }

    public function block(Request $r, User $user)
    {
        $r->validate(['blocked' => 'required|boolean','reason'=>'nullable|in:spam,abuse,impersonation,review,other']);
        abort_if($user->id == auth()->id(), 403);
        DB::transaction(function () use ($user, $r) {
            User::lockForUpdate()->findOrFail($user->id);
            Profile::firstOrCreate(['user_id' => $user->id], ['preferences_saved' => false, 'city' => '', 'budget' => 0, 'pace' => '', 'lodging' => '']);
            $p = Profile::lockForUpdate()->findOrFail($user->id);
            abort_if($p->role === 'admin', 403);
            $p->forceFill(['suspended_at' => $r->boolean('blocked') ? now() : null])->save();
            StaffAudit::record('access_changed', 'user', $user->id, ['blocked' => $r->boolean('blocked'),'reason'=>$r->input('reason','other')]);
        });

        logger()->notice('VPut staff access changed', ['actor' => auth()->id(), 'target' => $user->id, 'blocked' => $r->boolean('blocked')]);

        return back()->with('ok', 'Доступ обновлён.');
    }

    public function hide(Trip $trip)
    {
        $response = DB::transaction(function () use ($trip) {
            $result = app(CommunityController::class)->close($trip);
            StaffAudit::record('trip_closed', 'trip', $trip->id);

            return $result;
        });
        logger()->notice('VPut staff trip closed', ['actor' => auth()->id(), 'trip' => $trip->id]);

        return $response;
    }

    public function resolveArrival(Request $r, Trip $trip, \App\RoadAI\Services\TripLifecycle $lifecycle)
    {
        $d = $r->validate(['member' => 'required|integer', 'decision' => 'required|in:confirmed,not_travelled']);
        $lifecycle->resolve($trip, (int) $d['member'], $d['decision']);

        return redirect(route('staff.home').'#arrival-disputes')->with('ok', 'Решение сохранено.');
    }

    public function destroy(Request $r, Trip $trip)
    {
        $r->validate(['current_password' => 'required|string|current_password:web']);
        DB::transaction(function () use ($trip) {
            $t = Trip::lockForUpdate()->findOrFail($trip->id);
            abort_if($t->status !== 'closed' || ($t->started_at && ! $t->completed_at && ! $t->cancelled_at) || DB::table('ra_distress')->where('trip_id', $t->id)->whereNull('resolved_at')->exists(), 409);
            $t->delete();
            StaffAudit::record('trip_deleted', 'trip', $trip->id);
        });

        logger()->notice('VPut staff trip deleted', ['actor' => auth()->id(), 'trip' => $trip->id]);

        return to_route('staff.home')->with('ok', 'Поездка удалена.');
    }

    public function signal(Trip $trip)
    {
        DB::transaction(function () use ($trip) {
            $t = Trip::lockForUpdate()->findOrFail($trip->id);
            Gate::authorize('signal', $t);
            $keys = ['user_id' => auth()->id(), 'trip_id' => $t->id];
            if (! DB::table('ra_distress')->where($keys)->whereNull('resolved_at')->exists()) {
                DB::table('ra_distress')->insert($keys + ['created_at' => now(), 'updated_at' => now()]);
            }
        });

        return back()->with('ok', 'Сигнал записан для модератора. Экстренные службы не вызваны.');
    }

    public function resolve(int $id)
    {
        DB::transaction(function () use ($id) {
            abort_unless(DB::table('ra_distress')->where('id', $id)->whereNull('resolved_at')->update(['resolved_at' => now(), 'resolved_by' => auth()->id(), 'updated_at' => now()]), 404);
            StaffAudit::record('sos_resolved', 'signal', $id);
        });
        logger()->notice('VPut staff SOS resolved', ['actor' => auth()->id(), 'signal' => $id]);

        return back()->with('ok', 'Сигнал обработан.');
    }

    public function role(Request $r, Profile $profile)
    {
        abort_if($profile->suspended_at || $profile->user_id == auth()->id(), 403);
        $r->validate(['current_password' => 'required|string|current_password:web'], ['current_password.current_password' => 'Пароль администратора не подошёл.']);
        $role = $r->validate(['role' => 'required|in:user,admin'])['role'];
        DB::transaction(function () use ($profile, $role) {
            $locked = Profile::lockForUpdate()->findOrFail($profile->user_id);
            abort_if($locked->suspended_at || $locked->user_id == auth()->id(), 403);
            $locked->forceFill(['role' => $role])->save();
            if ($role !== 'admin') {
                DB::table('ra_staff_totp')->where('user_id', $locked->user_id)->delete();
            }
            StaffAudit::record('role_changed', 'user', $locked->user_id, ['role' => $role]);
        });
        logger()->notice('VPut staff role changed', ['actor' => auth()->id(), 'target' => $profile->user_id, 'role' => $role]);

        return back();
    }

    public function delete(Review $review)
    {
        DB::transaction(function () use ($review) {
            $review->delete();
            StaffAudit::record('review_deleted', 'review', $review->id);
        });
        logger()->notice('VPut staff review deleted', ['actor' => auth()->id(), 'review' => $review->id]);

        return back();
    }
}

