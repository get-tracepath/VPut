<?php

use App\RoadAI\Http\HomeController;
use App\RoadAI\Http\Privacy;
use Illuminate\Support\Facades\Route;

Route::get('/sitemap.xml', function () {
    return response()->view('roadai.sitemap')->header('Content-Type', 'application/xml; charset=UTF-8');
})->name('ra.sitemap');

Route::view('/privacy', 'roadai.privacy-policy')->middleware(Privacy::class)->name('ra.privacy');

Route::get('/', HomeController::class)->middleware(Privacy::class)->name('ra.home');


Route::get('/fuel-prices', function (\Illuminate\Http\Request $request, \App\RoadAI\Services\FuelPrices $fuel) {
    $data = $request->validate(['region' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(\App\RoadAI\Services\FuelPrices::REGIONS))]]);

    return response()->json($fuel->quote($data['region'] ?? 'ru'));
})->middleware([Privacy::class, 'throttle:30,1,vput-fuel'])->name('ra.fuel-prices');

foreach (['terms', 'consent', 'cookies'] as $document) {
    Route::view('/'.$document, 'roadai.legal', compact('document'))
        ->middleware(Privacy::class)->name('ra.'.$document);
}
