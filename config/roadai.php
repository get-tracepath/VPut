<?php

return [
    'maps' => env('ROADAI_YANDEX_KEY'),
    'osrm' => env('ROADAI_OSRM', 'https://router.project-osrm.org'),
    'overpass' => env('ROADAI_OVERPASS', 'https://maps.mail.ru/osm/tools/overpass/api/interpreter'),
    'ai_global_daily_limit' => (int) env('ROADAI_AI_GLOBAL_DAILY_LIMIT', 100),
    'ai_daily_limit' => (int) env('ROADAI_AI_DAILY_LIMIT', 30),
    'ai_provider' => env('ROADAI_AI_PROVIDER', 'auto'),
    'yandex_ai_key' => env('ROADAI_YANDEX_AI_KEY'),
    'yandex_ai_folder' => env('ROADAI_YANDEX_AI_FOLDER_ID'),
    'yandex_ai_model' => env('ROADAI_YANDEX_AI_MODEL', 'aliceai-llm'),
    'yandex_ai_timeout' => (int) env('ROADAI_YANDEX_AI_TIMEOUT', 25),
    'key' => env('ROADAI_GEMINI_KEY'),
    'gemini_timeout' => (int) env('ROADAI_GEMINI_TIMEOUT', 25),
    'model' => env('ROADAI_GEMINI_MODEL', 'gemini-3.8-flash'),
    'auth' => env('ROADAI_AUTH', false),
    'login' => env('ROADAI_LOGIN', '/login'),
    'interests' => ['Природа и горы', 'Гастрономия', 'История', 'Кемпинг', 'Пляжи', 'Фото-точки'],
    'cities' => [
        'Тюмень' => [57.153, 65.534], 'Екатеринбург' => [56.838, 60.605],
        'Москва' => [55.753, 37.62], 'Санкт-Петербург' => [59.94, 30.315],
        'Челябинск' => [55.16, 61.4], 'Пермь' => [58.01, 56.23],
        'Казань' => [55.79, 49.12], 'Уфа' => [54.73, 55.96],
        'Сочи' => [43.586, 39.72], 'Краснодар' => [45.035, 38.975],
        'Кунгур' => [57.43, 56.94], 'Тобольск' => [58.2, 68.26],
    ],
];
