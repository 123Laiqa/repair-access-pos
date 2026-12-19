<?php

use App\Http\Controllers\RaPlatformAccountsController as C;
use Illuminate\Support\Facades\Route;

// Super Admin > Accounts and resell (RA_PLATFORM_ACCOUNTS) and the shop's Repair Access services page (RA_RESELL).
Route::middleware(['auth', 'throttle:60,1'])->prefix('admin/platform-accounts')->controller(C::class)->name('ra.admin.platform-accounts')->group(function () {
    Route::get('/', 'index');
    Route::post('/owners', 'owner')->name('.owner');
    Route::post('/services/{service}', 'saveService')->where('service', '[a-z_]+')->name('.service');
    Route::post('/{slot}', 'save')->where('slot', '[a-z_]+')->name('.save');
    Route::post('/{slot}/remove', 'forget')->where('slot', '[a-z_]+')->name('.forget');
});
Route::middleware(['auth', 'throttle:60,1'])->prefix('pos/services')->controller(C::class)->name('ra.services')->group(function () {
    Route::get('/', 'shopIndex');
    Route::post('/{service}', 'shopToggle')->where('service', '[a-z_]+')->name('.toggle');
});
