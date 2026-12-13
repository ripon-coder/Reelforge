<?php

use App\Http\Controllers\Api\JobApiController;
use App\Http\Middleware\ApiTokenAuth;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware([ApiTokenAuth::class, 'throttle:120,1'])->group(function () {
    Route::get('/jobs', [JobApiController::class, 'index']);
    Route::post('/jobs', [JobApiController::class, 'store']);
    Route::get('/jobs/{job}', [JobApiController::class, 'show']);
    Route::post('/jobs/{job}/approve', [JobApiController::class, 'approve']);
    Route::post('/jobs/{job}/send-back', [JobApiController::class, 'sendBack']);
    Route::post('/jobs/{job}/retry', [JobApiController::class, 'retry']);

    Route::post('/agent/next', [JobApiController::class, 'next']);
    Route::post('/agent/submit/{job}', [JobApiController::class, 'submit']);
});
