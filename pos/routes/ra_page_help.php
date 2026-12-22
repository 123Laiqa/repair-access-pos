<?php

use App\Http\Controllers\RaPageHelpController as C;
use Illuminate\Support\Facades\Route;

// Page help (22 Dec 2026). Behind RA_PAGE_HELP, off by default; every route answers 404 while off.
Route::middleware('auth')->controller(C::class)->group(function () {
    Route::prefix('pos/marketing/page-help')->name('ra.marketing.page_help')->group(function () {
        Route::get('/', 'shop');
        Route::post('/always', 'always')->middleware('throttle:20,1,ra-page-help')->name('.always');
        Route::post('/{id}/answer', 'answer')->whereNumber('id')->middleware('throttle:30,1,ra-page-help')->name('.answer');
        Route::post('/{id}/stop', 'stop')->whereNumber('id')->middleware('throttle:30,1,ra-page-help')->name('.stop');
    });
    Route::prefix('admin/page-help')->name('ra.admin.page_help')->group(function () {
        Route::get('/', 'admin');
        Route::post('/', 'ask')->middleware('throttle:30,1,ra-page-help-admin')->name('.ask');
        Route::post('/{id}/withdraw', 'withdraw')->whereNumber('id')->middleware('throttle:30,1,ra-page-help-admin')->name('.withdraw');
        Route::post('/{id}/done', 'finish')->whereNumber('id')->middleware('throttle:30,1,ra-page-help-admin')->name('.finish');
    });
});
