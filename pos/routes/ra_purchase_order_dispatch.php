<?php

use App\Http\Controllers\RaPurchaseOrderDispatchController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/pos/purchase-orders/{id}/print', [RaPurchaseOrderDispatchController::class, 'print'])->whereNumber('id')->name('ra.po.print');
    Route::get('/pos/purchase-orders/{id}/dispatch', [RaPurchaseOrderDispatchController::class, 'preview'])->whereNumber('id')->name('ra.po.dispatch.preview');
    Route::post('/pos/purchase-orders/{id}/dispatch', [RaPurchaseOrderDispatchController::class, 'prepare'])->whereNumber('id')->name('ra.po.dispatch.prepare');
    Route::get('/pos/purchase-orders/{id}/dispatch/{dispatch}', [RaPurchaseOrderDispatchController::class, 'show'])->whereNumber('id')->whereNumber('dispatch')->name('ra.po.dispatch.show');
    Route::get('/pos/purchase-orders/{id}/dispatch/{dispatch}/email-draft', [RaPurchaseOrderDispatchController::class, 'emailDraft'])->whereNumber('id')->whereNumber('dispatch')->name('ra.po.dispatch.draft');
    Route::post('/pos/purchase-orders/{id}/dispatch/{dispatch}/send', [RaPurchaseOrderDispatchController::class, 'send'])->whereNumber('id')->whereNumber('dispatch')->name('ra.po.dispatch.send');
    Route::post('/pos/purchase-orders/{id}/dispatch/{dispatch}/review-unknown', [RaPurchaseOrderDispatchController::class, 'reviewUnknown'])->whereNumber('id')->whereNumber('dispatch')->name('ra.po.dispatch.review');
});
