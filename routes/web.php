<?php

use Illuminate\Support\Facades\Route;

// Reject ambiguous identifiers before implicit model binding or SQL type conversion.
foreach (['car', 'trip', 'profile', 'review', 'user', 'id', 'person', 'item', 'thread'] as $name) {
    Route::pattern($name, '[1-9][0-9]{0,17}');
}

require __DIR__.'/road-home.php';

require __DIR__.'/roadai.php';
