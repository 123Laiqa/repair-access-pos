<?php

use App\Http\Controllers\RaStockRequestsController as C;
use Illuminate\Support\Facades\Route;

// Stock requests (docs/specs/stock-requests.md). Gated per shop by the stock-requests switches.
Route::middleware(['auth', 'throttle:120,1,stock-requests'])->prefix('pos/stock-requests')->name('ra.stock-requests.')->group(function () {
    Route::get('/', [C::class, 'index'])->name('index');
    Route::get('/sources', [C::class, 'sources'])->name('sources');
    Route::get('/{id}', [C::class, 'show'])->whereNumber('id')->name('show');
    Route::post('/', [C::class, 'store'])->name('store');
    foreach (['approve', 'reject', 'cancel', 'dispatch', 'receive', 'problem', 'resolve'] as $a) {
        Route::post('/{id}/'.$a, [C::class, $a])->whereNumber('id')->name($a);
    }
    Route::post('/branches/{branch}/warehouse', [C::class, 'warehouse'])->whereNumber('branch')->name('warehouse');
});
