<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\Http;

final class YandexAssistant
{
    public function generate(array $context): array
    {
        $folder = config('roadai.yandex_ai_folder');
        $model = config('roadai.yandex_ai_model');
        $messages = [['role' => 'system', 'text' => AssistantResponse::instruction().
            ' Уточнения «там», «а дешевле», «на завтра» относятся к текущей теме. Сохраняй неизменённые условия из диалога. active_route — недавний маршрут, учитывай его только если вопрос связан с ним. При смене темы следуй новому запросу. Верни JSON по схеме, без повторения массива в answer.']];
        foreach (array_slice($context['history'] ?? [], -8) as $turn) {
            $messages[] = ['role' => 'user', 'text' => $turn['question']];
            $messages[] = ['role' => 'assistant', 'text' => mb_substr($turn['answer'], 0, 1200)];
        }
        unset($context['history']);
        $messages[] = ['role' => 'user', 'text' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)];
        $res = Http::acceptJson()
            ->withHeaders(['Authorization' => 'Api-Key '.config('roadai.yandex_ai_key')])
            ->connectTimeout(4)
            ->timeout(max(5, min(45, (int) config('roadai.yandex_ai_timeout', 25))))
            ->withoutRedirecting()
            ->post('https://ai.api.cloud.yandex.net/foundationModels/v1/completion', [
                'modelUri' => 'gpt://'.$folder.'/'.$model,
                'completionOptions' => ['stream' => false, 'temperature' => 0.3, 'maxTokens' => '2200'],
                'messages' => $messages,
                'jsonSchema' => ['schema' => AssistantResponse::schema()],
            ])->throw();

        ApiQuota::tokens('ai', (int) $res->json('result.usage.totalTokens', 0));
        return AssistantResponse::decode((string) $res->json('result.alternatives.0.message.text'), allowPlain: true);
    }
}
