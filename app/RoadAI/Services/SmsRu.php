<?php

namespace App\RoadAI\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class SmsRu
{
    private static function request(string $path, #[\SensitiveParameter] string $key, #[\SensitiveParameter] array $body, ?\Closure $report = null, bool $ipv4 = false): array
    {
        if (trim($key) === '') {
            throw new RuntimeException('Не задан ROADAI_SMS_KEY.');
        }
        $timings = [];
        $options = ['on_stats' => static function ($transfer) use (&$timings) {
            $timings = $transfer->getHandlerStats();
        }];
        if ($ipv4) {
            $options['force_ip_resolve'] = 'v4';
        }
        try {
            $r = Http::withOptions($options)->asForm()->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(max(5, min(30, (int) config('roadclub.sms_timeout', 15))))
                ->post('https://sms.ru/'.$path, ['api_id' => $key, 'json' => 1] + $body);
        } catch (ConnectionException $e) {
            $why = match (true) {
                str_contains($e->getMessage(), 'error 6:') => 'DNS',
                str_contains($e->getMessage(), 'error 28:') => 'тайм-аут',
                str_contains($e->getMessage(), 'error 60:') => 'сертификат TLS',
                default => 'соединение'
            };
            if ($report) {
                $stage = match (true) {
                    ! $timings => 'нет данных о фазе запроса',
                    ! empty($timings['starttransfer_time']) => 'чтение ответа',
                    ! empty($timings['appconnect_time']) => 'ожидание ответа',
                    ! empty($timings['connect_time']) => 'TLS',
                    ! empty($timings['namelookup_time']) => 'TCP',
                    default => 'проверить DNS и сеть',
                };
                $report(($ipv4 ? 'IPv4' : 'Авто').' · '.$why.' · '.$stage);
            }
            // Only a balance lookup is safe to repeat after an ambiguous timeout.
            if ($path === 'my/balance' && ! $ipv4 && in_array($why, ['DNS', 'тайм-аут', 'соединение'], true)) {
                if ($report) {
                    $report('Повторная проверка баланса по IPv4.');
                }

                return self::request($path, $key, $body, $report, true);
            }
            throw new RuntimeException('SMS.RU недоступен из контейнера · '.$why);
        }
        if (! $r->successful()) {
            throw new RuntimeException('SMS.RU · HTTP '.$r->status(), $r->status());
        }
        $data = $r->json();
        if (! is_array($data)) {
            throw new RuntimeException('Неверный формат ответа SMS.RU.');
        }
        if (($data['status'] ?? 'OK') !== 'OK') {
            self::fail($data);
        }

        return $data;
    }

    private static function fail(array $data): never
    {
        $code = (int) ($data['status_code'] ?? 0);
        throw new RuntimeException('SMS.RU · код '.$code.'. '.match ($code) {
            200 => 'Проверьте API ID.',201 => 'Недостаточно средств.',202 => 'Проверьте номер телефона.',
            default => 'Проверьте ограничения отправки в кабинете SMS.RU.'
        }, $code);
    }

    public static function balance(#[\SensitiveParameter] string $key, ?\Closure $report = null): float
    {
        $data = self::request('my/balance', $key, [], $report);
        if (! is_numeric($data['balance'] ?? null)) {
            self::fail($data);
        }

        return (float) $data['balance'];
    }

    public static function send(string $phone, #[\SensitiveParameter] string $code): void
    {
        $to = substr($phone, 1);
        $data = self::request('sms/send', (string) config('roadclub.sms_key'), ['to' => $to, 'msg' => "VPut. Код $code на 5 минут. Никому не сообщайте."]);
        $item = $data['sms'][$to] ?? [];
        if (! is_array($item) || ($item['status'] ?? null) !== 'OK') {
            self::fail(is_array($item) ? $item : []);
        }
    }

    public static function settings(#[\SensitiveParameter] string $env, #[\SensitiveParameter] string $key): string
    {
        if (! preg_match('/^[a-zA-Z0-9_-]{10,160}$/D', $key)) {
            throw new RuntimeException('Проверьте формат API ID.');
        }
        $env = preg_replace('/^[ \t]*(?:export[ \t]+)?ROADAI_SMS_(?:DRIVER|KEY)[ \t]*=.*(?:\R|$)/m', '', $env);

        return rtrim($env, "\r\n")."\nROADAI_SMS_DRIVER=smsru\nROADAI_SMS_KEY=".$key."\n";
    }
}
