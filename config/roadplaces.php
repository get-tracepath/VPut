<?php

return [
    'key' => env('ROADAI_2GIS_KEY'),
    // Browser-visible key; use a key authorised for MapGL/Map Tiles.
    'map_key' => env('ROADAI_2GIS_MAP_KEY'),
    'contacts' => env('ROADAI_2GIS_CONTACTS', false),
    // Enable only when the 2GIS agreement permits temporary caching.
    'cache_seconds' => (int) env('ROADAI_2GIS_CACHE_SECONDS', 0),
    'daily' => (int) env('ROADAI_2GIS_DAILY_LIMIT', 30),
];
