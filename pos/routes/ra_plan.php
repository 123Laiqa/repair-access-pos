<?php

use App\Http\Controllers\RaPlanController as P;
use Illuminate\Support\Facades\Route;

// POS → Settings → Plan and billing (shop owner only). 404 for shops without a self-service plan.
Route::middleware('auth')->prefix('pos/settings/plan')->name('ra.plan.')->group(function () {
    Route::get('/', [P::class, 'index'])->name('index');
    Route::post('/cancel', [P::class, 'cancel'])->middleware('throttle:10,1')->name('cancel');
    Route::post('/card', [P::class, 'card'])->middleware('throttle:10,1')->name('card');
    Route::get('/card/done', [P::class, 'cardDone'])->middleware('throttle:20,1')->name('card.done');
});

// Brief 14 Dec (03:39): Manage Subscriptions for core POS and paid add-ons (owner only; nothing is charged from here).
Route::middleware(['web', 'auth'])->controller(\App\Http\Controllers\RaSubscriptionsController::class)->group(function () {
    Route::get('/pos/subscriptions', 'index')->name('ra.subscriptions.index');
    Route::post('/pos/subscriptions/core/change', 'change')->name('ra.subscriptions.change');
    Route::post('/pos/subscriptions/core/cancel', 'cancel')->middleware('throttle:10,1')->name('ra.subscriptions.cancel');
    Route::post('/pos/subscriptions/addons/{id}/cancel', 'cancelAddOn')->whereNumber('id')->name('ra.subscriptions.addon.cancel');
});

// Brief 14 Dec (03:39): business verification results for Super Admin. Approval itself stays on the existing shop review.
Route::middleware(['web', 'auth'])->controller(\App\Http\Controllers\RaShopVerificationController::class)->group(function () {
    Route::get('/admin/shop-verifications', 'index')->name('ra.admin.verifications');
    Route::post('/admin/shop-verifications/{shop}/recheck', 'recheck')->whereNumber('shop')->middleware('throttle:20,1')->name('ra.admin.verifications.recheck');
});
