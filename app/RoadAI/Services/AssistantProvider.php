<?php

namespace App\RoadAI\Services;

final class AssistantProvider
{
    public function __construct(private Gemini $gemini, private YandexAssistant $yandex) {}

    private function yandexConfigured(): bool
    {
        return filled(config('roadai.yandex_ai_key')) && filled(config('roadai.yandex_ai_folder'));
    }

    public function name(): string
    {
        $provider = config('roadai.ai_provider', 'auto');
        return $provider === 'yandex' || ($provider === 'auto' && $this->yandexConfigured()) ? 'YandexGPT' : 'Gemini';
    }

    public function configured(): bool
    {
        return $this->name() === 'YandexGPT' ? $this->yandexConfigured() : filled(config('roadai.key'));
    }

    public function generate(array $context): array
    {
        return $this->name() === 'YandexGPT' ? $this->yandex->generate($context) : $this->gemini->generate($context);
    }
}
