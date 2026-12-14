<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\TransferController;
use App\Http\Controllers\ClearingInboundController;
use Illuminate\Support\Facades\Route;

// API externa /api/v1 (RF-07): JWT HS256 de 15 min con scopes
Route::prefix('v1')->group(function () {
    Route::post('auth/token', [AuthController::class, 'token']);

    Route::middleware('jwt')->group(function () {
        Route::post('auth/refresh', [AuthController::class, 'refresh']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::middleware('scope:accounts:read')->group(function () {
            Route::get('accounts', [AccountController::class, 'index']);
            Route::get('accounts/{code}/movements', [AccountController::class, 'movements']);
            Route::get('transfers/{id}', [TransferController::class, 'show']);
        });

        Route::post('transfers', [TransferController::class, 'store'])->middleware('scope:transfers:write');
    });
});

// API de compensación XML (IF-02, IF-03): solo acepta mensajes de la cámara
Route::prefix('clearing/v1/inbound')->middleware('clearing.auth')->group(function () {
    Route::post('pacs008', [ClearingInboundController::class, 'pacs008']);
    Route::post('pacs002', [ClearingInboundController::class, 'pacs002']);
});
