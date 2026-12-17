<?php

use App\Http\Controllers\RaHelpGuidesController as H;
use Illuminate\Support\Facades\Route;

// Help guides (item 18). Shop staff read approved guides; Super Admin edits all of them. Off by default.
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/pos/help', [H::class, 'index'])->name('ra.help');
    Route::get('/pos/help/{slug}', [H::class, 'show'])->where('slug', '[a-z0-9\-]{1,80}')->name('ra.help.show');

    Route::get('/admin/help-guides', [H::class, 'admin'])->name('ra.help.admin');
    Route::post('/admin/help-guides', [H::class, 'store'])->name('ra.help.admin.store');
    Route::get('/admin/help-guides/{id}', [H::class, 'edit'])->whereNumber('id')->name('ra.help.admin.edit');
    Route::post('/admin/help-guides/{id}', [H::class, 'update'])->whereNumber('id')->name('ra.help.admin.update');
    Route::post('/admin/help-guides/{id}/approve', [H::class, 'approve'])->whereNumber('id')->name('ra.help.admin.approve');
    Route::post('/admin/help-guides/{id}/restore/{version}', [H::class, 'restore'])->whereNumber(['id', 'version'])->name('ra.help.admin.restore');
});
