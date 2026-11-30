<?php

use App\Http\Controllers\EscanerController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;

Route::get('/health', function () {
    return response()->json([
        'estado' => 'OK',
        'servicio' => 'nutricampus-api',
        'timestamp' => now()->toIso8601String(),
    ], 200);
});

Route::post('/register', [AuthController::class, 'register']);

Route::post('/escaneos', [EscanerController::class, 'escanear']);
