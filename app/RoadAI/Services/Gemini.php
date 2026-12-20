<?php

namespace App\RoadAI\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

final class Gemini
{
    public function generate(array $context): array
    {
        $schema = AssistantResponse::schema();
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode(config('roadai.model')).':generateContent';
        $instruction = AssistantResponse::instruction();
        $res = Http::withHeaders(['x-goog-api-key' => config('roadai.key')])->timeout(max(5, min(50, (int) config('roadai.gemini_timeout', 25))))->connectTimeout(5)->retry(2, 600, fn ($e) => $e instanceof RequestException
            && in_array($e->response->status(), [500, 502, 503, 504], true)
            && ApiQuota::reserve('ai', (int) config('roadai.ai_global_daily_limit', 100)))->post($url, [
            'systemInstruction' => ['parts' => [['text' => $instruction]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]]]],
            'generationConfig' => ['maxOutputTokens' => 1800, 'responseMimeType' => 'application/json', 'responseJsonSchema' => $schema],
        ])->throw();
        ApiQuota::tokens('ai', (int) $res->json('usageMetadata.totalTokenCount', 0));
        $raw = collect($res->json('candidates.0.content.parts'))->reject(fn ($p) => ! empty($p['thought']))->implode('text', '');
        return AssistantResponse::decode($raw);
    }
}
