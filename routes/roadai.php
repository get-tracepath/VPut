<?php

use App\RoadAI\Http\Access;
use App\RoadAI\Http\AccountController;
use App\RoadAI\Http\AdminController;
use App\RoadAI\Http\AssistantController;
use App\RoadAI\Http\CabinetController;
use App\RoadAI\Http\CommunityController;
use App\RoadAI\Http\DirectoryController;
use App\RoadAI\Http\MapController;
use App\RoadAI\Http\Privacy;
use App\RoadAI\Http\RidesController;
use App\RoadAI\Http\TripController;
use App\RoadAI\Http\VehicleController;
use Illuminate\Support\Facades\Route;

Route::middleware(Privacy::class)->prefix('roadai')->name('ra.')->group(function () {
    require __DIR__.'/roadclub.php';
    Route::get('shared/{token}', [TripController::class, 'shared'])->middleware('throttle:60,1,ra-shared')->name('shared');
    if (config('roadai.auth')) {
        require __DIR__.'/roadai-auth.php';
    }
    Route::middleware([Access::class,\App\RoadAI\Http\OperationMetrics::class])->group(function () {
        require __DIR__.'/roadai-inbox.php';
        Route::post('trips/{trip}/invite',[\App\RoadAI\Http\GroupController::class,'invite'])->middleware('throttle:5,1,invite')->name('invite');
        Route::get('trips/{trip}/group', [\App\RoadAI\Http\GroupController::class,'index'])->name('group');
        Route::post('trips/{trip}/group', [\App\RoadAI\Http\GroupController::class,'store'])->middleware('throttle:10,1,group')->name('group.add');
        Route::post('trips/{trip}/group/{id}', [\App\RoadAI\Http\GroupController::class,'decide'])->whereNumber('id')->middleware('throttle:30,1,vote')->name('group.decide');
        Route::get('saved', [\App\RoadAI\Http\TravelController::class,'index'])->name('saved');
        Route::post('saved', [\App\RoadAI\Http\TravelController::class,'save'])->middleware('throttle:30,1,saved')->name('saved.add');
        Route::delete('saved/{item}', [\App\RoadAI\Http\TravelController::class,'remove'])->whereNumber('item')->name('saved.remove');
        Route::post('subscriptions', [RidesController::class,'drivers'])->middleware('throttle:10,1,subscribe')->name('subscribe');
        Route::get('vehicles', VehicleController::class)->middleware('throttle:60,1,ra-catalog')->name('vehicles');
        Route::get('/', [TripController::class, 'index'])->name('plan');
        Route::get('account', [AccountController::class, 'account'])->name('account');
        Route::post('profile', [AccountController::class, 'profile'])->middleware('throttle:12,1,ra-profile')->name('profile');
        Route::post('cars', [AccountController::class, 'car'])->middleware('throttle:12,1,ra-car')->name('car');
        Route::delete('cars/{car}', [AccountController::class, 'remove'])->name('remove');
        Route::get('ai', [AssistantController::class, 'index'])->name('ai');
        Route::post('ai', [AssistantController::class, 'ask'])->middleware('throttle:12,1,ra-ai');
        Route::post('map-catalog', [DirectoryController::class, 'map'])->middleware('throttle:10,1,ra-map-catalog')->name('map-catalog');
        Route::post('directory', DirectoryController::class)->middleware('throttle:10,1,ra-directory')->name('directory');
        Route::post('incidents', [MapController::class, 'incidents'])->middleware('throttle:12,1,ra-incidents')->name('incidents');
        Route::post('nearby', [MapController::class, 'nearby'])->middleware('throttle:20,1,ra-nearby')->name('nearby');
        Route::get('cars/{car}/image', [AccountController::class, 'image'])->name('carimage');
        Route::post('cars/{car}/limits',[AccountController::class,'limits'])->middleware('throttle:10,1,car-limits')->name('car.limits');
        Route::post('cars/{car}/style', [AccountController::class, 'style'])->name('carstyle');
        Route::post('path', [MapController::class, 'path'])->middleware('throttle:10,1,ra-path')->name('path');
        Route::post('places', [MapController::class, 'places'])->middleware('throttle:30,1,ra-places')->name('places');
        Route::post('budget-quote', [TripController::class, 'quote'])->middleware('throttle:90,1,vput-budget')->name('budget.quote');
        Route::post('trips', [TripController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('trips/{trip}', [TripController::class, 'show'])->name('show');
        Route::post('trips/{trip}/share', [TripController::class, 'share'])->middleware('throttle:10,1,ra-share')->name('share');
        Route::get('people', [RidesController::class, 'people'])->name('people');
        Route::get('drivers', [RidesController::class, 'drivers'])->middleware('throttle:60,1,ra-search')->name('drivers');
        Route::post('trips/{trip}/withdraw', [RidesController::class, 'withdraw'])->middleware('throttle:10,1,ra-withdraw')->name('withdraw');
        Route::delete('account', [CabinetController::class, 'delete'])->middleware('throttle:3,1,ra-delete-account')->name('account.delete');
        Route::post('account/name', [CabinetController::class, 'name'])->middleware('throttle:6,1,ra-name')->name('name');
        Route::post('account/password', [CabinetController::class, 'password'])->middleware('throttle:5,1,ra-password')->name('password');
        Route::post('ai/clear', [AssistantController::class, 'clear'])->middleware('throttle:10,1,ra-clear')->name('clear');
        foreach (['publish', 'join', 'decide', 'review', 'close', 'start', 'complete', 'arrival', 'notifyDriver'] as $action) {
            Route::post('trips/{trip}/'.$action, [CommunityController::class, $action])->middleware('throttle:20,1')->name($action);
        }
        Route::middleware(Access::class.':admin')->group(function () {
            Route::get('admin', [AdminController::class, 'index'])->name('admin');
            Route::post('admin/{profile}', [AdminController::class, 'role'])->middleware('throttle:6,1,ra-role')->name('role');
            Route::delete('admin/reviews/{review}', [AdminController::class, 'delete'])->name('delete');
        });
    });
});

Route::middleware(Privacy::class)->prefix('admin')->controller(AdminController::class)->group(function () {
    Route::view('login', 'roadai.staff-login')->name('staff.login');
    Route::post('login', 'authenticate')->middleware('throttle:vput-staff-login')->name('staff.auth');
    Route::middleware(Access::class.':admin')->group(function () {
        Route::get('/', 'index')->name('staff.home');
        Route::post('users/{user}/block', 'block')->name('staff.block');
        Route::post('trips/{trip}/cancel-overdue','cancelOverdue')->middleware('throttle:5,1,cancel-overdue')->name('staff.cancel-overdue');
        Route::post('trips/{trip}/hide', 'hide')->name('staff.hide');
        Route::post('trips/{trip}/arrival-resolution', 'resolveArrival')->middleware('throttle:20,1')->name('staff.arrival');
        Route::delete('trips/{trip}', 'destroy')->name('staff.destroy');
        Route::post('reports/{id}/assign','assign')->whereNumber('id')->middleware('throttle:30,1,assign')->name('staff.assign');
        Route::post('alerts/{id}', 'resolve')->name('staff.resolve');
        Route::post('logout', 'logout')->name('staff.logout');
    });
});
Route::post('roadai/trips/{trip}/sos', [AdminController::class, 'signal'])->middleware([Privacy::class, Access::class, 'throttle:3,1,ra-sos'])->name('ra.signal');

