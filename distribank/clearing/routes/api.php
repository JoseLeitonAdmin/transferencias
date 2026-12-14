<?php

use App\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Route;

// API de compensación XML: solo acepta mensajes de bancos participantes (JWT de servicio)
Route::prefix('clearing/v1')->middleware('participant')->group(function () {
    Route::post('payments', [PaymentController::class, 'receive']);                 // IF-01
    Route::get('payments/{endToEndId}', [PaymentController::class, 'status']);      // IF-04
});
