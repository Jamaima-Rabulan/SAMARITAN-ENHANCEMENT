
<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;



//SAMARITAN API Status

Route::get('/status', function () {
    return response()->json([
        'success' => true,
        'message' => 'SAMARITAN API is running',
        'system' => 'Funeral Services Management System',
        'version' => '1.0.0',
    ]);
});


//Authenticated User

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
