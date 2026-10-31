<?php

use App\Http\Controllers\ApiLoginController;
use App\Http\Controllers\ApiLogoutController;
use App\Http\Controllers\ApiStatusController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/status', [ApiStatusController::class, 'index'])
    ->name('api.status');

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::get('/status', [ApiStatusController::class, 'index'])
        ->name('status');

    Route::post('/login', [ApiLoginController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('login');

    Route::post('/logout', [ApiLogoutController::class, 'destroy'])
        ->middleware('auth:sanctum')
        ->name('logout');
});
