<?php

use App\RoadAI\Http\IdentityController;
use Illuminate\Support\Facades\Route;

// Included inside the roadai prefix and ra. name group.
Route::controller(IdentityController::class)->group(function () {
    Route::get('consent', 'consent')->name('consent');
    Route::post('consent', 'consent')->name('consent.save');
    Route::get('login', 'login')->name('login');
    Route::get('register', 'login')->name('signup');
    Route::post('login', 'authenticate')->middleware('throttle:vput-login')->name('authenticate');
    Route::post('register', 'register')->middleware('throttle:4,1,ra-signup')->name('register');
    Route::post('logout', 'logout')->name('logout');
    Route::get('forgot-password', 'forgot')->name('forgot');
    Route::post('forgot-password', 'send')->middleware('throttle:4,1,ra-mail')->name('send');
    Route::get('reset-password/{token}', 'resetForm')->name('reset');
    Route::post('reset-password', 'update')->middleware('throttle:6,1,ra-reset')->name('update-password');
});

