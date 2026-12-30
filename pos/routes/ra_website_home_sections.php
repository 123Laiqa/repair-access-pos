<?php

use App\Http\Controllers\RaWebsiteHomeSectionsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->controller(\App\Http\Controllers\WebsiteCustomerEmailsController::class)->group(function () {
    Route::get('/pos/website/customer-emails', 'index')->name('ra.website.customer-emails');
    Route::put('/pos/website/customer-emails/{kind}', 'update')->name('ra.website.customer-emails.update');
});

Route::middleware('auth')->controller(RaWebsiteHomeSectionsController::class)->group(function () {
    Route::get('/pos/website/home-sections', 'index')->name('ra.website.home-sections');
    Route::post('/pos/website/home-sections/{section}', 'update')->name('ra.website.home-sections.update');
});

Route::middleware('auth')->controller(\App\Http\Controllers\RepairBookingOffersController::class)->group(function () {
    Route::get('/pos/website/repair-offers','index')->name('ra.website.repair-offers');
    Route::post('/pos/website/repair-offers/prices','prices')->name('ra.website.repair-offers.prices');
    Route::post('/pos/website/repair-offers/{model}','update')->whereNumber('model')->name('ra.website.repair-offers.update');
});
