<?php

return [
    'sms' => env('ROADAI_SMS_DRIVER', 'smsru'),
    'sms_limit' => env('ROADAI_SMS_DAILY_LIMIT', 100),
    'sms_key' => env('ROADAI_SMS_KEY'),
    'sms_timeout' => (int) env('ROADAI_SMS_TIMEOUT', 15),
    'weather' => env('ROADAI_WEATHER_URL', 'https://api.open-meteo.com/v1/forecast'),
    'weather_key' => env('ROADAI_WEATHER_KEY'),
    'zone' => env('ROADAI_TIMEZONE', 'Asia/Yekaterinburg'),
    'options' => [
        'pets' => ['Животные', ['Без животных', 'Можно с животными']],
        'smoke' => ['Курение', ['Не курить', 'На остановках', 'Можно в салоне']],
        'luggage' => ['Багаж', ['Ручная кладь', 'Средний багаж', 'Большой багаж']],
        'talk' => ['Разговоры', ['По настроению', 'Люблю поболтать', 'Предпочитаю тишину']],
        'music' => ['Музыка', ['По договорённости', 'С музыкой', 'Без музыки']],
        'ac' => ['Кондиционер', ['Нет кондиционера', 'Есть кондиционер']],
        'seat' => ['Для детей', ['Нет детского кресла', 'Есть детское кресло']],
        'company' => ['Попутчики', ['Без предпочтений', 'Без шумных компаний', 'Только девушки']],
    ]];
