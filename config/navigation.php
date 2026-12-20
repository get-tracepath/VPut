<?php

return [
    'tomtom_daily_limit' => (int) env('ROADAI_TOMTOM_DAILY_LIMIT', 200),
    'tomtom' => env('ROADAI_TOMTOM_KEY'),
    'bodies' => ['sedan' => 'Седан', 'hatch' => 'Хэтчбек', 'cross' => 'Кроссовер', 'suv' => 'Внедорожник', 'van' => 'Фургон', 'truck' => 'Грузовик'],
];
