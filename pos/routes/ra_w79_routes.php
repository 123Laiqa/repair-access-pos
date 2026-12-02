<?php
use Illuminate\Support\Facades\Route;
Route::middleware('auth')->get('/pos/stock-controls/transfers/{id}',
    [\App\Http\Controllers\RaW79TransferDetailController::class, 'show'])
    ->whereNumber('id')->name('ra.stock.transfer.show');
