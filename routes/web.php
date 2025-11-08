<?php

use App\Http\Controllers\Accounting\PeriodController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('api')->group(function () {
    Route::post('/periods/{period}/close', [PeriodController::class, 'close']);
    Route::post('/periods/{period}/reopen', [PeriodController::class, 'reopen']);
    Route::get('/periods/{period}/report', [PeriodController::class, 'report']);
});
