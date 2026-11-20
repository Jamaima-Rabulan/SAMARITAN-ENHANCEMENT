<?php

use App\Http\Controllers\Api\V1\StatusController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Unversioned API routes (/api/*)
|--------------------------------------------------------------------------
| Only infrastructure endpoints live here. Every feature route is versioned:
| see routes/api_v1.php (registered under /api/v1 in bootstrap/app.php).
*/

Route::get('/status', StatusController::class);

Route::get('/health', fn () => ['ok' => true, 'app' => 'samaritan-laravel']);
