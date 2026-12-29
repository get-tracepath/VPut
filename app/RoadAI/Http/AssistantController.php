<?php

namespace App\RoadAI\Http;

use App\RoadAI\Services\AssistantDestination;
use App\RoadAI\Services\AssistantProvider;
use App\RoadAI\Services\CityPair;
use App\RoadAI\Services\RouteEnds;
use App\RoadAI\Services\TripWeather;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Cache;

class AssistantController
{
    private function key(): string
    {
        return 'roadchat.'.auth()->id();
    }

    private function conversations(Request $r): array
    {
        $chats = $r->session()->get($this->key().'.threads', []);
        $legacy = $r->session()->get($this->key(), []);
        if (isset($legacy[0]['question'])) {
            $chats['main'] = $legacy;
        }

        return $chats;
    }

    private function thread(Request $r): string
    {
        return $r->validate(['thread' => ['sometimes', 'string', 'regex:/^(main|t[a-f0-9]{24})$/D']])['thread'] ?? 'main';
    }

    public function index(Request $r, AssistantProvider $ai)
    {
        return view('roadai.ai', ['chats' => $this->conversations($r), 'aiProvider' => $ai->name(), 'aiConfigured' => $ai->configured()]);
    }

    public function clear(Request $r)
    {
        $chats = $this->conversations($r);
        unset($chats[$this->thread($r)]);
        $r->session()->put($this->key(), ['threads' => $chats]);

        return $r->expectsJson() ? response()->noContent() : to_route('ra.ai');
    }

    public function ask(Request $r, AssistantProvider $ai, TripWeather $weather, AssistantDestination $destination)
    {
        $prompt = $r->validate(['avoid' => 'sometimes|boolean', 'weather' => 'sometimes|boolean', 'includeForecast' => 'sometimes|boolean', 'stops' => 'sometimes|boolean', 'prompt' => 'required|string|max:1500'])['prompt'];
        $lock = Cache::lock('vput:ai:request:'.$r->user()->id, 180);
        if (! $lock->get()) {
            return ['answer' => 'Предыдущий запрос ещё обрабатывается. Подождите немного.', 'points' => [], 'source' => 'RoadAI', 'failure' => 'busy'];
        }
        try {
            return $this->handleAsk($r, $ai, $weather, $destination, $prompt);
        } finally {
            $lock->release();
        }
    }

