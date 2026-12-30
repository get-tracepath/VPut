<?php

return [
    'toll_payments'=>['cash'=>'Без скидки','m11'=>'М-11 15–58','tpass'=>'T-pass','other'=>'Другой транспондер','ev'=>'Льгота для ЭМ'],
    'tollguru' => env('ROADAI_TOLLGURU_KEY'),
    'toll_daily_limit' => (int) env('ROADAI_TOLLGURU_DAILY_LIMIT', 25),
    'gis_enabled' => (bool) env('ROADAI_2GIS_ROUTING_ENABLED', true),
    'gis_key' => env('ROADAI_2GIS_ROUTING_KEY'),
    'gis_daily_limit' => (int) env('ROADAI_2GIS_ROUTING_DAILY_LIMIT', 25),
    // Demo routing supports up to 50 km. Raise only after switching subscription.
    'gis_max_km' => (int) env('ROADAI_2GIS_ROUTING_MAX_KM', 50),
    'tomtom_daily_limit' => (int) env('ROADAI_TOMTOM_DAILY_LIMIT', 200),
    'tomtom' => env('ROADAI_TOMTOM_KEY'),
    'bodies' => ['sedan' => 'Седан', 'hatch' => 'Хэтчбек', 'cross' => 'Кроссовер', 'suv' => 'Внедорожник', 'van' => 'Фургон', 'truck' => 'Грузовик'],
];
