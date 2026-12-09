<?php
use App\Http\Controllers\StorefrontInboxController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/ra_website_home_sections.php';
Route::middleware('auth')->group(function(){
    Route::get('/pos/website-requests',[StorefrontInboxController::class,'index'])->name('ra.storefront.inbox');
    Route::get('/pos/website-requests/order-alerts', [StorefrontInboxController::class, 'orderAlerts'])->name('ra.storefront.order-alerts');
    Route::post('/pos/website-requests/{id}/read', [StorefrontInboxController::class, 'markOrderRead'])->whereNumber('id')->name('ra.storefront.read');
    Route::post('/pos/website-requests/{id}',[StorefrontInboxController::class,'update'])->whereNumber('id')->name('ra.storefront.update');
});

require __DIR__.'/retail-mobile.php';

// Website customer account + support; only registered hosts resolve to a tenant.
// Mobile customer API continues using its separate feature gate.
\Illuminate\Support\Facades\Route::middleware(
    [\App\Http\Middleware\ResolveRegisteredStorefrontDomain::class]
)->group(function () {
    require __DIR__.'/storefront-account.php';
});

