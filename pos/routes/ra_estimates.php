<?php

use App\Http\Controllers\RaEstimatesController as E;
use App\Http\Controllers\RaLeadsController as L;
use Illuminate\Support\Facades\Route;

// Estimates and leads (estimates switch, off by default). Owners, managers and cashiers.
Route::middleware(['auth', 'throttle:120,1,ra-estimates'])->group(function () {
    Route::get('/pos/estimates', [E::class, 'index'])->name('ra.estimates');
    Route::get('/pos/estimates/new', [E::class, 'form'])->name('ra.estimates.new');
    Route::get('/pos/estimates/products', [E::class, 'products'])->name('ra.estimates.products');
    Route::post('/pos/estimates', [E::class, 'save'])->name('ra.estimates.save');
    Route::get('/pos/estimates/{id}', [E::class, 'show'])->whereNumber('id')->name('ra.estimates.show');
    Route::get('/pos/estimates/{id}/edit', [E::class, 'form'])->whereNumber('id')->name('ra.estimates.edit');
    Route::post('/pos/estimates/{id}', [E::class, 'save'])->whereNumber('id')->name('ra.estimates.update');
    Route::post('/pos/estimates/{id}/status', [E::class, 'status'])->whereNumber('id')->name('ra.estimates.status');
    Route::post('/pos/estimates/{id}/book', [E::class, 'book'])->whereNumber('id')->name('ra.estimates.book');
    Route::get('/pos/leads', [L::class, 'index'])->name('ra.leads');
    Route::get('/pos/leads/new', [L::class, 'form'])->name('ra.leads.new');
    Route::post('/pos/leads', [L::class, 'save'])->name('ra.leads.save');
    Route::get('/pos/leads/{id}', [L::class, 'form'])->whereNumber('id')->name('ra.leads.show');
    Route::post('/pos/leads/{id}', [L::class, 'save'])->whereNumber('id')->name('ra.leads.update');
    Route::post('/pos/leads/{id}/notes', [L::class, 'note'])->whereNumber('id')->name('ra.leads.note');
});
