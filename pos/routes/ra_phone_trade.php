<?php

use App\Http\Controllers\RaPhoneTradeController as C;
use Illuminate\Support\Facades\Route;

// Phones by IMEI for bulk traders. Every address answers 404 for a shop that config/ra_phone_trade.php does not name.
Route::middleware('auth')->prefix('pos/phones')->controller(C::class)->group(function () {
    Route::get('/', 'stock')->name('ra.phones');
    Route::get('/items', 'items')->name('ra.phones.items');
    Route::post('/unit/{id}', 'edit')->whereNumber('id')->middleware('throttle:240,1,ra-phones-edit')->name('ra.phones.edit');
    Route::get('/add', 'add')->name('ra.phones.add');
    Route::get('/add/example', 'example')->name('ra.phones.example');
    Route::post('/add/check', 'check')->middleware('throttle:60,1,ra-phones-check')->name('ra.phones.check');
    Route::post('/add', 'save')->middleware('throttle:30,1,ra-phones-save')->name('ra.phones.save');
    Route::get('/deliveries', 'deliveries')->name('ra.phones.deliveries');
    Route::get('/deliveries/{id}', 'delivery')->whereNumber('id')->name('ra.phones.delivery');
    Route::post('/deliveries/{id}/margin', 'margin')->whereNumber('id')->middleware('throttle:20,1,ra-phones-margin')->name('ra.phones.margin');
    Route::get('/costs', 'costs')->name('ra.phones.costs');
    Route::post('/costs', 'addCosts')->middleware('throttle:60,1,ra-phones-cost')->name('ra.phones.costs.save');
    Route::delete('/costs/{id}', 'removeCost')->whereNumber('id')->middleware('throttle:60,1,ra-phones-cost')->name('ra.phones.costs.delete');
    Route::get('/find', 'find')->name('ra.phones.find');
    Route::post('/labels', 'labels')->middleware('throttle:60,1,ra-phones-labels')->name('ra.phones.labels');
    Route::get('/sale', 'sale')->name('ra.phones.sale');
    Route::post('/sale/find', 'saleFind')->middleware('throttle:600,1,ra-phones-scan')->name('ra.phones.sale.find');
    Route::post('/sale', 'saleSave')->middleware('throttle:60,1,ra-phones-sale')->name('ra.phones.sale.save');
});
