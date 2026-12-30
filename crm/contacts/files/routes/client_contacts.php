<?php

use App\Http\Controllers\ClientContactController;
use Illuminate\Support\Facades\Route;

// Contacts with a role, payment order and the same person at several shops.
Route::middleware(['auth', 'can.crm:clients.edit'])->group(function () {
    Route::post('/clients/{client}/people', [ClientContactController::class, 'store'])->whereNumber('client')->name('clients.people');
    Route::put('/clients/{client}/people/{contact}', [ClientContactController::class, 'update'])->whereNumber(['client', 'contact'])->name('clients.people.update');
    Route::delete('/clients/{client}/people/{contact}', [ClientContactController::class, 'destroy'])->whereNumber(['client', 'contact'])->name('clients.people.remove');
});
