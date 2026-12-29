<?php

namespace App\RoadAI\Http;

use App\Models\Profile;
use App\Models\User;
use App\RoadAI\Services\PersonName;
use App\RoadAI\Services\PhoneCode;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;

final class IdentityController
{
    private const NOTICE = 'Если такая почта зарегистрирована, мы отправим ссылку для смены пароля. Проверьте также папку «Спам».';

    private const INVALID = 'Ссылка недействительна или устарела. Запросите новую ссылку.';

    public function login()
    {
        if (Auth::check()) {
            return to_route('ra.account');
        }

        $form = session('form');
        $messages = session('raMessages', []);
        $signup = request()->routeIs('ra.signup') || request()->boolean('signup') || $form === 'register';
        $screen = $signup ? 'roadai.register' : 'roadai.login';

        if (in_array($form, ['login', 'register'], true) && $messages) {
            $errors = new ViewErrorBag;
            $errors->put($form, new MessageBag($messages));

            return view($screen, compact('errors'));
        }

        return view($screen);
    }

    private function fields(Request $r, string $form)
    {
        $rules = ['email' => 'required|string|email|max:200'];
        if ($form === 'login') {
            $rules['password'] = 'required|string|max:256';
        }
        if ($form === 'register') {
            $rules['name'] = $rules['surname'] = PersonName::rules();
            $rules['email'] .= '|unique:users,email';
            $rules['personal_data'] = $rules['terms'] = 'accepted';
        }
        if (in_array($form, ['register', 'reset'], true)) {
            $rules['password'] = ['bail', 'required', 'string', 'min:10', 'confirmed',
                function ($attribute, $value, $fail) {
                    if (strlen($value) > 72) {
                        $fail('Пароль слишком длинный. Максимум 72 байта, кириллица занимает больше одного байта.');
                    }
                }];
        }
        if ($form === 'reset') {
            $rules['token'] = 'required|string|max:256';
        }

        return Validator::make($r->only(array_merge(array_keys($rules), ['password_confirmation'])), $rules, PersonName::messages() + [
            'personal_data.accepted' => 'Подтвердите согласие на обработку персональных данных.',
            'terms.accepted' => 'Для регистрации примите пользовательское соглашение.',
            'name.required' => 'Укажите имя.',

            'email.required' => 'Введите почту.',
            'email.email' => 'Проверьте адрес почты, например name@example.com.',
            'email.max' => 'Сократите адрес до 200 символов.',
            'email.unique' => 'Эта почта уже зарегистрирована. Войдите или восстановите пароль.',
            'password.required' => 'Введите пароль.',
            'password.min' => 'Пароль должен содержать минимум 10 символов.',
            'password.confirmed' => 'Пароли не совпадают. Повторите пароль.',
            'token.*' => self::INVALID,
            'string' => 'Проверьте формат поля.',
        ]);
    }

    private function error(Request $r, string $form, $errors)
    {
        $input = [];
        foreach (['name', 'surname', 'email', 'phone'] as $key) {
            if (is_string($r->input($key))) {
                $input[$key] = mb_substr($r->input($key), 0, 200);
            }
        }

        $messages = is_array($errors) ? $errors : $errors->errors()->toArray();

        return to_route($form === 'register' ? 'ra.signup' : 'ra.login')
            ->withErrors($errors, $form)
            ->withInput($input)
            ->with('form', $form)
            ->with('raMessages', $messages);
    }

    public function authenticate(Request $r)
    {
        $v = $this->fields($r, 'login');
        if ($v->fails()) {
            return $this->error($r, 'login', $v);
        }
        if (! Auth::attemptWhen($v->validated(), fn ($user) => ! Profile::whereKey($user->id)->whereNotNull('suspended_at')->exists())) {
            return $this->error($r, 'login', ['email' => 'Почта или пароль не подошли. Проверьте данные или восстановите пароль.']);
        }
        $r->session()->forget(\App\RoadAI\Services\StaffSession::KEYS);
        $r->session()->regenerate();

        $wanted = $r->session()->pull('url.intended');
        if ($search = $this->searchRedirect($wanted)) {
            return $search;
        }
        foreach (['drivers', 'people', 'ai', 'plan'] as $page) {
            if ($wanted === route('ra.'.$page)) {
                return to_route('ra.'.$page);
            }
        }

        return to_route('ra.account');
    }

