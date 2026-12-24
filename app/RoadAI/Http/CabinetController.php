<?php

namespace App\RoadAI\Http;

use App\RoadAI\Models\Identity;
use App\RoadAI\Services\PersonName;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CabinetController
{
    public function delete(Request $r)
    {
        $r->validate(['current_password' => 'required|string|current_password:web', 'confirm_delete' => 'accepted']);
        $id = (int) $r->user()->id;
        $photos = DB::transaction(function () use ($id) {
            $user = \App\Models\User::lockForUpdate()->findOrFail($id);
            $profile = \App\Models\Profile::lockForUpdate()->findOrFail($id);
            abort_if($profile->role === 'admin', 403);
            $active = \App\Models\Trip::whereNull('cancelled_at')->whereNull('completed_at')->where('status', '!=', 'private');
            if ((clone $active)->where('user_id', $id)->exists() || (clone $active)->whereHas('members', fn ($q) => $q->where('user_id', $id)->where('status', 'accepted'))->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['confirm_delete' => 'Сначала завершите свои поездки или откажитесь от принятых заявок.']);
            }
            DB::table('ra_votes')->where('user_id',$id)->delete();
            DB::table('ra_proposals')->where('user_id',$id)->update(['body'=>encrypt('Удалено автором')]);
            DB::table('ra_saved')->where('user_id',$id)->delete();
            $identity = Identity::find($id);
            $paths = \App\Models\Car::where('user_id', $id)->pluck('image_path')->push($identity?->photo);
            \App\Models\Trip::where('user_id', $id)->where('status', 'private')->delete();
            \App\Models\Trip::where('user_id', $id)->update(['share' => null, 'driver_note' => null]);
            \App\Models\Member::where('user_id', $id)->where('status', 'pending')->update(['status' => 'declined', 'withdrawn_at' => now()]);
            \App\Models\Member::where('user_id', $id)->update(['passenger_note' => null]);
            \App\Models\Car::where('user_id', $id)->delete();
            $identity?->delete();
            $profile->forceFill(['city' => '', 'pace' => '', 'budget' => 0, 'lodging' => '', 'interests' => [], 'bio' => null, 'accessible' => false, 'preferences_saved' => false, 'suspended_at' => now()])->save();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $user->forceFill(['name' => 'Удалённый пользователь', 'email' => Str::uuid().'@deleted.invalid', 'email_verified_at' => null, 'password' => Str::random(60), 'remember_token' => null])->save();
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))->where('user_id', $id)->delete();
            }

            return $paths->filter()->all();
        });
        \Illuminate\Support\Facades\Storage::disk('local')->delete($photos);
        auth()->logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return to_route('ra.home')->with('ok', 'Аккаунт закрыт, профиль обезличен.');
    }

    public function name(Request $r)
    {
        $rules = PersonName::rules();
        $input = $r->validate(['name' => $rules, 'surname' => $rules], PersonName::messages());
        $data = ['name' => PersonName::join($input)];
        if ($r->user()->name !== $data['name']) {
            DB::transaction(function () use ($r, $data) {
                $r->user()->update($data);
                Identity::mine()->forceFill(['license' => 'none'])->save();
            });
        }

        return to_route('ra.account')->with('ok', 'Имя обновлено.');
    }

    public function password(Request $r)
    {
        $r->validate([
            'current_password' => 'required|string|current_password:web',
            'password' => ['required', 'string', 'confirmed', 'min:10', 'different:current_password', function ($k, $v, $fail) {
                if (is_string($v) && strlen($v) > 72) {
                    $fail('Пароль должен занимать не более 72 байт.');
                }
            }],
        ], ['required' => 'Заполните все поля пароля.', 'current_password.current_password' => 'Текущий пароль не подошёл.',
            'password.min' => 'Нужно минимум 10 символов.', 'password.different' => 'Выберите другой пароль.', 'password.confirmed' => 'Пароли не совпадают.']);
        DB::transaction(function () use ($r) {
            $user = $r->user();
            $user->password = $r->input('password');
            $user->setRememberToken(Str::random(60));
            $user->save();
            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
        });
        $r->session()->regenerate(true);

        return to_route('ra.account')->with('ok', 'Пароль изменён.');
    }
}

