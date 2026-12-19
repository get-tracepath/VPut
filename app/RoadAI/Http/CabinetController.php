<?php

namespace App\RoadAI\Http;

use App\RoadAI\Models\Identity;
use App\RoadAI\Services\PersonName;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CabinetController
{
    public function name(Request $r)
    {
        $rules = PersonName::rules();
        $input = $r->validate(['name' => $rules, 'surname' => $rules], PersonName::messages());
        $data = ['name' => PersonName::join($input)];
        if ($r->user()->name !== $data['name']) {
            DB::transaction(function () use ($r, $data) {
                $r->user()->update($data);
                Identity::mine()->update(['passport' => 'none', 'license' => 'none']);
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
