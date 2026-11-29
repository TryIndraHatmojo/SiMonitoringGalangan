<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ProgressController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('me', [AuthController::class, 'me'])->name('me');

        Route::middleware('verified')->controller(ProgressController::class)->group(function () {
            Route::get('projects', 'projects')->name('projects.index');

            Route::prefix('projects/{project}')->whereNumber(['project', 'period'])->group(function () {
                Route::get('periods', 'periods')->name('periods.index');
                Route::get('summary', 'summary')->middleware('can:ringkasan.view')->name('summary');

                Route::middleware('can:realisasi.manage')->group(function () {
                    Route::get('periods/{period}', 'showPeriod')->name('periods.show');
                    Route::put('periods/{period}/measurements', 'storeMeasurements')->name('periods.measurements.store');
                    Route::post('periods/{period}/close', 'closePeriod')->name('periods.close');
                });
            });
        });
    });
});
