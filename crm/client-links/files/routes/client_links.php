<?php

use App\Http\Controllers\ClientLinkController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'can.crm:clients.edit'])->post('/clients/{client}/links', [ClientLinkController::class, 'save'])->middleware('throttle:60,1')->name('clients.links');
