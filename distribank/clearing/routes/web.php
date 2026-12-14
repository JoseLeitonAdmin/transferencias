<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\MonitorController;
use Illuminate\Support\Facades\Route;

Route::get('health', HealthController::class);

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login']);
});

Route::middleware(['auth', 'role:OPERADOR'])->group(function () {
    Route::get('/', MonitorController::class)->name('monitor');
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
});
