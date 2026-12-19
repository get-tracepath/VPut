<?php

return [
    'key' => env('ROADAI_2GIS_KEY'),
    'contacts' => env('ROADAI_2GIS_CONTACTS', false),
    'daily' => (int) env('ROADAI_2GIS_DAILY_LIMIT', 30),
];
