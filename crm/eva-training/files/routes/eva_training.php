<?php

use App\Http\Controllers\EvaTrainingController as E;
use Illuminate\Support\Facades\Route;

// The owner teaches Eva here. Her key, voice and lessons stay in the POS; this server asks it with the signed POS connection.
Route::middleware(['auth', 'can.crm:admin.users'])->prefix('/eva-training')->group(function () {
    Route::get('/', [E::class, 'show'])->name('eva-training');
    Route::get('/state', [E::class, 'state'])->middleware('throttle:60,1')->name('eva-training.state');
    Route::post('/start', [E::class, 'start'])->middleware('throttle:20,1')->name('eva-training.start');
    Route::post('/end', [E::class, 'end'])->middleware('throttle:60,1')->name('eva-training.end');
    Route::post('/lessons', [E::class, 'add'])->middleware('throttle:60,1')->name('eva-training.add');
    Route::post('/lessons/{lesson}', [E::class, 'change'])->whereNumber('lesson')->middleware('throttle:60,1')->name('eva-training.change');
    Route::post('/lessons/{lesson}/delete', [E::class, 'delete'])->whereNumber('lesson')->middleware('throttle:60,1')->name('eva-training.delete');
});
