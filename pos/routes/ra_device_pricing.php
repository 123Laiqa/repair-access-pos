<?php
// Dot's 17 Dec brief: device catalogue, reference prices and the shop's Device Buying & Selling workspace.
// Flag: RA_REFERENCE_PRICES_ENABLED (off). Shops also switch on "Device buying & selling prices".
use App\Http\Controllers\RaDevicePricingController as D;
use App\Http\Controllers\RaReferencePricesController as R;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('admin/master-catalogue/reference-prices')->group(function () {
    Route::get('/', [R::class, 'index'])->name('ra.reference-prices');
    Route::post('/catalogue/load', [R::class, 'seed'])->middleware('throttle:6,1')->name('ra.reference-prices.seed');
    Route::post('/catalogue/{id}', [R::class, 'specs'])->whereNumber('id')->name('ra.reference-prices.specs');
    Route::post('/sources/{id}', [R::class, 'source'])->whereNumber('id')->name('ra.reference-prices.source');
    Route::post('/rows', [R::class, 'store'])->middleware('throttle:30,1')->name('ra.reference-prices.store');
    Route::post('/rows/review', [R::class, 'review'])->middleware('throttle:30,1')->name('ra.reference-prices.review');
});

// Paperclip / CRM hand-off (no session). Off unless RA_REFERENCE_PRICES_AGENT_TOKEN_SHA256 is set. Rows wait for review.
Route::post('api/v1/reference-prices/agent', [R::class, 'agentStore'])->middleware('throttle:20,1')->name('ra.reference-prices.agent');
Route::get('api/v1/reference-prices/agent/sources', [R::class, 'agentSources'])->middleware('throttle:20,1')->name('ra.reference-prices.agent-sources');

Route::middleware('auth')->prefix('pos/device-pricing')->group(function () {
    Route::get('/', [D::class, 'index'])->name('ra.device-pricing');
    Route::post('/preview', [D::class, 'preview'])->middleware('throttle:60,1')->name('ra.device-pricing.preview');
    Route::post('/apply', [D::class, 'apply'])->middleware('throttle:30,1')->name('ra.device-pricing.apply');
    Route::post('/runs/{id}/undo', [D::class, 'undo'])->whereNumber('id')->middleware('throttle:30,1')->name('ra.device-pricing.undo');
    Route::post('/manual', [D::class, 'manual'])->middleware('throttle:60,1')->name('ra.device-pricing.manual');
    Route::get('/suggest', [D::class, 'suggest'])->middleware('throttle:120,1')->name('ra.device-pricing.suggest');
    Route::post('/rules', [D::class, 'rule'])->middleware('throttle:30,1')->name('ra.device-pricing.rule');
    Route::post('/rules/{id}/toggle', [D::class, 'ruleToggle'])->whereNumber('id')->name('ra.device-pricing.rule-toggle');
    Route::post('/rules/{id}/run', [D::class, 'ruleRun'])->whereNumber('id')->name('ra.device-pricing.rule-run');
});
