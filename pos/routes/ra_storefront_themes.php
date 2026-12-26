<?php

use App\Http\Controllers\RaStorefrontThemesController as T;
use Illuminate\Support\Facades\Route;

// POS Admin → Website Management → Themes. 404 while ra_storefront_themes.enabled is off; owner only.
Route::middleware('auth')->prefix('pos/website/themes')->group(function () {
    Route::get('/', [T::class, 'index'])->name('ra.website.themes');
    Route::post('/choose', [T::class, 'choose'])->name('ra.website.themes.choose');
    Route::post('/publish', [T::class, 'publish'])->name('ra.website.themes.publish');
    Route::post('/unpublish', [T::class, 'unpublish'])->name('ra.website.themes.unpublish');
    Route::prefix('preview-api')->group(function () {
        Route::get('/shop-catalogue.php', [T::class, 'previewCatalogue']);
        Route::get('/shop-postcode.php', [T::class, 'previewPostcode'])->middleware('throttle:30,1');
        Route::get('/retail-account.js', [T::class, 'previewAccountScript']);
        Route::match(['get', 'post'], '/shop-request.php', [T::class, 'previewBlocked']);
        Route::match(['get', 'post'], '/repair-quotations', [T::class, 'previewBlocked']);
    });
    // Theme Shop (brief 14 Dec 03:48)
    Route::post('/branding', [T::class, 'branding'])->middleware('throttle:30,1')->name('ra.website.themes.branding');
    Route::get('/{slug}/{version}/thumb', [T::class, 'thumbnail'])
        ->where(['slug' => '[a-z0-9][a-z0-9-]{1,58}', 'version' => '\d{1,3}\.\d{1,3}\.\d{1,3}'])->name('ra.website.themes.thumb');
    Route::get('/{slug}/{version}/use', [T::class, 'useForm'])
        ->where(['slug' => '[a-z0-9][a-z0-9-]{1,58}', 'version' => '\d{1,3}\.\d{1,3}\.\d{1,3}'])->name('ra.website.themes.use');
    Route::post('/{slug}/{version}/use', [T::class, 'useTheme'])->middleware('throttle:60,1')
        ->where(['slug' => '[a-z0-9][a-z0-9-]{1,58}', 'version' => '\d{1,3}\.\d{1,3}\.\d{1,3}'])->name('ra.website.themes.use.submit');
    // Theme Store (brief 16 Dec): staging test payments and owner-only main-domain go-live.
    Route::get('/checkout/{ref}', [T::class, 'testPay'])->where('ref', 'sim_[a-f0-9]{24}')->name('ra.website.themes.test-pay');
    Route::post('/checkout/{ref}', [T::class, 'testPayResult'])->middleware('throttle:20,1')->where('ref', 'sim_[a-f0-9]{24}')->name('ra.website.themes.test-pay.result');
    Route::post('/checkout/{ref}/cancel', [T::class, 'cancelCheckout'])->where('ref', 'sim_[a-f0-9]{24}')->name('ra.website.themes.checkout.cancel');
    Route::get('/checkout-return', [T::class, 'checkoutReturn'])->middleware('throttle:30,1')->name('ra.website.themes.return');
    Route::get('/go-live', [T::class, 'goLiveForm'])->middleware('throttle:60,1')->name('ra.website.themes.golive');
    Route::post('/go-live', [T::class, 'goLive'])->middleware('throttle:60,1')->name('ra.website.themes.golive.submit');
    Route::post('/go-live/preview', [T::class, 'connectPreview'])->middleware('throttle:10,1')->name('ra.website.themes.golive.preview');
    Route::post('/go-live/rollback', [T::class, 'goLiveRollback'])->middleware('throttle:60,1')->name('ra.website.themes.golive.rollback');
    Route::get('/{slug}/{version}/preview', [T::class, 'preview'])
        ->where(['slug' => '[a-z0-9][a-z0-9-]{1,58}', 'version' => '\d{1,3}\.\d{1,3}\.\d{1,3}'])->name('ra.website.themes.preview');
});

// Theme Shop public demos: sample data only, nothing can be ordered or sent.
Route::middleware('throttle:120,1')->group(function () {
    Route::get('/theme-demo/api/shop-catalogue.php', [\App\Http\Controllers\RaThemeDemoController::class, 'catalogue']);
    Route::match(['get', 'post'], '/theme-demo/api/blocked', [\App\Http\Controllers\RaThemeDemoController::class, 'blocked']);
    Route::get('/theme-demo/api/retail-account.js', [\App\Http\Controllers\RaThemeDemoController::class, 'accountScript']);
    Route::match(['get', 'post'], '/theme-demo/api/account/{path}', [\App\Http\Controllers\RaThemeDemoController::class, 'account'])->where('path', '[a-z\/-]{1,60}');
    Route::get('/theme-demo/{slug}/{version}', [\App\Http\Controllers\RaThemeDemoController::class, 'show'])
        ->where(['slug' => '[a-z0-9][a-z0-9-]{1,58}', 'version' => '\d{1,3}\.\d{1,3}\.\d{1,3}'])->name('ra.theme-demo');
});

// Super Admin → Theme catalogue.
Route::middleware('auth')->group(function () {
    Route::get('/admin/theme-catalogue', [\App\Http\Controllers\RaThemeCatalogueController::class, 'index'])->name('ra.admin.theme-catalogue');
    Route::post('/admin/theme-catalogue/{slug}', [\App\Http\Controllers\RaThemeCatalogueController::class, 'save'])
        ->where('slug', '[a-z0-9][a-z0-9-]{1,58}')->name('ra.admin.theme-catalogue.save');
    Route::post('/admin/theme-catalogue/{slug}/price', [\App\Http\Controllers\RaThemeCatalogueController::class, 'price'])
        ->where('slug', '[a-z0-9][a-z0-9-]{1,58}')->name('ra.admin.theme-catalogue.price');
    Route::post('/admin/theme-licences', [\App\Http\Controllers\RaThemeCatalogueController::class, 'grant'])->name('ra.admin.theme-licences.grant');
    Route::post('/admin/theme-catalogue/{slug}/check', [\App\Http\Controllers\RaThemeCatalogueController::class, 'check'])->middleware('throttle:30,1')
        ->where('slug', '[a-z0-9][a-z0-9-]{1,58}')->name('ra.admin.theme-catalogue.check');
    Route::post('/admin/theme-orders/{order}/refund', [\App\Http\Controllers\RaThemeCatalogueController::class, 'refund'])->middleware('throttle:10,1')
        ->whereNumber('order')->name('ra.admin.theme-orders.refund');
    Route::post('/admin/theme-gallery-roles', [\App\Http\Controllers\RaThemeCatalogueController::class, 'roleGrant'])->name('ra.admin.theme-roles.grant');
    Route::post('/admin/theme-gallery-roles/{user}/remove', [\App\Http\Controllers\RaThemeCatalogueController::class, 'roleRevoke'])
        ->whereNumber('user')->name('ra.admin.theme-roles.revoke');
});
