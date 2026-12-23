<?php
// S1–S4 Website Management (owner) and read-only website API (token scope branches:read).
use App\Http\Controllers\RaWebsitePublicApiController as Api;
use App\Http\Controllers\RaWebsiteSettingsController as W;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('pos/website/settings')->name('ra.website.settings.')->group(function () {
    Route::get('/site', [W::class, 'site'])->name('site');
    Route::post('/site', [W::class, 'saveSite'])->name('site.save');
    Route::get('/branches', [W::class, 'branches'])->name('branches');
    Route::get('/branches/new', [W::class, 'editBranch'])->name('branches.new');
    Route::post('/branches', [W::class, 'saveBranch'])->name('branches.store');
    Route::get('/branches/{branchId}', [W::class, 'editBranch'])->whereNumber('branchId')->name('branches.edit');
    Route::post('/branches/{branchId}', [W::class, 'saveBranch'])->whereNumber('branchId')->name('branches.update');
    Route::post('/branches/{branchId}/main', [W::class, 'makeMain'])->whereNumber('branchId')->name('branches.main');
    Route::get('/payments', [W::class, 'payments'])->name('payments');
    Route::post('/payments', [W::class, 'savePayments'])->name('payments.save');
    Route::post('/card-payments', [W::class, 'cardPayments'])->middleware('throttle:20,1')->name('cards.switch');
    Route::post('/wallets', [W::class, 'saveWallets'])->name('wallets.save');
    Route::get('/services', [W::class, 'services'])->name('services');
    Route::post('/services', [W::class, 'saveServices'])->name('services.save');
    Route::get('/services/quote', [W::class, 'previewQuote'])->name('services.quote');
});
Route::get('/website-media/{shop}/{file}', [W::class, 'media'])->name('ra.website.media');
Route::prefix('api/v1/website')->group(function () {
    Route::get('/site', [Api::class, 'site'])->name('ra.api.v1.website.site');
    Route::get('/branches/{branchId}/slots', [Api::class, 'slots'])->whereNumber('branchId')->name('ra.api.v1.website.slots');
    Route::get('/quote', [Api::class, 'quote'])->name('ra.api.v1.website.quote');
    Route::get('/postcode/{postcode}', [Api::class, 'postcode'])->where('postcode', '[A-Za-z0-9 ]{2,10}')->name('ra.api.v1.website.postcode');
    Route::get('/payment-methods', [Api::class, 'paymentMethods'])->name('ra.api.v1.website.payment_methods');
});
