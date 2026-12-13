<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('img', [\App\Http\Controllers\ImageController::class, 'ImageGenerator']);