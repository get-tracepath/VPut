<?php

return [
    'key' => env('ROADAI_2GIS_KEY'),
    // Browser-visible key; use a key authorised for MapGL/Map Tiles.
    'map_key' => env('ROADAI_2GIS_MAP_KEY'),
    'contacts' => env('ROADAI_2GIS_CONTACTS', false),
    'daily' => (int) env('ROADAI_2GIS_DAILY_LIMIT', 30),
];
