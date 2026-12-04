<?php

use App\Http\Controllers\AutenticacionController;
use App\Http\Controllers\CajaController;
use App\Http\Controllers\ConfiguracionController;
use App\Http\Controllers\FacturaProveedorController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\VentaController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/pos');

Route::middleware('guest')->group(function () {
    Route::get('/ingresar', [AutenticacionController::class, 'formulario'])->name('login');
    Route::post('/ingresar', [AutenticacionController::class, 'ingresar'])->middleware('throttle:5,1')->name('ingresar');
});

Route::middleware(['auth', 'activo'])->group(function () {
    Route::post('/salir', [AutenticacionController::class, 'salir'])->name('logout');

    Route::get('/pos', [PosController::class, 'index'])->name('pos');

    Route::get('/ventas', [VentaController::class, 'index'])->name('ventas.index');
    Route::post('/ventas', [VentaController::class, 'store'])->name('ventas.store');
    Route::get('/ventas/{venta}', [VentaController::class, 'show'])->name('ventas.show');
    Route::post('/ventas/{venta}/reenviar', [VentaController::class, 'reenviar'])->name('ventas.reenviar');
    Route::post('/ventas/{venta}/estado', [VentaController::class, 'consultarEstado'])->name('ventas.estado');

    Route::get('/caja', [CajaController::class, 'index'])->name('caja.index');
    Route::post('/caja', [CajaController::class, 'abrir'])->name('caja.abrir');
    Route::get('/caja/{caja}', [CajaController::class, 'show'])->name('caja.show');
    Route::post('/caja/{caja}/cerrar', [CajaController::class, 'cerrar'])->name('caja.cerrar');
    Route::get('/caja/{caja}/arqueos', [CajaController::class, 'arqueos'])->name('caja.arqueos');
    Route::post('/caja/{caja}/arqueos', [CajaController::class, 'arquear'])->name('caja.arquear');

    Route::middleware('rol:admin')->group(function () {
        Route::get('/configuracion', [ConfiguracionController::class, 'edit'])->name('configuracion.edit');
        Route::put('/configuracion', [ConfiguracionController::class, 'update'])->name('configuracion.update');
        Route::put('/configuracion/enlace-dian', [ConfiguracionController::class, 'guardarEnlaceDian'])->name('configuracion.enlace-dian');

        Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index');
        Route::get('/reportes/{reporte}/csv', [ReporteController::class, 'exportar'])
            ->whereIn('reporte', ['dia', 'producto', 'medio-pago'])
            ->name('reportes.csv');

        Route::get('/facturas-proveedores', [FacturaProveedorController::class, 'index'])->name('facturas-proveedores.index');
        Route::post('/facturas-proveedores', [FacturaProveedorController::class, 'consultar'])->name('facturas-proveedores.consultar');
    });
});
