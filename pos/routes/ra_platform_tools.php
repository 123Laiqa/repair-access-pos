<?php

use App\Http\Controllers\RaPlatformToolsController as C;
use Illuminate\Support\Facades\Route;

// Competitor gaps batch 5 (15 Dec 2026). Each feature is behind its own switch in config/ra_platform_tools.php, all off by default.
Route::middleware('auth')->group(function () {
    Route::get('/pos/customers/duplicates', [C::class, 'duplicates'])->name('ra.customers.duplicates');
    Route::get('/pos/customers/merge', [C::class, 'mergePreview'])->name('ra.customers.merge');
    Route::post('/pos/customers/merge', [C::class, 'merge'])->middleware('throttle:20,1')->name('ra.customers.merge.do');

    Route::get('/pos/integrations', [C::class, 'integrations'])->name('ra.integrations');
    Route::post('/pos/integrations/webhooks', [C::class, 'addEndpoint'])->middleware('throttle:10,1')->name('ra.integrations.webhooks.add');
    Route::post('/pos/integrations/webhooks/{endpoint}/toggle', [C::class, 'toggle'])->whereNumber('endpoint')->name('ra.integrations.webhooks.toggle');
    Route::post('/pos/integrations/webhooks/{endpoint}/rotate', [C::class, 'rotate'])->whereNumber('endpoint')->middleware('throttle:10,1')->name('ra.integrations.webhooks.rotate');
    Route::post('/pos/integrations/webhooks/{endpoint}/test', [C::class, 'test'])->whereNumber('endpoint')->middleware('throttle:10,1')->name('ra.integrations.webhooks.test');
    Route::post('/pos/integrations/webhooks/{endpoint}/delete', [C::class, 'deleteEndpoint'])->whereNumber('endpoint')->name('ra.integrations.webhooks.delete');
    Route::post('/pos/integrations/deliveries/{delivery}/retry', [C::class, 'retry'])->whereNumber('delivery')->name('ra.integrations.deliveries.retry');
    Route::post('/pos/integrations/api-keys', [C::class, 'issueKey'])->middleware('throttle:10,1')->name('ra.integrations.keys.issue');
    Route::post('/pos/integrations/api-keys/{key}/revoke', [C::class, 'revokeKey'])->whereNumber('key')->name('ra.integrations.keys.revoke');

    Route::get('/pos/email-reports', [C::class, 'reports'])->name('ra.email-reports');
    Route::post('/pos/email-reports', [C::class, 'saveReports'])->name('ra.email-reports.save');
});
