<?php

namespace App\RoadAI\Services;

use App\RoadAI\Http\TripRequest;
use Illuminate\Support\Facades\Validator;

final class AssistantResponse
{
    public static function schema(): array
    {
        $str = ['type' => 'string'];
        $num = ['type' => 'number'];
        $object = fn ($p) => ['type' => 'object', 'properties' => $p, 'required' => array_keys($p)];
        $point = $object(['name' => $str, 'lat' => $num, 'lon' => $num]);
        $schema = $object(['answer' => $str, 'destination' => $str, 'points' => ['type' => 'array', 'items' => $point, 'maxItems' => 8]]);
        return $schema;
    }

    public static function instruction(): string
    {
        $instruction = <<<'PROMPT'
Если есть origin, это старт. Приоритет у прямо указанного пользователем города. Учитывай дату, сезон и фактическую погоду из weather при выборе направления. Не выдумывай температуры и прогнозы. null означает отсутствие данных. При просьбе о горах сравни варианты горы и побережье с учётом холода, расстояния и бюджета. Объясни, где теплее, если есть оба измерения. Предлагай близкую альтернативу. Для запроса на идею поездки (например, выходные с красивыми видами и бюджетом) с известным стартом выбери конкретное доступное направление и обязательно верни points: минимум старт и финиш. Не путай текущие условия с будущими. Ты собеседник VPut, помогаешь с автопутешествиями. Отвечай естественно и кратко на языке пользователя. Реагируй на последнее сообщение в контексте беседы. Приветствия, вопросы о путешествиях, машине, расходах и самом сервисе требуют обычного ответа и points: []. Не навязывай маршрут. Если пользователь просит маршрут, идею поездки или соглашается на последнее конкретное предложение («давай», «поехали», «да»), верни последовательные точки WGS84 от старта до финиша. При согласии используй финальное предложение из history, а не проси повторять весь запрос. Если ранее предлагалось несколько вариантов без выбора, уточни один. Если неизвестны предпочтения или направление и они нужны, задай один уточняющий вопрос, points: []. Используй город анкеты, если он подходит. Не придумывай координаты, точные цены или результаты проверки мест. Бюджет 0 означает без ограничения. В answer пиши только человекочитаемый текст: никогда не добавляй туда points, JSON или технические поля. Координаты передавай только отдельным массивом points. В поле destination укажи одно конкретное название конечного места, которое предлагаешь (город или объект, например «Озеро Андреевское, Тюменская область»), даже когда координаты неизвестны. Для обычного общения destination — пустая строка. Если точные координаты неизвестны, верни points: [], не выдумывай их. Не добавляй HTML. Не обещай, что поездка уже сохранена.
PROMPT;
        return $instruction;
    }

    public static function decode(string $raw, bool $allowPlain = false): array
    {
        if (! $raw) {
            throw new \UnexpectedValueException('empty');
        }
        $raw = preg_replace('/^`{3}(?:json)?\s*|\s*`{3}$/i', '', trim($raw));
        try {
            $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $plain = self::cleanAnswer($raw);
            if (! $allowPlain || str_starts_with($plain, '"') || preg_match('/[{}\[\]]|\bpoints\s*:/iu', $plain) || ! preg_match('/\p{L}/u', $plain)) {
                throw $e;
            }
            $data = ['answer' => $plain, 'points' => []];
        }
        if (! is_array($data)) {
            throw new \UnexpectedValueException;
        }
        if (is_string($data['answer'] ?? null)) {
            $data['answer'] = self::cleanAnswer($data['answer']);
        }
        $v = Validator::make($data, ['answer' => 'required|string|max:4000'])->validate();
        if (is_string($data['destination'] ?? null) && mb_strlen(trim($data['destination'])) <= 140 && trim($data['destination']) !== '') {
            $v['destination'] = trim($data['destination']);
        }
        // An empty route is a valid conversational response, not a trip request.
        if (($data['points'] ?? null) === [] || ($data['points'] ?? null) === '[]' || ! array_key_exists('points', $data)) {
            return $v + ['points' => []];
        }
        $check = Validator::make($data, TripRequest::points());
        $bad = $check->fails() || count($data['points']) > 8;
        $v['points'] = $bad ? [] : $check->validated()['points'];
        if ($bad) {
            logger()->warning('VPut assistant', ['reason' => 'invalid_points']);
            $v['answer'] .= "\nНе удалось подготовить корректный маршрут. Уточните место назначения.";
        }

        return $v;
    }

    private static function cleanAnswer(string $answer): string
    {
        return trim(preg_replace('/[,;\s]*\bpoints\s*:\s*\[\s*\]\s*$/iu', '', trim($answer)));
    }
}
