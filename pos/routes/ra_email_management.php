<?php

use App\Http\Controllers\RaEmailManagementController as M;
use Illuminate\Support\Facades\Route;

// Email Management inside POS. Every route 404s unless RA_BUSINESS_EMAIL_ENABLED and RA_EMAIL_MANAGEMENT_ENABLED are both on.
Route::middleware(['web', 'auth'])->prefix('pos/email')->name('ra.email.')->group(function () {
    // Compose email: find a saved customer and the details its templates can fill in.
    Route::get('/customers', [M::class, 'customers'])->middleware('throttle:120,1')->name('customers');
    Route::get('/customers/{id}', [M::class, 'customer'])->whereNumber('id')->middleware('throttle:120,1')->name('customers.show');
    Route::get('/suppliers/{id}', [M::class, 'supplier'])->whereNumber('id')->middleware('throttle:120,1')->name('suppliers.show');
    Route::get('/templates', [M::class, 'templates'])->name('templates');
    Route::get('/templates/preview', [M::class, 'preview'])->name('templates.preview');
    Route::get('/templates/preview/frame', [M::class, 'previewFrame'])->name('templates.frame');
    Route::post('/templates/copy', [M::class, 'copy'])->name('templates.copy');
    Route::post('/templates/design', [M::class, 'saveDesign'])->name('templates.design');
    Route::post('/templates/default', [M::class, 'setDefault'])->name('templates.default');
    Route::get('/templates/{id}/edit', [M::class, 'edit'])->whereNumber('id')->name('templates.edit');
    Route::post('/templates/{id}', [M::class, 'update'])->whereNumber('id')->name('templates.update');
    Route::get('/auto-replies', [M::class, 'autoReplies'])->name('auto-replies');
    Route::post('/auto-replies', [M::class, 'storeRule'])->name('auto-replies.store');
    Route::post('/auto-replies/{id}/toggle', [M::class, 'toggleRule'])->whereNumber('id')->name('auto-replies.toggle');
    Route::post('/auto-replies/{id}/live', [M::class, 'liveRule'])->whereNumber('id')->name('auto-replies.live');
    Route::post('/auto-replies/{id}/preview', [M::class, 'previewRule'])->whereNumber('id')->middleware('throttle:6,1')->name('auto-replies.preview');
    Route::get('/signature', [M::class, 'signature'])->name('signature');
    Route::post('/signature', [M::class, 'saveSignature'])->name('signature.save');
    Route::get('/new-address', [M::class, 'newAddress'])->name('new-address');
    Route::post('/new-address', [M::class, 'requestAddress'])->middleware('throttle:6,1')->name('new-address.store');
    Route::post('/new-address/{id}/retry', [M::class, 'retryAddress'])->whereNumber('id')->middleware('throttle:6,1')->name('new-address.retry');
    Route::get('/{mb}/drafts', [M::class, 'drafts'])->whereNumber('mb')->name('drafts');
});
