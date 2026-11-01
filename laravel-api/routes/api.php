<?php

use App\Http\Controllers\ApiLoginController;
use App\Http\Controllers\ApiLogoutController;
use App\Http\Controllers\ApiProfileController;
use App\Http\Controllers\ApiStatusController;
use App\Http\Controllers\JwtAuthController;
use App\Http\Controllers\KnowledgeArticleController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserKnowledgeArticleController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/status', [ApiStatusController::class, 'index'])
    ->name('api.status');

Route::get('/user', function (Request $request) {
    return response()->json(
        (new UserResource($request->user()))->resolve($request)
    );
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

    Route::get('/user', [ApiProfileController::class, 'show'])
        ->middleware(['auth:sanctum', 'abilities:profile:read'])
        ->name('user');

    Route::get('/knowledge-articles', [KnowledgeArticleController::class, 'index'])
        ->name('knowledge-articles.index');

    Route::get('/knowledge-articles/{id}', [KnowledgeArticleController::class, 'show'])
        ->whereNumber('id')
        ->name('knowledge-articles.show');

    Route::post('/knowledge-articles', [KnowledgeArticleController::class, 'store'])
        ->middleware(['auth:sanctum', 'abilities:articles:write'])
        ->name('knowledge-articles.store');

    Route::patch('/knowledge-articles/{article}', [KnowledgeArticleController::class, 'update'])
        ->whereNumber('article')
        ->middleware(['auth:sanctum', 'abilities:articles:write'])
        ->name('knowledge-articles.update');

    Route::put('/knowledge-articles/{article}', [KnowledgeArticleController::class, 'update'])
        ->whereNumber('article')
        ->middleware(['auth:sanctum', 'abilities:articles:write'])
        ->name('knowledge-articles.replace');

    Route::delete('/knowledge-articles/{article}', [KnowledgeArticleController::class, 'destroy'])
        ->whereNumber('article')
        ->middleware(['auth:sanctum', 'abilities:articles:write'])
        ->name('knowledge-articles.destroy');

    Route::patch('/knowledge-articles/{article}/publication', [KnowledgeArticleController::class, 'publish'])
        ->whereNumber('article')
        ->middleware(['auth:sanctum', 'abilities:articles:publish'])
        ->name('knowledge-articles.publication');

    Route::get('/users/{user}/knowledge-articles', [UserKnowledgeArticleController::class, 'index'])
        ->whereNumber('user')
        ->name('users.knowledge-articles.index');

    Route::get('/users/{user}/knowledge-articles/{article}', [UserKnowledgeArticleController::class, 'show'])
        ->whereNumber('user')
        ->whereNumber('article')
        ->name('users.knowledge-articles.show');

    Route::middleware(['auth:sanctum', 'abilities:articles:write'])
        ->group(function () {
            Route::post('/users/{user}/knowledge-articles', [UserKnowledgeArticleController::class, 'store'])
                ->whereNumber('user')
                ->name('users.knowledge-articles.store');

            Route::patch('/users/{user}/knowledge-articles/{article}', [UserKnowledgeArticleController::class, 'update'])
                ->whereNumber('user')
                ->whereNumber('article')
                ->name('users.knowledge-articles.update');

            Route::put('/users/{user}/knowledge-articles/{article}', [UserKnowledgeArticleController::class, 'update'])
                ->whereNumber('user')
                ->whereNumber('article')
                ->name('users.knowledge-articles.replace');

            Route::delete('/users/{user}/knowledge-articles/{article}', [UserKnowledgeArticleController::class, 'destroy'])
                ->whereNumber('user')
                ->whereNumber('article')
                ->name('users.knowledge-articles.destroy');
        });

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/users', [UserController::class, 'index'])
            ->name('users.index');

        Route::post('/users', [UserController::class, 'store'])
            ->name('users.store');

        Route::get('/users/{user}', [UserController::class, 'show'])
            ->whereNumber('user')
            ->name('users.show');

        Route::patch('/users/{user}', [UserController::class, 'update'])
            ->whereNumber('user')
            ->name('users.update');

        Route::put('/users/{user}', [UserController::class, 'replace'])
            ->whereNumber('user')
            ->name('users.replace');

        Route::delete('/users/{user}', [UserController::class, 'destroy'])
            ->whereNumber('user')
            ->name('users.destroy');
    });

    Route::prefix('auth/jwt')->name('jwt.')->group(function () {
        Route::post('/login', [JwtAuthController::class, 'login'])
            ->middleware('throttle:5,1')
            ->name('login');

        Route::middleware('auth:api')->group(function () {
            Route::get('/user', [JwtAuthController::class, 'profile'])
                ->name('user');

            Route::post('/logout', [JwtAuthController::class, 'logout'])
                ->name('logout');
        });
    });
});
