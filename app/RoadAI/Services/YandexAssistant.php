<?php

namespace App\RoadAI\Services;

use Illuminate\Support\Facades\Http;

final class YandexAssistant
{
    public function generate(array $context): array
    {
        $folder = config('roadai.yandex_ai_folder');
        $model = config('roadai.yandex_ai_model');
        $res = Http::acceptJson()
            ->withHeaders(['Authorization' => 'Api-Key '.config('roadai.yandex_ai_key')])
            ->connectTimeout(4)
            ->timeout(max(5, min(45, (int) config('roadai.yandex_ai_timeout', 25))))
            ->withoutRedirecting()
            ->post('https://ai.api.cloud.yandex.net/foundationModels/v1/completion', [
                'modelUri' => 'gpt://'.$folder.'/'.$model,
                'completionOptions' => ['stream' => false, 'temperature' => 0.3, 'maxTokens' => '2200'],
                'messages' => [
                    ['role' => 'system', 'text' => AssistantResponse::instruction().' Верни объект JSON с полями answer, destination, points, alternatives и ride_search согласно схеме. Не повторяй массив в answer.'],
                    ['role' => 'user', 'text' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)],
                ],
                'jsonSchema' => ['schema' => AssistantResponse::schema()],
            ])->throw();

        ApiQuota::tokens('ai', (int) $res->json('result.usage.totalTokens', 0));
        return AssistantResponse::decode((string) $res->json('result.alternatives.0.message.text'), allowPlain: true);
    }
}

