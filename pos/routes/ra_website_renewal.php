<?php

use App\Http\Controllers\RaWebsiteRenewalController as R;
use Illuminate\Support\Facades\Route;

// Q-WEB-3: website renewal grace and the neutral unavailable page. Super Admin only.
Route::middleware('auth')->controller(R::class)->group(function () {
    Route::get('/admin/website-renewals', 'index')->name('ra.admin.website_renewals');
    Route::post('/admin/website-renewals/{shop}', 'record')->whereNumber('shop')->middleware('throttle:30,1,ra-website-renewal')->name('ra.admin.website_renewals.record');
});
