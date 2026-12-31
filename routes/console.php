<?php

use App\RoadAI\Services\SmsRu;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('roadai:sms {--setup : Записать проверенный API ID в локальный .env}', function () {
    $setup = $this->option('setup');
    if ($setup && ! app()->environment('local')) {
        $this->error('Настройка разрешена только в локальном окружении.');

        return 1;
    }
    $key = (string) config('roadclub.sms_key');
    if ($setup) {
        $file = app()->environmentFilePath();
        if (is_link($file) || ! is_file($file) || ! is_writable($file)) {
            $this->error('Проверьте права на локальный .env.');

            return 1;
        }
        $env = file_get_contents($file);
        $key = trim((string) $this->secret('API ID из личного кабинета SMS.RU'.($key !== '' ? ' (Enter — использовать текущий)' : ''), false)) ?: $key;
    } else {
        $this->line('Драйвер · '.config('roadclub.sms'));
        if (config('roadclub.sms') !== 'smsru') {
            $this->warn('Файловый режим не отправляет SMS. Запустите roadai:sms --setup.');

            return 1;
        }
    }
    try {
        if ($setup) {
            $updated = SmsRu::settings($env, $key);
        }
        $balance = SmsRu::balance($key, fn (string $message) => $this->warn($message));
        $this->info('API ID принят. Баланс · '.$balance.'. Сообщения не отправлялись.');
        if ($balance <= 0) {
            $this->warn('Для платных отправок пополните баланс.');
        }
        if ($setup) {
            $tmp = tempnam(dirname($file), '.sms-');
            try {
                if (! $tmp || ! chmod($tmp, 0600) || file_put_contents($tmp, $updated, LOCK_EX) !== strlen($updated) || file_get_contents($file) !== $env || ! rename($tmp, $file)) {
                    throw new RuntimeException('Не удалось обновить .env. Проверьте доступ и повторите.');
                }
            } finally {
                if ($tmp && file_exists($tmp)) {
                    unlink($tmp);
                }
            }
            $this->call('config:clear');
            $this->info('Настройки сохранены. Проверьте драйвер командой sail artisan roadai:sms.');
        }
    } catch (RuntimeException $e) {
        $this->error($e->getMessage());

        return 1;
    }

    return 0;
})->purpose('Проверить подключение к SMS.RU без отправки кода');


Artisan::command('vput:admin {user_id : ID пользователя в таблице users}', function () {
    $id = filter_var($this->argument('user_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (! $id || ! \App\Models\User::whereKey($id)->exists()) {
        $this->error('Пользователь не найден.');

        return 1;
    }
    if (! $this->confirm('Назначить пользователю №'.$id.' права администратора?')) {
        return 1;
    }
    $granted = \Illuminate\Support\Facades\DB::transaction(function () use ($id) {
        \App\Models\User::lockForUpdate()->findOrFail($id);
        $profile = \App\Models\Profile::firstOrCreate(['user_id' => $id], ['city' => '', 'budget' => 0, 'pace' => '', 'lodging' => '', 'preferences_saved' => false]);
        $profile = \App\Models\Profile::lockForUpdate()->findOrFail($profile->user_id);
        if ($profile->suspended_at) {
            return false;
        }
        $profile->forceFill(['role' => 'admin'])->save();
        \App\RoadAI\Services\StaffAudit::record('role_changed', 'user', $id, ['role' => 'admin']);

        return true;
    });
    if (! $granted) {
        $this->error('Заблокированному пользователю нельзя назначить права.');

        return 1;
    }
    $this->info('Права назначены. Войдите отдельно через /admin/login.');

    return 0;
})->purpose('Назначить администратора через доверенную консоль');

Artisan::command('vput:admin-totp {user_id} {--rotate}', function () {
    $id = filter_var($this->argument('user_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (! $id || ! \App\Models\Profile::whereKey($id)->where('role', 'admin')->whereNull('suspended_at')->exists()) {
        $this->error('Активный администратор не найден.');
        return 1;
    }
    if (! $this->confirm('Выпустить секрет TOTP? При ротации старый код перестанет работать.')) {
        return 1;
    }
    $secret = \App\RoadAI\Services\StaffTotp::enroll($id, (bool) $this->option('rotate'));
    if (! $secret) {
        $this->error('TOTP уже настроен. Для замены используйте --rotate.');
        return 1;
    }
    $this->line('Добавьте вручную в приложение-аутентификатор (TOTP, SHA1, 6 цифр, 30 секунд):');
    $this->line($secret);
    $this->warn('Не пересылайте секрет и не сохраняйте его в Git. Очистите историю вывода терминала.');
    return 0;
})->purpose('Настроить второй фактор администратора');

Artisan::command('vput:sanitize-car-photos {--apply : Перекодировать старые фотографии}', function () {
    $pending = \App\RoadAI\Services\CarPhotoSanitizer::pending();
    $this->info('Фотографии для проверки: '.$pending->count());
    if (! $this->option('apply')) {
        $this->comment('Предпросмотр. Ничего не изменено. Используйте --apply после резервного копирования.');
        return 0;
    }
    if (! $this->confirm('Перекодировать старые фотографии и заменить оригиналы?')) {
        return 1;
    }
    $done = $failed = 0;
    $pending->chunkById(50, function ($cars) use (&$done, &$failed) {
        foreach ($cars as $car) {
            try {
                \App\RoadAI\Services\CarPhotoSanitizer::sanitize($car) ? $done++ : $failed++;
            } catch (\Throwable $e) {
                $failed++;
                logger()->warning('VPut car photo sanitation', ['car_id' => $car->id, 'type' => $e::class]);
            }
        }
    });
    $this->info("Перекодировано: $done. Пропущено или не удалось: $failed.");
    return $failed ? 1 : 0;
})->purpose('Удалить метаданные старых фотографий автомобилей');


Artisan::command('vput:finalize-trips', function () {
    $lifecycle = app(\App\RoadAI\Services\TripLifecycle::class);
    $lifecycle->remindPending();
    $count = $lifecycle->finalizeExpired();
    $this->info('Завершено поездок: '.$count);
})->purpose('Завершить поездки с истёкшим сроком подтверждения без открытых споров или SOS');

\Illuminate\Support\Facades\Schedule::command('vput:finalize-trips')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('vput:check-tolls', function () {
    $status = app(\App\RoadAI\Services\TollMonitor::class)->check();
    $this->info($status);
    return $status === 'ok' ? 0 : 1;
})->purpose('Сверить тарифные документы СЗКК');

\Illuminate\Support\Facades\Schedule::command('vput:check-tolls')->dailyAt('04:20')->withoutOverlapping();

Artisan::command('vput:check-road-prices', function () {
    $report = app(\App\RoadAI\Services\RoadPriceWatch::class)->check();
    $this->info(sprintf('М-роуд %s. Совпало %d, изменилось %d, не проверено %d.',
        $report['mroad'], count($report['verified']), count($report['changed']), count($report['missing'])));
    return $report['mroad'] === 'ok' && ! $report['missing'] && ! $report['changed'] ? 0 : 1;
})->purpose('Сверить таблицы М-роуд и контрольные поездки Автодора');

\Illuminate\Support\Facades\Schedule::command('vput:check-road-prices')->dailyAt('06:10')
    ->timezone('Europe/Moscow')->withoutOverlapping(40)->runInBackground();
