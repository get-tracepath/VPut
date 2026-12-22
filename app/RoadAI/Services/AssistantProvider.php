<?php

namespace App\RoadAI\Services;

final class AssistantProvider
{
    public function __construct(private YandexAssistant $yandex) {}

    public function name(): string
    {
        return 'Alice AI';
    }

    public function configured(): bool
    {
        return filled(config('roadai.yandex_ai_key')) && filled(config('roadai.yandex_ai_folder'));
    }

    public function generate(array $context): array
    {
        return $this->yandex->generate($context);
    }
}
