<?php

use App\Http\Controllers\Web\WebAppCredentialController;
use App\Http\Controllers\Web\WebAuthController;
use App\Http\Controllers\Web\WebBitacoraController;
use App\Http\Controllers\Web\WebBotSettingsController;
use App\Http\Controllers\Web\WebDeudaController;
use App\Http\Controllers\Web\WebUserController;
use App\Http\Controllers\Web\WebVehicleController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('web.login'));

Route::get('/login', [WebAuthController::class, 'showLogin'])->name('web.login');
Route::post('/login', [WebAuthController::class, 'login'])->name('web.login.store');
Route::post('/logout', [WebAuthController::class, 'logout'])->name('web.logout');

Route::middleware(['web', 'web.admin'])->prefix('admin')->name('web.')->group(function (): void {
    Route::get('/usuarios', [WebUserController::class, 'index'])->name('usuarios.index');
    Route::get('/usuarios/crear', [WebUserController::class, 'create'])->name('usuarios.create');
    Route::get('/usuarios/{user}', [WebUserController::class, 'show'])->name('usuarios.show');
    Route::post('/usuarios', [WebUserController::class, 'store'])->name('usuarios.store');
    Route::get('/usuarios/{user}/editar', [WebUserController::class, 'edit'])->name('usuarios.edit');
    Route::put('/usuarios/{user}', [WebUserController::class, 'update'])->name('usuarios.update');
    Route::delete('/usuarios/{user}', [WebUserController::class, 'destroy'])->name('usuarios.destroy');

    Route::get('/aplicaciones', [WebAppCredentialController::class, 'index'])->name('aplicaciones.index');
    Route::post('/aplicaciones/{app}', [WebAppCredentialController::class, 'store'])->name('aplicaciones.store');
    Route::delete('/aplicaciones/{app}', [WebAppCredentialController::class, 'destroy'])->name('aplicaciones.destroy');

    Route::get('/bitacora', [WebBitacoraController::class, 'index'])->name('bitacora.index');
    Route::get('/bitacora/{log}', [WebBitacoraController::class, 'show'])->name('bitacora.show');
    Route::get('/vehiculos', [WebVehicleController::class, 'index'])->name('vehiculos.index');
    Route::get('/vehiculos/{vehicle}', [WebVehicleController::class, 'show'])->name('vehiculos.show');
    Route::get('/deudas', [WebDeudaController::class, 'index'])->name('deudas.index');
    Route::get('/deudas/{deuda}', [WebDeudaController::class, 'show'])->name('deudas.show');

    Route::get('/bot', [WebBotSettingsController::class, 'index'])->name('bot.index');
    Route::post('/bot', [WebBotSettingsController::class, 'store'])->name('bot.store');
    Route::delete('/bot', [WebBotSettingsController::class, 'destroy'])->name('bot.destroy');
});