    private function handleAsk(Request $r, AssistantProvider $ai, TripWeather $weather, AssistantDestination $destination, string $prompt): array
    {
        $profile = $r->attributes->get('raProfile')->only(['city', 'interests', 'pace', 'budget', 'lodging', 'accessible', 'preferences_saved']);
        $profile['preferences_saved'] = (bool) ($profile['preferences_saved'] ?? false);
        $chats = $this->conversations($r);
        $thread = $this->thread($r);
        $history = $chats[$thread] ?? [];
        if (! $history && count($chats) >= 12) {
            return ['answer' => 'Сохранено 12 диалогов. Удалите ненужный чат, чтобы начать новый.', 'points' => [], 'failure' => 'threads'];
        }
        $d = $r->validate(['lat' => 'nullable|required_with:lon|numeric|between:-85,85', 'lon' => 'nullable|required_with:lat|numeric|between:-180,180']);
        $ctx = compact('prompt', 'profile', 'history');
        $line = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($prompt)));
        $confirm = in_array($line, ['давай', 'да', 'поехали', 'составь маршрут', 'построй маршрут', 'добавь маршрут'], true);
        $previous = end($history) ?: [];
        $active = null;
        foreach (array_reverse($history) as $turn) {
            if (! empty($turn['routeDraft'])) {
                break;
            }
            if (count($turn['points'] ?? []) >= 2) {
                $active = $turn;
                $ctx['active_route'] = array_column($turn['points'], 'name');
                break;
            }
        }
        $local = $this->localReply($prompt);
        if ($active && preg_match('/^(а )?(обратно|назад|обратный маршрут|построй обратный маршрут|повтори маршрут|покажи маршрут|покажи маршрут снова)$/u', $line)) {
            $reverse = ! str_contains($line, 'повтори') && ! str_contains($line, 'покажи');
            $points = $reverse ? array_reverse($active['points']) : $active['points'];
            $local = ['answer' => implode(' → ', array_column($points, 'name')), 'points' => $points, 'source' => 'RoadAI'];
        }
        $confirmed = $confirm && count($previous['points'] ?? []) >= 2;
        if (! $local && ! $confirmed && $ai->configured()) {
            $daily = max(1, (int) config('roadai.ai_daily_limit', 30));
            $key = 'vput:ai:daily:'.auth()->id().':'.now()->toDateString();
            if (! RateLimiter::attempt($key, $daily, fn () => true, 86400)) {
                return ['answer' => 'Дневной лимит ИИ исчерпан. Продолжите завтра или откройте планировщик.', 'points' => [], 'source' => 'RoadAI', 'failure' => 'daily_limit'];
            }
            if (! \App\RoadAI\Services\ApiQuota::reserve('ai', (int) config('roadai.ai_global_daily_limit', 100))) {
                return ['answer' => 'Общий дневной лимит ИИ исчерпан. Продолжите завтра.', 'points' => [], 'source' => 'RoadAI', 'failure' => 'global_limit'];
            }
        }
        $weatherPrompt = $confirm && isset($previous['question']) ? $previous['question'] : $prompt;
        if ($active && preg_match('/^(а )?(какая |как |что |будет )?(там|погода там|по пути|по маршруту)\b/u', $line) && ! CityPair::contextPair($prompt)) {
            $weatherPrompt = $active['points'][0]['name'].' — '.last($active['points'])['name'];
        }
        $forecast = $r->boolean('includeForecast', true);
        $includeWeather = $forecast && (! $local || ! empty($local['points']));
        $ctx += $weather->context($d, (string) $profile['city'], $weatherPrompt, $includeWeather);
        $ctx['timezone'] = config('roadclub.zone');
        $ctx['weather_enabled'] = $forecast;
        $ctx['prefer_free_roads'] = $r->boolean('avoid');
        $ctx['suggest_stops'] = $r->boolean('stops');
        $ctx['cars'] = ($local || $confirmed) ? [] : \App\Models\Car::where('user_id', $r->user()->id)->orderBy('id')->limit(5)->get(['model', 'fuel', 'consumption'])->toArray();
        if ($ctx['cars'] && ($includeWeather || CityPair::read($weatherPrompt) || preg_match('/маршрут|поезд|поех|выходн|отдых|топлив|бензин|бюджет/ui', $weatherPrompt))) {
            $ctx['fuel_quote'] = app(\App\RoadAI\Services\FuelPrices::class)->cachedForCity((string) $profile['city']);
        }
        if ($confirmed) {
            $answer = ['answer' => 'Маршрут готов к просмотру. Нажмите «Добавить маршрут», чтобы рассчитать дорогу и бюджет.', 'points' => $previous['points'], 'source' => 'RoadAI', 'alternatives' => $previous['alternatives'] ?? []];
        } else {
            $answer = $local ?? $this->reply($ai, $ctx);
        }
        if (! isset($answer['failure']) && ($answer['source'] ?? '') === 'Alice AI' && ! empty($answer['points'])) {
            $verified = $destination->verify($answer['points'], $ctx['origin']);
            $answer['points'] = $verified['points'];
            if ($verified['draft']) {
                $answer['routeDraft'] = $verified['draft'];
                $answer['answer'] .= "\nУточните неподтверждённые точки в планировщике.";
            }
        }
        if (! isset($answer['failure']) && empty($answer['points']) && empty($answer['routeDraft']) && ! empty($ctx['origin'])) {
            $isTravel = $confirm || preg_match('/маршрут|поезд|поех|выходн|отдых|куда|отпуск|где побывать/ui', $prompt);
            if ($isTravel || ! empty($answer['destination'])) {
                $name = $answer['destination'] ?? '';
                if ($name !== '' && ! RouteEnds::same($name, $ctx['origin']['name'])) {
                    $point = $destination->resolve($name, $ctx['origin']);
                    if ($point && ! RouteEnds::repeated([$ctx['origin'], $point])) {
                        $answer['points'] = [$ctx['origin'], $point];
                    }
                }
                if (empty($answer['points']) && $name !== '' && ! RouteEnds::same($name, $ctx['origin']['name'])) {
                    $answer['routeDraft'] = [$ctx['origin'], ['name' => $name, 'lat' => '', 'lon' => '']];
                }
            }
        }
        unset($answer['destination']);
        if (isset($ctx['weather'])) {
            if (isset($answer['failure']) && array_key_exists('Красная Поляна', $ctx['weather'])) {
                $sochi = $ctx['weather']['Сочи'];
                $hill = $ctx['weather']['Красная Поляна'];
                $advice = $sochi && $hill && $sochi['temp'] > $hill['temp'] ? 'Сейчас в Сочи теплее, чем в Красной Поляне. Можно остановиться у моря и съездить в горы днём.' : 'Сравните горный маршрут в Красной Поляне с прогулкой по побережью Сочи.';
                $answer['answer'] = 'Подсказка VPut · '.$ai->name().' недоступен. Сейчас '.$ctx['season'].'. '.$advice.' В горах погода меняется с высотой. Перед выездом проверьте условия на перевалах.';
                if ($ctx['origin']) {
                    $answer['points'] = [$ctx['origin'], ['name' => 'Красная Поляна', 'lat' => 43.68, 'lon' => 40.20]];
                }
            }
            if (! empty($answer['points']) || preg_match('/погод|температур|осадк|прогноз|ветер|снег|дожд/ui', $prompt)) {
                $answer = $weather->enrich($answer, $ctx);
            }
        }
        if (RouteEnds::repeated($answer['points'] ?? [])) {
            $answer['points'] = [];
            $answer['answer'] = 'Начало и конец маршрута совпадают. Куда хотите поехать?';
        }
        if (isset($answer['failure'])) {
            return $answer;
        }
        $history[] = ['question' => $prompt, 'source' => $answer['source'] ?? 'RoadAI', 'answer' => $answer['answer'], 'points' => $answer['points'], 'routeDraft' => $answer['routeDraft'] ?? [], 'alternatives' => $answer['alternatives'] ?? []];
        $chats = [$thread => array_slice($history, -8)] + $chats;
        $r->session()->put($this->key(), ['threads' => $chats]);

        return $answer;
    }

    private function localReply(string $prompt): ?array
    {
        $simple = fn ($answer) => ['answer' => $answer, 'points' => [], 'source' => 'RoadAI'];
        $line = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($prompt)));
        if (preg_match('/^(?:(?:привет(?:ик)?|здравствуй(?:те)?|доброе утро|добрый (?:день|вечер)|хай|hello|hi|ку|салют)(?: road[аa]i)? ?)?(?:как (?:у тебя )?дела|как ты|как настроение)?$/u', $line) && $line !== '') {
            return $simple(str_contains($line, 'как') ? 'Привет! Всё хорошо, спасибо. Как у тебя дела?' : 'Привет! Чем могу помочь?');
        }
        if (preg_match('/^(спасибо( большое)?|благодарю|спс)$/u', $line)) {
            return $simple('Пожалуйста! Если появятся вопросы, я здесь.');
        }
        if (preg_match('/^(что ты умеешь|помощь|что умеешь|кто ты)$/u', $line)) {
            return $simple('Я помощник VPut. Могу подсказать, как разделить расходы, найти водителя и выбрать остановки. Для маршрута напиши, откуда и куда хочешь поехать.');
        }
        if ($points = CityPair::read($prompt)) {
            return ['answer' => 'Оба города есть в справочнике. Открой маршрут, чтобы рассчитать время и выбрать остановки.', 'points' => $points, 'source' => 'RoadAI'];
        }
        return null;
    }

    private function reply(AssistantProvider $ai, array $ctx): array
    {
        $simple = fn ($answer) => ['answer' => $answer, 'points' => [], 'source' => 'RoadAI'];
        $line = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($ctx['prompt'])));
        $failure = 'config';
        $reason = 'ИИ пока не подключён.';
        $provider = $ai->name();
        if ($ai->configured()) {
            try {
                return $ai->generate($ctx) + ['source' => $provider];
            } catch (\Throwable $e) {
                $code = $e instanceof RequestException ? $e->response->status() : 0;
                $errno = $e->getPrevious() instanceof ConnectException ? ($e->getPrevious()->getHandlerContext()['errno'] ?? null) : null;
                logger()->warning('VPut '.$provider, ['http' => $code, 'exception' => $e::class, 'curl' => $errno]);
                $failure = $code ? 'http_'.$code : ($e instanceof ConnectionException ? 'network' : 'format');
                $reason = match ($code) {
                    500,502,503,504 => $provider.' временно недоступен. Повтори запрос через минуту.',
                    0 => $failure === 'network' ? match ($errno) {
                        6 => 'Не удалось найти сервер '.$provider.' через DNS.',7 => 'Не удалось подключиться к '.$provider.'.',28 => $provider.' не ответил вовремя.',35,60 => 'Ошибка защищённого соединения с '.$provider.'.',default => 'Нет связи с '.$provider.'.'
                    } : $provider.' не вернул подходящий текст ответа.',
                    429 => 'Лимит запросов к ИИ исчерпан. Попробуй позже.',
                    400,401,403,404 => 'Сервис ИИ не принял запрос. Администратору нужно проверить доступ и модель.',
                    default => 'Сейчас не удалось получить ответ от ИИ. Попробуй позже.',
                };
            }
        }
        if (preg_match('/как .*водител|как .*попутчик/u', $line)) {
            return $simple('Если едешь пассажиром, открой «Найти поездку», задай направление и дату, затем отправь заявку. Если за рулём ты, опубликуй сохранённую поездку в разделе «Заявки».');
        }
        if (preg_match('/как .*расход|как .*бюджет|как .*бензин/u', $line)) {
            return $simple('Открой «Создать поездку». Стоимость топлива равна километрам пути × расходу на 100 км × цене литра / 100 с поправкой на коэффициент. После подтверждения попутчика доли пересчитаются.');
        }

        return $simple($reason.' Для самостоятельного планирования открой «Создать поездку».') + compact('failure');
    }
}
