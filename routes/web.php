<?php

use App\Http\Controllers\Accounting\PeriodController;
use Illuminate\Support\Facades\Route;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('api')
    ->middleware(['auth.basic'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->group(function () {
        Route::post('/periods/{period}/close', [PeriodController::class, 'close'])
            ->middleware('role:finance_controller');

        Route::post('/periods/{period}/reopen', [PeriodController::class, 'reopen'])
            ->middleware('role:finance_controller,finance_approver');

        Route::get('/periods/{period}/report', [PeriodController::class, 'report'])
            ->middleware('role:finance_controller,finance_approver');
    });
