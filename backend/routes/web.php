<?php

use Illuminate\Support\Facades\Route;

Route::get('/{path?}', function () {
    if (is_file(public_path('spa.html'))) {
        return response()->file(public_path('spa.html'));
    }

    return view('welcome');
})->where('path', '^(?!(?:api|docs|up)(?:/|$)).*$');
