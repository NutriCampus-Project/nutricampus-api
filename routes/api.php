<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\EscanerController;
use App\Http\Controllers\HistorialController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\ZonaCampusController;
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
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:3,15');
Route::post('/reset-password', [AuthController::class, 'resetPassword']);
Route::post('/login', [AuthController::class, 'login']);

Route::get('/menus', [MenuController::class, 'index']);
Route::get('/menus/hoy', [MenuController::class, 'hoy']);

Route::get('/zonas-campus', [ZonaCampusController::class, 'index']);
Route::post('/zonas-campus/validar', [ZonaCampusController::class, 'validar']);

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me', [AuthController::class, 'updateProfile']);
    Route::put('/me/password', [AuthController::class, 'updatePassword']);
    Route::delete('/me', [AuthController::class, 'deleteAccount']);

    Route::get('/historial', [HistorialController::class, 'index']);
    Route::get('/historial/{id}', [HistorialController::class, 'show']);
    Route::delete('/historial/{id}', [HistorialController::class, 'destroy']);

    Route::middleware('role:Encargado')->group(function (): void {
        Route::post('/menus', [MenuController::class, 'store']);
        Route::put('/menus/{id}', [MenuController::class, 'update']);
        Route::delete('/menus/{id}', [MenuController::class, 'destroy']);
    });
});

Route::post('/escaneos', [EscanerController::class, 'escanear']);
