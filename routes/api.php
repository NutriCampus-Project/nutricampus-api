<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\EscanerController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'estado' => 'OK',
        'servicio' => 'nutricampus-api',
        'timestamp' => now()->toIso8601String(),
    ], 200);
});

Route::post('/register', [AuthController::class, 'register']);
Route::post('/verify-email', [AuthController::class, 'verifyEmail']);
Route::post('/resend-code', [AuthController::class, 'resendCode'])->middleware('throttle:3,15');
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
});

Route::post('/escaneos', [EscanerController::class, 'escanear']);
