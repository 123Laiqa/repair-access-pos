<?php

use App\Http\Controllers\RaTicketSectionsController as C;
use Illuminate\Support\Facades\Route;

// Ticket sections (ticket-sections switch, off by default).
Route::middleware(['auth', 'throttle:120,1,ra-ticket-sections'])->group(function () {
    Route::post('/pos/ticket-sections/layout', [C::class, 'layout'])->name('ra.ticket-sections.layout');
    Route::post('/pos/ticket-sections/checklist', [C::class, 'checklist'])->name('ra.ticket-sections.checklist');
    Route::post('/pos/ticket-sections/{repair}/supplied', [C::class, 'addSupplied'])->whereNumber('repair')->name('ra.ticket-sections.supplied');
    Route::post('/pos/ticket-sections/{repair}/supplied/{item}', [C::class, 'supplied'])->whereNumber(['repair', 'item'])->name('ra.ticket-sections.supplied.change');
    Route::post('/pos/ticket-sections/{repair}/check', [C::class, 'check'])->whereNumber('repair')->name('ra.ticket-sections.check');
    Route::post('/pos/ticket-sections/{repair}/move', [C::class, 'move'])->whereNumber('repair')->name('ra.ticket-sections.move');
});
