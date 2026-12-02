<?php

use App\Http\Controllers\RaRetailCreditNoteController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->get('/pos/credit-notes/{id}', [RaRetailCreditNoteController::class, 'show'])
    ->whereNumber('id')->name('ra.credit-notes.show');
