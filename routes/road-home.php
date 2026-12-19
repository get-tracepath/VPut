<?php

use App\RoadAI\Http\HomeController;
use App\RoadAI\Http\Privacy;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->middleware(Privacy::class)->name('ra.home');
