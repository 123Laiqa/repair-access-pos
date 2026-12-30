<?php

use App\Http\Controllers\PhoneController as P;
use Illuminate\Support\Facades\Route;

// Phone screens: the full menu, and giving a task to a person.
Route::middleware('auth')->group(function () {
    Route::get('/menu', [P::class, 'menu'])->name('phone.menu');
    Route::middleware('can.crm:team.workload')->group(function () {
        Route::get('/give-task', [P::class, 'give'])->name('tasks.give');
        Route::post('/give-task', [P::class, 'store'])->middleware('throttle:30,1')->name('tasks.give.store');
    });
});
