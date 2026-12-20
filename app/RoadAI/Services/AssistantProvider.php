<?php

namespace App\RoadAI\Services;

final class AssistantProvider
{
    public function __construct(private Gemini $gemini, private YandexAssistant $yandex) {}

    private function yandexConfigured(): bool
    {
        return filled(config('roadai.yandex_ai_key')) && filled(config('roadai.yandex_ai_folder'));
    }

    private function usesYandex(): bool
    {
        $provider = config('roadai.ai_provider', 'auto');
        return $provider === 'yandex' || ($provider === 'auto' && $this->yandexConfigured());
    }

    public function name(): string
    {
        return $this->usesYandex() ? (str_starts_with((string) config('roadai.yandex_ai_model'), 'aliceai-') ? 'Alice AI' : 'YandexGPT') : 'Gemini';
    }

    public function configured(): bool
    {
        return $this->usesYandex() ? $this->yandexConfigured() : filled(config('roadai.key'));
    }

    public function generate(array $context): array
    {
        return $this->usesYandex() ? $this->yandex->generate($context) : $this->gemini->generate($context);
    }
}
