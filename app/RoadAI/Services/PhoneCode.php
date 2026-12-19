<?php

namespace App\RoadAI\Services;

use App\RoadAI\Models\Identity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class PhoneCode
{
    public static function key(string $v): string
    {
        return hash_hmac('sha256', $v, config('app.key'));
    }

    public static function normalize($input)
    {
        $number = is_string($input) ? preg_replace('/[ ()-]/', '', trim($input)) : '';
        if (preg_match('/^8[0-9]{10}$/D', $number)) {
            $number = '+7'.substr($number, 1);
        }

        return preg_match('/^\+[1-9][0-9]{7,14}$/D', $number) ? $number : null;
    }

    public static function issue(string $phone): void
    {
        $digest = self::key($phone);
        if (! Cache::add('sms:wait:'.$digest, true, 60) || RateLimiter::tooManyAttempts('sms:day:'.$digest, 6)) {
            throw ValidationException::withMessages(['phone' => 'Подождите минуту. На один номер доступно до 6 отправок за сутки.']);
        }
        if (config('roadclub.sms') === 'smsru' && ! RateLimiter::attempt('sms:total', max(1, (int) config('roadclub.sms_limit')), fn () => true, 86400)) {
            throw ValidationException::withMessages(['phone' => 'Отправка SMS временно недоступна. Попробуйте позже.']);
        }
        RateLimiter::hit('sms:day:'.$digest, 86400);
        $otp = (string) random_int(100000, 999999);
        $driver = config('roadclub.sms');
        $seed = self::key(session()->getId().'|'.(auth()->id() ?? 'new').'|'.$digest);
        Cache::forget('otp:'.$seed);
        try {
            if (app()->environment(['local', 'testing']) && $driver === 'file') {
                $dir = storage_path('app/private/road-sms');
                if (! is_dir($dir)) {
                    mkdir($dir, 0700, true);
                }
                $file = $dir.'/'.substr($digest, 0, 16).'.txt';
                if (file_put_contents($file, substr($phone, -4).' · '.$otp.PHP_EOL, LOCK_EX) === false) {
                    throw new \RuntimeException;
                }
                chmod($file, 0600);
            } elseif ($driver === 'smsru' && filled(config('roadclub.sms_key'))) {
                $number = substr($phone, 1);
                $data = Http::asForm()->timeout(12)->connectTimeout(5)->post('https://sms.ru/sms/send', ['api_id' => config('roadclub.sms_key'), 'to' => $number, 'msg' => "RoadAI. Код $otp на 5 минут. Никому не сообщайте.", 'json' => 1])->throw()->json();
                if (($data['sms'][$number]['status'] ?? null) !== 'OK') {
                    throw new \RuntimeException;
                }
            } else {
                throw new \RuntimeException;
            }
        } catch (\Throwable $e) {
            logger()->warning('RoadAI SMS', ['type' => $e::class]);
            throw ValidationException::withMessages(['phone' => 'SMS не отправлено. Проверьте настройку провайдера или повторите позже.']);
        }
        Cache::put('otp:'.$seed, ['hash' => self::key($seed.$otp), 'until' => time() + 300, 'tries' => 5], 300);
    }

    public static function valid(string $phone, $otp): bool
    {
        $seed = self::key(session()->getId().'|'.(auth()->id() ?? 'new').'|'.self::key($phone));
        $k = 'otp:'.$seed;

        return (bool) Cache::lock($k.':lock', 8)->get(function () use ($seed, $otp, $k) {
            $data = Cache::get($k);
            if (! $data || $data['until'] <= time()) {
                return false;
            }
            if (! is_string($otp) || ! hash_equals($data['hash'], self::key($seed.$otp))) {
                if (--$data['tries'] < 1) {
                    Cache::forget($k);
                } else {
                    Cache::put($k, $data, max(1, $data['until'] - time()));
                }

                return false;
            }
            Cache::forget($k);

            return true;
        });
    }

    public static function bind(int $user, string $phone)
    {
        Identity::updateOrCreate(['user_id' => $user],['phone_key' => self::key($phone), 'phone' => $phone, 'verified_at' => now()]);
    }
}
