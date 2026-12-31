<?php

use App\Http\Controllers\ClientContactController;
use Illuminate\Support\Facades\Route;

// Contacts with a role, payment order and the same person at several shops.
Route::middleware(['auth', 'can.crm:clients.edit'])->group(function () {
    Route::post('/clients/{client}/people', [ClientContactController::class, 'store'])->whereNumber('client')->name('clients.people');
    Route::put('/clients/{client}/people/{contact}', [ClientContactController::class, 'update'])->whereNumber(['client', 'contact'])->name('clients.people.update');
    Route::delete('/clients/{client}/people/{contact}', [ClientContactController::class, 'destroy'])->whereNumber(['client', 'contact'])->name('clients.people.remove');
});

// Several emails for each person and business, POS logins, and who is contacting support. Each answers 404 until its switch in config/crm_people.php is on.
Route::middleware(['auth', 'can.crm:clients.edit'])->controller(\App\Http\Controllers\OtherEmailController::class)->group(function () {
    Route::post('/clients/{client}/emails', 'store')->whereNumber('client')->name('clients.emails');
    Route::put('/clients/{client}/emails/{email}', 'main')->whereNumber(['client', 'email'])->name('clients.emails.main');
    Route::delete('/clients/{client}/emails/{email}', 'destroy')->whereNumber(['client', 'email'])->name('clients.emails.remove');
});
Route::middleware(['auth', 'can.crm:admin.integrations'])->controller(\App\Http\Controllers\PosLoginController::class)->group(function () {
    Route::get('/pos-logins', 'index')->name('pos-logins');
    Route::post('/pos-logins/shops/{shop}', 'link')->whereNumber('shop')->name('pos-logins.link');
    Route::post('/pos-logins/{login}', 'settle')->whereNumber('login')->name('pos-logins.settle');
});
Route::middleware('auth')->controller(\App\Http\Controllers\SupportWhoController::class)->group(function () {
    Route::get('/who', 'show')->name('who');
    Route::post('/who', 'find')->middleware('throttle:60,1')->name('who.find');
});
