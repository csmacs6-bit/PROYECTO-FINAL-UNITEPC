<?php

use App\Http\Controllers\RegistrationController;
use App\Http\Middleware\TransportAccess;
use Illuminate\Support\Facades\Route;

Route::post('/register', [RegistrationController::class, 'register'])->middleware('throttle:10,1');
Route::get('/auth/options', fn () => response()->json(['publicRegistration' => (bool) config('app.public_registration')]))->middleware('throttle:120,1');
Route::post('/login', [RegistrationController::class, 'login'])->middleware('throttle:10,1');
Route::post('/logout', [RegistrationController::class, 'logout'])->middleware('throttle:30,1');
Route::middleware([TransportAccess::class, 'throttle:120,1'])->group(function () {
    Route::get('/chofer/resumen', \App\Http\Controllers\DriverDashboardController::class);
    Route::get('/gps/location', \App\Http\Controllers\GpsController::class);
    Route::put('/viajes/{id}/remision', [\App\Http\Controllers\TripOperationsController::class, 'remission'])->whereNumber('id');
    Route::put('/viajes/{id}/entrega', [\App\Http\Controllers\TripOperationsController::class, 'deliverOutbound'])->whereNumber('id');
    Route::post('/viajes/{id}/retorno-simple', [\App\Http\Controllers\TripOperationsController::class, 'simpleReturn'])->whereNumber('id');
    Route::put('/viajes/{id}/sin-carga', [\App\Http\Controllers\TripOperationsController::class, 'emptyReturn'])->whereNumber('id');
    Route::post('/viajes/{id}/retorno', [\App\Http\Controllers\TripOperationsController::class, 'returnCargo'])->whereNumber('id');
    Route::put('/viajes/{id}/regreso', [\App\Http\Controllers\TripOperationsController::class, 'closeReturn'])->whereNumber('id');
    Route::put('/fletes/{id}/cobro', [RegistrationController::class, 'updateFreightPayment'])->whereNumber('id');
    Route::get('/{module}', [RegistrationController::class, 'index']);
    Route::put('/{module}/{id}', [RegistrationController::class, 'update'])->whereNumber('id');
    Route::delete('/{module}/{id}', [RegistrationController::class, 'destroy'])->whereNumber('id');
    Route::post('/{module}', [RegistrationController::class, 'store']);
});
