<?php

use App\Http\Controllers\RaRetailExchangeController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/pos/returns/{id}/replacement', [RaRetailExchangeController::class, 'start'])
        ->whereNumber('id')->name('ra.exchanges.start');
    Route::get('/pos/exchanges/{id}', [RaRetailExchangeController::class, 'show'])
        ->whereNumber('id')->name('ra.exchanges.show');
});
