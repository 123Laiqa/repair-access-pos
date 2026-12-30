<?php

use App\Http\Controllers\{RaRetailStripeController, RaRetailStripeWebhookController};
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::post('/pos/stripe-settings/testweb', [\App\Http\Controllers\RaStripeSettingsController::class, 'testweb'])->middleware('throttle:8,1')->name('ra.stripe.settings.testweb');
    Route::post('/pos/stripe-settings/enabled', [\App\Http\Controllers\RaStripeSettingsController::class, 'enabled'])->name('ra.stripe.settings.enabled');
    Route::post('/pos/stripe-settings/link-expiry', [\App\Http\Controllers\RaStripeSettingsController::class, 'linkExpiry'])->name('ra.stripe.settings.link-expiry');
    Route::get('/pos/online-payments', [RaRetailStripeController::class, 'index'])->name('ra.stripe.payments.index');
    Route::post('/pos/online-payments', [RaRetailStripeController::class, 'start'])->middleware('throttle:20,1')->name('ra.stripe.checkout.start');
    Route::post('/pos/online-payments/{id}/retry', [RaRetailStripeController::class, 'retry'])->whereNumber('id')->name('ra.stripe.payments.retry');
    Route::post('/pos/online-payments/{id}/reconcile', [RaRetailStripeController::class, 'reconcile'])->whereNumber('id')->name('ra.stripe.payments.reconcile');
    Route::post('/pos/online-payments/{id}/cancel', [RaRetailStripeController::class, 'cancel'])->whereNumber('id')->name('ra.stripe.payments.cancel');
});
Route::post('/payments/stripe/{shop}/{mode}/webhook', [RaRetailStripeWebhookController::class, 'receive'])
    ->whereNumber('shop')->whereIn('mode', ['test', 'live'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->name('ra.stripe.webhook');
Route::get('/payments/stripe/{shop}/{mode}/return/{token}', [RaRetailStripeWebhookController::class, 'returned'])
    ->whereNumber('shop')->whereIn('mode', ['test', 'live'])->whereUuid('token')->middleware('throttle:30,1')->name('ra.stripe.return');
