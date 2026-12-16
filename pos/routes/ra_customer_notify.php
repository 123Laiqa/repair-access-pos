<?php

use App\Http\Controllers\RaCustomerNotifyPrefsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->post('/pos/customers/{customer}/notify-prefs', [RaCustomerNotifyPrefsController::class, 'update'])
    ->whereNumber('customer')->middleware('throttle:30,1')->name('ra.customers.notify-prefs');
