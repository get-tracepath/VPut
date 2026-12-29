<?php

use App\RoadAI\Http\ChatController;
use App\RoadAI\Http\InboxController;
use Illuminate\Support\Facades\Route;

Route::get('notifications', [InboxController::class, 'index'])->middleware('throttle:60,1,ra-alert-list')->name('notifications');
Route::get('inbox-counts', [InboxController::class, 'counts'])->middleware('throttle:90,1,ra-counts')->name('counts');
Route::post('notifications/read', [InboxController::class, 'read'])->middleware('throttle:30,1,ra-read')->name('read');
Route::post('notifications/{item}/open', [InboxController::class, 'open'])->middleware('throttle:60,1,ra-open')->name('open');
Route::get('chats', [InboxController::class, 'list'])->middleware('throttle:90,1,ra-list')->name('chats');
Route::get('chats/{thread}', [ChatController::class, 'show'])->name('chat');
Route::get('chats/{thread}/feed', [ChatController::class, 'feed'])->middleware('throttle:120,1,ra-feed')->name('feed');
Route::post('chats/{thread}/seen', [ChatController::class, 'seen'])->middleware('throttle:90,1,ra-seen')->name('seen');
Route::post('chats/{thread}/messages', [ChatController::class, 'send'])->middleware('throttle:30,1,ra-send-chat')->name('message');
