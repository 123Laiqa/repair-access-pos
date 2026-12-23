<?php

use App\Http\Controllers\RaTicketToolsController as C;
use Illuminate\Support\Facades\Route;

// Ticket extras (ticket-tools switch) and the repair price calculator (repair-calculator switch). Both off by default.
Route::middleware(['auth', 'throttle:120,1,ra-ticket-tools'])->group(function () {
    Route::get('/pos/repair-calendar', [C::class, 'calendar'])->name('ra.tickets.calendar');
    Route::get('/pos/repair-statuses', [C::class, 'statuses'])->name('ra.tickets.statuses');
    Route::post('/pos/repair-statuses/order', [C::class, 'orderStatuses'])->name('ra.tickets.statuses.order');
    Route::post('/pos/repair-statuses/{status?}', [C::class, 'saveStatus'])->whereNumber('status')->name('ra.tickets.statuses.save');
    Route::delete('/pos/repair-statuses/{status}', [C::class, 'removeStatus'])->whereNumber('status')->name('ra.tickets.statuses.remove');
    Route::post('/pos/repair-tools/bulk', [C::class, 'bulk'])->name('ra.tickets.bulk');
    Route::post('/pos/repair-tools/{repair}/details', [C::class, 'details'])->whereNumber('repair')->name('ra.tickets.details');
    Route::post('/pos/repair-tools/{repair}/due', [C::class, 'due'])->whereNumber('repair')->name('ra.tickets.due');
    Route::post('/pos/repair-tools/{repair}/pin', [C::class, 'pin'])->whereNumber('repair')->name('ra.tickets.pin');
    Route::post('/pos/repair-tools/{repair}/timer', [C::class, 'timer'])->whereNumber('repair')->name('ra.tickets.timer');
    Route::post('/pos/repair-tools/{repair}/comments', [C::class, 'comment'])->whereNumber('repair')->name('ra.tickets.comment');
    Route::get('/pos/repair-calculator', [C::class, 'calculator'])->name('ra.tickets.calculator');
    Route::post('/pos/repair-calculator', [C::class, 'saveCalculator'])->name('ra.tickets.calculator.save');
    Route::post('/pos/repair-calculator/apply', [C::class, 'applyPrice'])->name('ra.tickets.calculator.apply');
});
