<?php

use App\Http\Controllers\RaMobileAdminApiController as Api;
use Illuminate\Support\Facades\Route;

// Super Admin mobile app pilot: read-only (shops, status, modules). 404 unless RA_MOBILE_ADMIN_API_ENABLED is on.
// GET only after sign-in: no shop changes, impersonation, payment controls or permission editing.
Route::prefix('api/v1/admin-app')->name('ra.admin-app.')->group(function () {
    Route::post('/auth/login', [Api::class, 'login'])->middleware('throttle:5,1,ra-admin-app-login')->name('login');
    Route::post('/auth/mfa', [Api::class, 'mfa'])->middleware('throttle:10,1,ra-admin-app-mfa')->name('mfa');
    Route::post('/auth/logout', [Api::class, 'logout'])->middleware('throttle:30,1,ra-admin-app')->name('logout');
    Route::get('/me', [Api::class, 'me'])->middleware('throttle:120,1,ra-admin-app')->name('me');
    Route::get('/shops', [Api::class, 'shops'])->middleware('throttle:120,1,ra-admin-app')->name('shops');
    Route::get('/shops/{id}', [Api::class, 'shop'])->whereNumber('id')->middleware('throttle:120,1,ra-admin-app')->name('shop');
});