    public function register(Request $r)
    {
        $v = $this->fields($r, 'register');
        if ($v->fails()) {
            return $this->error($r, 'register', $v);
        }
        abort_if(auth()->check(), 403);
        $phone = PhoneCode::normalize($r->input('phone'));
        if (! $phone) {
            return $this->error($r, 'register', ['phone' => 'Введите телефон с кодом страны.']);
        }
        if (! PhoneCode::valid($phone, $r->input('otp'))) {
            return $this->error($r, 'register', ['otp' => 'Код неверный или устарел. Проверьте шесть цифр.']);
        }
        try {
            $user = DB::transaction(function () use ($v, $phone) {
                $values = $v->validated();
                $values['name'] = PersonName::join($values);
                unset($values['surname'], $values['personal_data'], $values['terms']);
                $user = User::create($values);
                $user->forceFill([
                    'personal_data_consent_at' => now(),
                    'terms_accepted_at' => now(),
                    'legal_version' => config('vput_legal.version'),
                ])->saveOrFail();
                PhoneCode::bind($user->id, $phone);

                return $user;
            });
        } catch (UniqueConstraintViolationException $e) {
            return $this->error($r, 'register', ['email' => 'Не удалось создать аккаунт. Проверьте номер и почту или войдите.']);
        }
        Auth::login($user);
        $r->session()->regenerate();

        return $this->searchRedirect($r->session()->pull('url.intended'))
            ?? to_route('ra.account', ['setup' => 1]);
    }

    private function searchRedirect(?string $wanted)
    {
        if (! $wanted || ! str_starts_with($wanted, route('ra.drivers').'?')) {
            return null;
        }
        // Rebuild only the local search URL. The drivers action validates these fields.
        parse_str(parse_url($wanted, PHP_URL_QUERY) ?? '', $query);
        return to_route('ra.drivers', \Illuminate\Support\Arr::only($query, [
            'from', 'to', 'seats', 'date', 'max_price', 'verified', 'depart', 'amenities', 'sort', 'page',
        ]));
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return to_route('ra.login');
    }

    public function forgot()
    {
        return view('roadai.forgot');
    }

    public function send(Request $r)
    {
        $v = $this->fields($r, 'forgot');
        if ($v->fails()) {
            return to_route('ra.forgot')->withErrors($v, 'forgot');
        }
        try {
            Password::broker('users')->sendResetLink($v->validated(), function (User $user, string $token) {
                $url = rtrim(config('app.url'), '/').route('ra.reset', ['token' => $token], false);
                $minutes = (int) config('auth.passwords.users.expire');
                $body = "Откройте ссылку и введите почту аккаунта и новый пароль. Ссылка действует $minutes мин.\n\n$url\n\nЕсли вы не запрашивали смену пароля, проигнорируйте это письмо.";
                Mail::raw($body, fn ($m) => $m->to($user->getEmailForPasswordReset())->subject('VPut — восстановление пароля'));
            });
        } catch (\Exception $e) {
            logger()->error('RoadAI password mail failed', ['exception' => $e::class]);
        }

        return to_route('ra.forgot')->with('ok', self::NOTICE);
    }

    public function resetForm(string $token)
    {
        return response()->view('roadai.reset', compact('token'))
            ->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store');
    }

    public function update(Request $r)
    {
        $v = $this->fields($r, 'reset');
        if ($v->fails()) {
            if ($v->errors()->has('token')) {
                return to_route('ra.forgot')->withErrors(['email' => self::INVALID], 'forgot');
            }

            return to_route('ra.reset', ['token' => $r->input('token')])->withErrors($v, 'reset');
        }
        $status = DB::transaction(function () use ($v) {
            $data = $v->validated();
            User::where('email', $data['email'])->lockForUpdate()->first();

            return Password::broker('users')->reset($data, function (User $user, string $password) {
                $user->password = $password;
                $user->setRememberToken(Str::random(60));
                $user->save();
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                        ->where('user_id', $user->getKey())->delete();
                }
                event(new PasswordReset($user));
            });
        });
        if ($status !== Password::PASSWORD_RESET) {
            return to_route('ra.forgot')->withErrors(['email' => self::INVALID], 'forgot');
        }
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return to_route('ra.login')->with('ok', 'Пароль изменён. Войдите с новым паролем.');
    }
}
