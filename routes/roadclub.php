<?php

use App\RoadAI\Http\Access;
use App\RoadAI\Http\TrustController;
use Illuminate\Support\Facades\Route;

Route::controller(TrustController::class)->group(function () {
    Route::post('sms', 'sms')->middleware('throttle:6,10,sms')->name('sms');
    Route::middleware(Access::class)->group(function () {
        foreach (['edit', 'settings', 'verify', 'document', 'email'] as $action) {
            Route::post('account/'.$action, $action)->middleware('throttle:5,1,club-'.$action)->name($action);
        }
        Route::post('account/avatar', 'updateAvatar')->middleware('throttle:5,1,club-avatar')->name('avatar.update');
        Route::get('account/verify/{id}/{hash}', 'confirm')->middleware('signed')->name('confirm');
        Route::get('traveller/{person}', 'person')->middleware('throttle:60,1,ra-person')->name('person');
        Route::get('traveller/{person}/photo', 'avatar')->name('avatar');
        Route::post('traveller/{person}', 'safety')->middleware('throttle:12,1,road-safety')->name('safety');
        Route::post('trips/{trip}/cancel', 'cancel')->middleware('throttle:10,1,road-cancel')->name('cancel');
        Route::post('moderation', 'moderate')->middleware(Access::class.':admin')->name('moderate');
    });
});
