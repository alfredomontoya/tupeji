<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BotAuthController;
use App\Http\Controllers\Api\BotBitacoraController;
use App\Http\Controllers\Api\BotBsisaController;
use App\Http\Controllers\Api\BotCacheController;
use App\Http\Controllers\Api\BotConfigController;
use App\Http\Controllers\Api\BotPlateLookupController;
use App\Http\Controllers\Api\BotPublicDeudaLogController;
use App\Http\Controllers\Api\BotRuatController;
use App\Http\Controllers\Api\BotSyncController;
use App\Http\Controllers\Api\BotVehicleController;
use App\Http\Controllers\Api\RuatTestController;
use App\Http\Controllers\Api\VehicleController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', function (): JsonResponse {
    try {
        DB::select('select 1');
    } catch (Throwable) {
        return response()->json(['status' => 'degraded', 'database' => 'down'], 503);
    }

    return response()->json(['status' => 'ok']);
});

Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('api.token')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/change-password', [AuthController::class, 'changePassword']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

Route::post('/vehiculos/buscar', [VehicleController::class, 'buscar'])
    ->middleware('api.token');

Route::prefix('ruat')->middleware('api.token')->group(function (): void {
    Route::post('/login', [RuatTestController::class, 'login']);
    Route::get('/config', [RuatTestController::class, 'config']);
    Route::get('/ping', [RuatTestController::class, 'ping']);
    Route::get('/session', [RuatTestController::class, 'session']);
    Route::get('/login-probe', [RuatTestController::class, 'loginProbe']);
    Route::post('/search', [RuatTestController::class, 'search']);
});

Route::prefix('admin')->middleware('api.admin')->group(function (): void {
    Route::get('/solicitudes', [AdminController::class, 'index']);
    Route::post('/solicitudes/{user}/aprobar', [AdminController::class, 'aprobar'])
        ->whereNumber('user');
    Route::post('/solicitudes/{user}/rechazar', [AdminController::class, 'rechazar'])
        ->whereNumber('user');
});

Route::prefix('bot')->middleware(['bot.secret', 'throttle:bot'])->group(function (): void {
    Route::post('/auth/link', [BotAuthController::class, 'link']);
    Route::post('/auth/unlink', [BotAuthController::class, 'unlink']);
    Route::get('/auth/status', [BotAuthController::class, 'status']);

    Route::post('/vehiculos/buscar', [BotVehicleController::class, 'buscar']);
    Route::post('/vehiculos/consultar', [BotVehicleController::class, 'consultar']);
    Route::post('/ruat/buscar', [BotRuatController::class, 'buscar']);
    Route::post('/placas/consulta', [BotPlateLookupController::class, 'consultar']);
    Route::post('/consultas/registrar', [BotPlateLookupController::class, 'registrar']);
    Route::get('/config/credentials', [BotConfigController::class, 'credentials']);
    Route::get('/config/token', [BotConfigController::class, 'token']);
    Route::post('/config/heartbeat', [BotConfigController::class, 'heartbeat']);
    Route::post('/bitacora/consultar', [BotBitacoraController::class, 'consultar']);

    // Consulta pública de deuda: sin vínculo, sin rol, sin credenciales.
    Route::post('/deuda/registrar-log', [BotPublicDeudaLogController::class, 'registrar']);

    Route::prefix('cache')->group(function (): void {
        Route::post('/ruat', [BotCacheController::class, 'ruat']);
        Route::post('/bsisa', [BotCacheController::class, 'bsisa']);
        Route::post('/diprove', [BotCacheController::class, 'diprove']);
        Route::post('/consumo', [BotCacheController::class, 'consumo']);
    });

    Route::prefix('sync')->group(function (): void {
        Route::post('/ruat', [BotSyncController::class, 'ruat']);
        Route::post('/bsisa', [BotSyncController::class, 'bsisa']);
        Route::post('/diprove', [BotSyncController::class, 'diprove']);
        Route::post('/consumo', [BotSyncController::class, 'consumo']);
        Route::post('/deuda', [BotSyncController::class, 'deuda']);
    });

    Route::prefix('bsisa')->group(function (): void {
        Route::post('/buscar', [BotBsisaController::class, 'buscar']);
        Route::post('/historial', [BotBsisaController::class, 'historial']);
        Route::post('/fila', [BotBsisaController::class, 'fila']);
        Route::post('/marcas', [BotBsisaController::class, 'marcas']);
        Route::post('/imagenes', [BotBsisaController::class, 'imagenes']);
        Route::post('/kardex', [BotBsisaController::class, 'kardex']);
    });
});
