<?php

namespace App\RoadAI\Services;

use App\RoadAI\Http\TripRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

final class Gemini
{
    public function generate(array $context): array
    {
        $str = ['type' => 'string'];
        $num = ['type' => 'number'];
        $object = fn ($p) => ['type' => 'object', 'properties' => $p, 'required' => array_keys($p)];
        $point = $object(['name' => $str, 'lat' => $num, 'lon' => $num]);
        $schema = $object(['answer' => $str, 'points' => ['type' => 'array', 'items' => $point, 'maxItems' => 8]]);
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode(config('roadai.model')).':generateContent';
        $instruction = <<<'PROMPT'
Если есть origin, это старт. Приоритет у прямо указанного пользователем города. Учитывай дату, сезон и фактическую погоду из weather при выборе направления. Не выдумывай температуры и прогнозы. null означает отсутствие данных. При просьбе о горах сравни варианты горы и побережье с учётом холода, расстояния и бюджета. Объясни, где теплее, если есть оба измерения. Предлагай близкую альтернативу. Для идеи поездки с известным стартом можно дать точки. Не путай текущие условия с будущими. Ты собеседник VPut, помогаешь с автопутешествиями. Отвечай естественно и кратко на языке пользователя. Реагируй на последнее сообщение в контексте беседы. Приветствия, вопросы о путешествиях, машине, расходах и самом сервисе требуют обычного ответа и points: []. Не навязывай маршрут. Только если пользователь просит составить или изменить конкретный маршрут, предложи последовательные точки WGS84 от старта до финиша. Если неизвестны предпочтения или направление и они нужны, задай один уточняющий вопрос, points: []. Используй город анкеты, если он подходит. Не придумывай координаты, точные цены или результаты проверки мест. Бюджет 0 означает без ограничения. Не добавляй HTML. Не обещай, что поездка уже сохранена.
PROMPT;
        $res = Http::withHeaders(['x-goog-api-key' => config('roadai.key')])->timeout(max(5, min(50, (int) config('roadai.gemini_timeout', 25))))->connectTimeout(5)->retry(2, 600, fn ($e) => ($e instanceof RequestException && in_array($e->response->status(), [500, 502, 503, 504], true)))->post($url, [
            'systemInstruction' => ['parts' => [['text' => $instruction]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]]]],
            'generationConfig' => ['responseMimeType' => 'application/json', 'responseJsonSchema' => $schema],
        ])->throw();
        $raw = collect($res->json('candidates.0.content.parts'))->reject(fn ($p) => ! empty($p['thought']))->implode('text', '');
        if (! $raw) {
            throw new \UnexpectedValueException('empty');
        }
        $raw = preg_replace('/^`{3}(?:json)?\s*|\s*`{3}$/i', '', trim($raw));
        $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        if (! is_array($data)) {
            throw new \UnexpectedValueException;
        }
        $v = Validator::make($data, ['answer' => 'required|string|max:4000'])->validate();
        $check = Validator::make($data, ['points' => 'present|array|list|max:8'] + TripRequest::points());
        $bad = $check->fails() || count($data['points']) === 1;
        $v['points'] = $bad ? [] : $check->validated()['points'];
        if ($bad) {
            logger()->warning('RoadAI Gemini', ['reason' => 'invalid_points']);
            $v['answer'] .= "\nНе удалось подтвердить координаты. Уточните названия городов.";
        }

        return $v;
    }
}
