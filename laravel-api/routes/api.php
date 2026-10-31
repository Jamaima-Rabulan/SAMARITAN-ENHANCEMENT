<?php

use App\Http\Controllers\ApiStatusController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/status', [ApiStatusController::class, 'index'])
    ->name('api.status');

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
