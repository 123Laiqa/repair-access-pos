<?php

use App\Http\Controllers\RaWebsiteWidgetController as C;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

// Competitor gaps batch 7 (15 Dec 2026). Switches in config/ra_website_widget.php, all off by default.
Route::middleware('auth')->group(function () {
    Route::get('/pos/website/widget', [C::class, 'widgets'])->name('ra.website-widget');
    Route::post('/pos/website/widget', [C::class, 'saveWidget'])->middleware('throttle:20,1')->name('ra.website-widget.save');
    Route::post('/pos/website/widget/{widget}', [C::class, 'saveWidget'])->whereNumber('widget')->name('ra.website-widget.update');
    Route::post('/pos/website/widget/{widget}/toggle', [C::class, 'toggleWidget'])->whereNumber('widget')->name('ra.website-widget.toggle');

    Route::get('/pos/appointments', [C::class, 'appointments'])->name('ra.appointments');
    Route::post('/pos/appointments/reminders', [C::class, 'saveReminders'])->name('ra.appointments.reminders');
    Route::post('/pos/appointments/cap', [C::class, 'saveCap'])->name('ra.appointments.cap');
    Route::post('/pos/appointments/blocked', [C::class, 'block'])->name('ra.appointments.block');
    Route::post('/pos/appointments/blocked/{id}/remove', [C::class, 'unblock'])->whereNumber('id')->name('ra.appointments.unblock');

    Route::get('/pos/labels', [C::class, 'labels'])->name('ra.labels');
    Route::post('/pos/labels/print', [C::class, 'printLabels'])->middleware('throttle:30,1')->name('ra.labels.print');
    Route::post('/pos/labels/presets', [C::class, 'saveLabelPreset'])->middleware('throttle:30,1')->name('ra.labels.presets.save');
    Route::post('/pos/labels/presets/{id}/delete', [C::class, 'deleteLabelPreset'])->whereNumber('id')->middleware('throttle:30,1')->name('ra.labels.presets.delete');
});

// Widget pages open inside the shop's own website, where browsers don't send our session cookie,
// so the session token check is replaced by a signed form token (see RaWebsiteWidget::checkToken).
Route::middleware('throttle:120,1')->group(function () {
    Route::get('/pos/w/{key}.js', [C::class, 'script'])->where('key', '[a-z0-9]{32}')->name('ra.widget.script');
    Route::get('/pos/w/{key}', [C::class, 'page'])->where('key', '[a-z0-9]{32}')->name('ra.widget.page');
    Route::get('/pos/w/{key}/slots', [C::class, 'slots'])->where('key', '[a-z0-9]{32}')->name('ra.widget.slots');
    Route::post('/pos/w/{key}/book', [C::class, 'book'])->where('key', '[a-z0-9]{32}')->middleware('throttle:20,1')
        ->withoutMiddleware(ValidateCsrfToken::class)->name('ra.widget.book');
    Route::post('/pos/w/{key}/track', [C::class, 'track'])->where('key', '[a-z0-9]{32}')->middleware('throttle:30,1')
        ->withoutMiddleware(ValidateCsrfToken::class)->name('ra.widget.track');
});
